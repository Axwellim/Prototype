"""Lectura local de dos bloques de firmantes; sin completar datos por contexto."""
import re
import cv2
import numpy as np
from PIL import Image, ImageOps

from .layout import render_lines, tsv_lines
from .signatures import NAME, ROLE
from .formal_text import consistent_role, formal_label, email_from_ocr
from pathlib import Path
from .optical_consensus import read_region_pair, agreed_literal_name
from .coverage import illumination_copy


def read_signature_columns(image, lines, folder, settings, recognize, detection_lines=None, context_text=None, traces=None, origin=(0, 0), page_size=None):
    traces = traces if traces is not None else []
    width, height = image.size
    detection = detection_lines if detection_lines is not None else lines
    closing = [word for line in detection for word in line.get('words', [])
               if re.fullmatch(r'A[tf]entamente[,.:]?', word['text'].strip(), re.I) and word['y'] > height * .5]
    roles = [word for line in detection for word in line.get('words', [])
             if ROLE.match(word['text']) and word['y'] > height * .65]
    if not closing and any(word['x'] < width * .45 for word in roles) and any(word['x'] > width * .5 for word in roles):
        # La despedida puede estar superpuesta a un sello: releer solo la banda
        # anterior a dos cargos impresos, conservando la información de color.
        role_top = min(word['y'] for word in roles)
        y0, y1 = max(0, round(role_top - height * .14)), round(role_top)
        patch = np.asarray(image.crop((0, y0, width, y1)).convert('RGB')).astype(np.float32)
        blue_patch = patch[:, :, 2]
        flattened = cv2.divide(blue_patch, cv2.GaussianBlur(blue_patch, (0, 0), max(8, width / 100)), scale=245)
        flattened += np.maximum(0, blue_patch - patch[:, :, 0]) * 3
        path = folder / 'despedida-sello.png'
        Image.fromarray(np.clip(flattened, 0, 255).astype(np.uint8)).save(path)
        local = tsv_lines(recognize(path, settings, tsv=True, psm=6))
        # Confusión óptica acotada t/f/j en una despedida situada antes de dos
        # cargos impresos. Se utiliza como ancla, sin completar nombres ni datos.
        closing = [dict(word, y=word['y'] + y0) for line in local for word in line.get('words', [])
                   if re.fullmatch(r'A[tfj]entamente[,.:]?', word['text'], re.I)]
    if len(closing) != 1:
        return None
    anchor = closing[0]
    left = [word for word in roles if word['x'] < width * .45 and word['y'] > anchor['y']]
    right = [word for word in roles if word['x'] > width * .5 and word['y'] > anchor['y']]
    if not left or not right or abs(left[0]['y'] - right[0]['y']) > height * .04:
        return None
    contacts = [line for line in detection if line.get('y', -1) > min(left[0]['y'], right[0]['y']) and
                re.search(r'\bC[Il1][.,:]|\bCel\s*:|gmail\.com', line['text'], re.I)
                and line['y'] < height * .94]
    if not contacts:
        return None
    bottom = min(height, max(line['y'] + line['h'] for line in contacts) + max(10, round(height * .035)))
    top = max(anchor['y'] + anchor['h'], int(min(left[0]['y'], right[0]['y']) - height * .025))
    array = np.asarray(image.convert('RGB')).astype(np.float32)
    blue = array[:, :, 2]
    flat = blue / np.maximum(1, cv2.GaussianBlur(blue, (0, 0), max(8, width / 100))) * 245
    flat += np.maximum(0, blue - array[:, :, 0]) * 3
    flat = Image.fromarray(np.clip(flat, 0, 255).astype(np.uint8))
    precise = None
    model_dir = getattr(settings, 'refinement_tessdata_dir', '')
    if model_dir and (Path(model_dir) / 'spa.traineddata').is_file():
        precise = settings.model_copy(update={'tessdata_dir': model_dir})
    context = context_text if context_text is not None else render_lines(detection)
    row_y = max(left[0]['y'], right[0]['y'])
    row_h = min(left[0]['h'], right[0]['h'])
    softer = Image.fromarray(np.clip(blue / np.maximum(1, cv2.GaussianBlur(blue, (0, 0), max(8, width / 100))) * 245
                                    + np.maximum(0, blue - array[:, :, 0]), 0, 255).astype(np.uint8)) if precise else None
    blocks = []
    for index, (x0, x1) in enumerate(((int(width * .1), int(width * .49)), (int(width * .51), int(width * .96)))):
        path = folder / f'firmas-columna-{index}.png'
        flat.crop((x0, top, x1, bottom)).save(path)
        recognized = tsv_lines(recognize(path, settings, tsv=True, psm=6))
        kept = []
        active = False
        confirmed_literal_name = False
        for line in recognized:
            text = line['text']
            if NAME.match(text) or ROLE.match(text):
                active = True
            if active and (NAME.match(text) or ROLE.match(text) or
                           text.isupper() or re.search(r'\bC[Il1][.,:]|\bCel\s*:|@|gmail\.com', text, re.I)):
                kept.append(line)
        if precise is not None:
            role = left[0] if index == 0 else right[0]
            printed_role = next((line for line in kept if ROLE.match(line['text'])), None)
            printed_word = next((word for word in printed_role.get('words', []) if ROLE.match(word['text'])), None) if printed_role is not None else None
            role_y = top + printed_word['y'] if printed_word is not None else row_y
            role_h = min(printed_word['h'], row_h * 1.3) if printed_word is not None else row_h
            # El sello puede agrandar la caja de la línea y cortar el nombre.
            # Tomar la geometría de sus palabras, aunque falte el tratamiento.
            name_lines = [line for line in recognized if top + line['y'] < role_y and not ROLE.match(line['text']) and not line['text'].isupper()
                          and sum(sum(char.isalpha() for char in word['text']) >= 3 for word in line.get('words', [])) >= 2]
            name_line = max(name_lines, key=lambda line: line['y']) if name_lines else None
            name_words = [word for word in (name_line or {}).get('words', []) if sum(char.isalpha() for char in word['text']) >= 3]
            name_top = top + min(word['y'] for word in name_words) if name_words else role_y - role_h * 1.6
            name_bottom = top + max(word['y'] + word['h'] for word in name_words) if name_words else role_y - role_h * .5
            continuation = next((line for line in kept if line['text'].isupper() and not ROLE.match(line['text'])), None)
            continuation_y = top + continuation['y'] if continuation is not None else role_y + role_h * 1.5
            continuation_h = continuation['h'] if continuation is not None else role_h
            bands = [('name', name_top - role_h * .3, name_bottom + role_h * .3),
                     ('role', role_y - role_h * .2, role_y + role_h * 1.3),
                     ('continuation', continuation_y - continuation_h * .2, continuation_y + continuation_h * 1.2)]
            for kind, y0, y1 in bands:
                path = folder / f'precision-{index}-{kind}.png'
                xx0 = max(x0, int(role['x'] + row_h if kind == 'name' else role['x'] - row_h * 1.5))
                xx1 = int(x1 - (x1 - x0) * .1)
                strip = softer.crop((xx0, max(0, int(y0)), xx1, min(height, int(y1))))
                strip.resize((strip.width * 2, strip.height * 2), Image.Resampling.BICUBIC).save(path)
                previous_line = (name_line if kind == 'name' else printed_role if kind == 'role' else continuation)
                previous = previous_line['text'] if previous_line is not None else ''
                candidate = read_region_pair(path, precise, settings, recognize, traces,
                    f'firma-{index + 1}-{kind}', (xx0, max(0, int(y0)), xx1, min(height, int(y1))),
                    image.size, previous=previous, origin=origin, page_size=page_size)
                if candidate is None:
                    continue
                candidate = candidate.strip().rstrip(' .,:;"“”*\'')
                if kind == 'name':
                    candidate = re.sub(r'^[IÍ1l]?ng\.?\s+', 'Ing. ', candidate)
                    literal = agreed_literal_name(candidate, candidate)
                    if not NAME.match(candidate) and literal:
                        candidate = literal
                        confirmed_literal_name = True
                    if not NAME.match(candidate) and not confirmed_literal_name:
                        fallback = folder / f'precision-{index}-name-alternativa.png'
                        fallback_box = (xx0, max(0, int(y0 - role_h * .8)), xx1, min(height, int(y1 + role_h * .15)))
                        strip = flat.crop(fallback_box)
                        ImageOps.expand(strip.resize((strip.width * 2, strip.height * 2), Image.Resampling.BICUBIC), border=20, fill=255).save(fallback)
                        candidate = read_region_pair(fallback, precise, settings, recognize, traces,
                            f'firma-{index + 1}-name-ampliada', fallback_box, image.size, previous=previous, origin=origin, page_size=page_size)
                        if candidate is None:
                            continue
                        candidate = re.sub(r'^[IÍ1l]?ng\.?\s+', 'Ing. ', candidate.strip().rstrip(' .,:;"“”*\''))
                if kind == 'name' and (NAME.match(candidate) or confirmed_literal_name):
                    target = next((line for line in kept if NAME.match(line['text'])), None)
                elif kind == 'role' and ROLE.match(candidate):
                    target = next((line for line in kept if ROLE.match(line['text'])), None)
                elif kind == 'continuation' and len(candidate.split()) >= 1 and candidate.isupper():
                    target = next((line for line in kept if line['text'].isupper() and not ROLE.match(line['text'])), None)
                else:
                    target = None
                if target is not None:
                    target['text'] = candidate
                elif kind == 'name' and (NAME.match(candidate) or confirmed_literal_name):
                    kept.insert(0, {'text': candidate, 'group': ('nombre', 'precision')})
        if (not confirmed_literal_name and not any(NAME.match(line['text']) for line in kept)) or not any(ROLE.match(line['text']) for line in kept):
            return None
        for line in kept:
            text = line['text']
            if ROLE.match(text) or text.isupper():
                text = consistent_role(text, context).rstrip(' *\'"|>«»')
                text = re.sub(r'\bDEL\.(?=\s)', 'DEL', text)
                text = re.sub(r'\s+[a-záéíóúüñ]{1,2}$', '', text)
                text = re.sub(r'(?<=\s)[¡¿](?=[A-Z])', '', text)
            line['text'] = formal_label(text)
        emails = [line for line in contacts if re.search(r'@|gmail\.com', line['text'], re.I)
                  and x0 <= line['x'] < x1]
        for email in emails:
            if any(re.search(r'@|gmail\.com', line['text'], re.I) for line in kept):
                continue
            path = folder / f'contacto-columna-{index}.png'
            flat.crop((x0, max(top, email['y'] - 5), x1, min(bottom, email['y'] + email['h'] + 5))).save(path)
            contact = recognize(path, settings, psm=7).strip()
            contact = email_from_ocr(contact) or email_from_ocr(email['text']) or email['text']
            kept.append({'text': contact, 'group': ('contacto', str(index))})
        if precise is not None and not any(re.search(r'@|gmail\.com', line['text'], re.I) for line in kept):
            phones = [line for line in kept if re.search(r'\bCel\s*:', line['text'], re.I) and 'y' in line]
            if phones:
                phone = max(phones, key=lambda line: line['y'])
                start = min(bottom, top + phone['y'] + phone['h'])
                if start < bottom:
                    path = folder / f'correo-color-{index}.png'
                    # El propio correo puede estar impreso en azul: no usar la
                    # copia que atenúa tinta azul para esta línea.
                    strip = illumination_copy(image.crop((x0, start, x1, bottom)))
                    ImageOps.expand(strip.resize((strip.width * 2, strip.height * 2), Image.Resampling.BICUBIC), border=20, fill=255).save(path)
                    paired = read_region_pair(path, precise, settings, recognize, traces,
                        f'firma-{index + 1}-correo', (x0, start, x1, bottom), image.size, previous='', origin=origin, page_size=page_size)
                    if paired is None:
                        blocks.append(render_lines(kept).strip())
                        continue
                    contact = email_from_ocr(paired)
                    if not contact:
                        contact = email_from_ocr(recognize(path, settings, psm=13).strip())
                    if not contact:
                        # La línea subrayada puede no segmentarse por sí sola.
                        # Conservar color y releer el bloque como párrafo.
                        block = folder / f'contacto-bloque-color-{index}.png'
                        copy = illumination_copy(image.crop((x0, top, x1, bottom)))
                        ImageOps.expand(copy.resize((copy.width * 2, copy.height * 2), Image.Resampling.BICUBIC), border=20, fill=255).save(block)
                        contact = email_from_ocr(recognize(block, settings, psm=6))
                        if not contact:
                            contact = email_from_ocr(recognize(block, precise, psm=6))
                    if contact:
                        kept.append({'text': contact, 'group': ('contacto-color', str(index))})
        blocks.append(render_lines(kept).strip())
    prefix = [line for line in lines if 'y' not in line or (line['y'] + line['h'] < anchor['y'] and
              (len(line.get('words', [])) >= 3 or
               any(word.get('conf', 0) >= 80 and len(word['text']) > 2 for word in line.get('words', []))))]
    path = folder / 'despedida-columnas.png'
    image.crop((max(0, anchor['x'] - 8), max(0, anchor['y'] - 8),
                min(width, anchor['x'] + anchor['w'] + 8), min(height, anchor['y'] + anchor['h'] + 8))).save(path)
    goodbye = recognize(path, settings, psm=7).strip()
    if not re.fullmatch(r'A[tfj]entamente[,.:]?', goodbye, re.I):
        goodbye = anchor['text'].strip()
    if re.fullmatch(r'A[tfj]entamente[,.:]?', goodbye, re.I):
        goodbye = 'Atentamente,'
    prefix_text = render_lines(prefix).rstrip()
    prefix_text = re.sub(r'(\bOFICIO\s+N)[?*º]', r'\1°', prefix_text, flags=re.I)
    return prefix_text + '\n\n' + goodbye + '\n\n' + '\n\n'.join(blocks) + '\n'
