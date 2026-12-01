"""Cierre de un firmante: separar geometría impresa, rúbrica y pie institucional."""
import re

import cv2
import numpy as np
from PIL import Image
from rapidfuzz.distance import Levenshtein
from pathlib import Path

from .coverage import illumination_copy
from .formal_text import email_from_ocr
from .layout import render_lines
from .signatures import NAME, ROLE


def read_single_signer(image, lines, folder, settings, recognize):
    width, height = image.size
    closings = [(line, word) for line in lines for word in line.get('words', [])
                if re.fullmatch(r'Atentamente[,.:]?', word['text'], re.I)
                and word['y'] > height * .5 and word.get('conf', 0) >= 65]
    if len(closings) != 1:
        return None
    closing_line, closing = closings[0]
    if any(word is not closing and word.get('conf', 0) >= 65 and
           sum(char.isalpha() for char in word['text']) >= 3
           for word in closing_line.get('words', [])):
        return None  # No retirar prosa válida que comparta fila con la despedida.
    tail = [line for line in lines if line.get('y', -1) > closing['y']]
    roles = [(line, word) for line in tail for word in line.get('words', [])
             if ROLE.match(word['text']) and word.get('conf', 0) >= 65]
    names = [(line, index) for line in tail for index, word in enumerate(line.get('words', []))
             if NAME.match(word['text'] + ' ') and word.get('conf', 0) >= 65]
    if len(roles) != 1 or len(names) != 1:
        return None
    name_line, name_index = names[0]
    role_line, role = roles[0]
    if not closing['y'] < name_line['y'] < role['y']:
        return None
    footer = next((line for line in tail if line['y'] > height * .85 and
                   re.search(r'Administraci[oó]n\s+20\d{2}\s*[-–]\s*20\d{2}', line['text'], re.I)
                   and re.search(r'www|@|yahoo|facebook', line['text'], re.I)), None)
    if closing_line['text'] == closing['text'] and NAME.match(name_line['text']) and footer is None:
        return None  # No releer cierres que ya están separados y sin pie auxiliar.
    boundary = footer['y'] if footer else height
    continuation = [line for line in tail if role['y'] < line['y'] < role['y'] + role['h'] * 2.5
                    and any(re.fullmatch(r'PARROQUIAL|RURAL|PROVINCIAL', word['text'])
                            for word in line.get('words', []))]
    contacts = [line for line in tail if role['y'] < line['y'] < boundary and
                re.search(r'\bCel\s*:|\bC[Il1][.:]|@|\w+\.(?:com|ec|org)\b', line['text'], re.I)]
    if not contacts or len(contacts) > 4:
        return None
    known = [name_line, role_line] + continuation + contacts
    # No ocultar anexos ni párrafos posteriores a los datos del firmante.
    if any(line not in known and line is not footer and line['y'] > role['y'] and
           (re.match(r'^(?:Anexos?|Nota)\b', line['text'], re.I) or
            sum(word.get('conf', 0) >= 65 and len(word['text']) >= 3
                for word in line.get('words', [])) >= 4) for line in tail):
        return None
    words = name_line['words'][name_index:]
    if len(words) < 3:
        return None
    x0, y0 = min(w['x'] for w in words), min(w['y'] for w in words)
    x1, y1 = max(w['x']+w['w'] for w in words), max(w['y']+w['h'] for w in words)
    margin = max(8, round(role['h'] * .4))
    box = (max(0, x0-margin), max(0, y0-margin), min(width, x1+margin), min(height, y1+margin))
    patch = np.asarray(image.crop(box).convert('RGB')).astype(np.float32)
    blue = patch[:, :, 2]
    flat = cv2.divide(blue, cv2.GaussianBlur(blue, (0, 0), 8), scale=245)
    flat += np.maximum(0, blue-patch[:, :, 0]) * 3
    name_path = folder / 'firmante-unico-nombre.png'
    Image.fromarray(np.clip(flat, 0, 255).astype(np.uint8)).save(name_path)
    name = recognize(name_path, settings, psm=7).strip()
    original_name = ' '.join(word['text'] for word in words)
    model_dir = getattr(settings, 'refinement_tessdata_dir', '')
    if model_dir and (Path(model_dir) / 'spa.traineddata').is_file():
        confirmed = recognize(name_path, settings.model_copy(update={'tessdata_dir': model_dir}), psm=7).strip()
        if confirmed != name:
            name = original_name
    # La relectura debe conservar tratamiento y cantidad de palabras.
    if not NAME.match(name) or len(name.split()) != len(words) or Levenshtein.distance(name, original_name) > 2 or not all(
            all(char.isalpha() or char in ".'-’" for char in word) for word in name.split()):
        name = original_name
    def printed_role(line):
        return ' '.join(w['text'] for w in line['words']
                        if w.get('conf', 0) >= 65 and w['text'].isupper() and len(w['text']) >= 2)
    role_text = ' '.join(printed_role(line) for line in [role_line] + continuation)
    if not ROLE.match(role_text):
        return None
    contact_text = []
    for index, line in enumerate(contacts):
        text = line['text']
        if re.search(r'\w+\.(?:com|ec|org)\b', text, re.I):
            box = (max(0, line['x']-margin), max(0, line['y']-margin),
                   min(width, line['x']+line['w']+margin), min(height, line['y']+line['h']+margin))
            path = folder / f'firmante-unico-contacto-{index}.png'
            illumination_copy(image.crop(box)).save(path)
            email = email_from_ocr(recognize(path, settings, psm=7).strip())
            if email:
                text = email
        contact_text.append(text)
    prefix = render_lines([line for line in lines if line.get('y', -1) < closing_line['y']]).rstrip()
    return prefix + '\n\n' + '\n'.join([closing['text'], name, role_text] + contact_text) + '\n'
