"""Recuperación localizada de oficios con fecha, asunto y firmante visibles.

No recibe referencias humanas ni completa palabras ausentes de la imagen.
"""
import re
from pathlib import Path

import numpy as np

from .layout import tsv_lines

DATE = re.compile(r'\b\d{1,2}\s+de\s+(?:enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|octubre|noviembre|diciembre)\s+(?:de[l]?\s+)?20\d{2}\b', re.I)
NAME = re.compile(r'^(?:Econ|Ing|Lic|Abg|Arq|Dr|Dra|Sr|Sra)\.?\s+\S+\s+\S+', re.I)
ROLE = re.compile(r'^(?:Prefect[oa]|President[ea]|Director[ae]?|Secretari[oa]|Coordinador[ae]?|Gobierno\s+Aut[oó]nomo)\b', re.I)


def confidence(line):
    words = line.get('words', [])
    return sum(word.get('conf', 0) * len(word['text']) for word in words) / max(1, sum(len(word['text']) for word in words))


def clean_role_line(line):
    words = line.get('words', [])
    if not words:
        return line
    height = float(np.median([word['h'] for word in words]))
    kept = [word for word in words if not (word['h'] < height * .4 and word.get('conf', 0) < 60)]
    if not kept or len(kept) == len(words):
        return line
    left, top = min(word['x'] for word in kept), min(word['y'] for word in kept)
    return dict(line, text=' '.join(word['text'] for word in kept), words=kept, x=left, y=top,
                w=max(word['x'] + word['w'] for word in kept) - left,
                h=max(word['y'] + word['h'] for word in kept) - top)


def recover_formal_regions(image, lines, directory, settings, engine):
    """Conservar lo legible; releer solo huecos anómalos dentro del oficio."""
    width, height = image.size
    dates = [line for line in lines if line['y'] < height * .35 and DATE.search(line['text'])]
    subjects = [line for line in lines if re.match(r'^ASUNTO\s*:', line['text'], re.I)]
    greetings = [line for line in lines if re.match(r'^De\s+(?:mi|nuestra)\s+consideraci[oó]n', line['text'], re.I)]
    names = [line for line in lines if line['y'] > height * .5 and NAME.match(line['text'])]
    if len(dates) != 1 or len(subjects) != 1 or len(greetings) != 1 or len(names) != 1:
        return lines, [], []
    date, subject, greeting, name = dates[0], subjects[0], greetings[0], names[0]
    if not date['y'] < subject['y'] < greeting['y'] < name['y']:
        return lines, [], []
    role_candidates = [(line, clean_role_line(line)) for line in lines if name['y'] < line['y'] < name['y'] + height * .12]
    roles = [cleaned for original, cleaned in role_candidates if ROLE.match(cleaned['text'])]
    if len(roles) < 2:
        return lines, [], []
    end = max(line['y'] + line['h'] for line in roles)
    # No ocultar anexos u otro texto legible posterior al firmante.
    if any(line['y'] > end + height * .01 and len(line['text'].split()) >= 4 and confidence(line) >= 65 for line in lines):
        return lines, [], []
    replacements = {id(original): cleaned for original, cleaned in role_candidates if ROLE.match(cleaned['text'])}
    selected = [dict(replacements.get(id(line), line)) for line in lines if date['y'] <= line['y'] < end]
    body = sorted([line for line in selected if greeting['y'] <= line['y'] < name['y'] and confidence(line) >= 65], key=lambda line: line['y'])
    if len(body) < 8:
        return lines, [], []
    typical = float(np.median([line['h'] for line in body]))
    left = max(0, min(line['x'] for line in body) - round(typical * .5))
    right = min(width, max(line['x'] + line['w'] for line in body) + round(typical * .5))
    recovered = []
    # Incluir cajas auxiliares como límite: no releer el QR como si fuera prosa.
    ordered = sorted([line for line in selected if greeting['y'] <= line['y'] <= name['y']], key=lambda line: line['y'])
    auxiliary_start = min((line['y'] for line in ordered if re.search(r'Firmado|Validar|FirmaEC|electr[oó]nic', line['text'], re.I)), default=name['y'])
    gaps = []
    frontier = ordered[0]['y'] + ordered[0]['h']
    for line in ordered[1:]:
        if line['y'] > auxiliary_start:
            break
        if line['y'] - frontier > typical * 2:
            gaps.append((max(0, round(frontier - typical * .15)), round(line['y'] - typical * .2)))
        frontier = max(frontier, line['y'] + line['h'])
    for index, (top, bottom) in enumerate(gaps[:4]):
        if bottom <= top or bottom - top > height * .2:
            continue
        path = Path(directory) / f'hueco-oficio-{index}.png'
        image.crop((left, top, right, bottom)).save(path)
        local = tsv_lines(engine(path, settings, tsv=True, psm=6))
        for candidate in local:
            if confidence(candidate) < 65 or not re.search(r'[a-záéíóúñ]{3}', candidate['text'], re.I):
                continue
            candidate = dict(candidate, x=candidate['x'] + left, y=candidate['y'] + top,
                             group=('recuperado', index))
            candidate['words'] = [dict(word, x=word['x'] + left, y=word['y'] + top) for word in candidate['words']]
            # Nunca sustituir una línea que ya estaba leída.
            if any(abs(candidate['y'] - old['y']) < max(candidate['h'], old['h']) * .6 for old in selected):
                continue
            # Una coma aislada al final de una línea recuperada puede ser un punto
            # mal segmentado: verificarlo ópticamente, sin reglas de contenido.
            if candidate['text'].endswith(',') and len(candidate['text'].split()) >= 6:
                margin = max(6, round(candidate['h'] * .35))
                box = (max(0, candidate['x'] - margin), max(0, candidate['y'] - margin),
                       min(width, candidate['x'] + candidate['w'] + margin), min(height, candidate['y'] + candidate['h'] + margin))
                check = Path(directory) / f'hueco-linea-{index}-{len(recovered)}.png'
                image.crop(box).save(check)
                verified = engine(check, settings, psm=7).strip()
                if verified.endswith('.') and verified[:-1] == candidate['text'][:-1]:
                    candidate['text'] = verified
            recovered.append(candidate)
    selected.extend(recovered)
    selected.sort(key=lambda line: (line['y'], line['x']))
    closings = [line for line in selected if re.fullmatch(r'Atentamente\s*[,.:]?', line['text'], re.I)]
    electronic = any(re.search(r'Firmado|Validar|FirmaEC|electr[oó]nic', line['text'], re.I)
                     for line in selected if line['y'] < name['y'] and line['y'] > name['y'] - height * .15)
    exclusions = ['Membrete gráfico anterior a la fecha y pie gráfico posterior al bloque impreso del firmante; OCR completo conservado.']
    if len(closings) == 1 and electronic:
        selected = [line for line in selected if not closings[0]['y'] < line['y'] < name['y']]
        exclusions.append('Bloque auxiliar de validación de firma electrónica entre la despedida y el firmante; consultar el original.')
    operations = ['delimitación por fecha, asunto, saludo y bloque impreso del firmante']
    if recovered:
        operations.append('relectura local de huecos con texto omitido, sin sustituir líneas previamente reconocidas')
    return selected, operations, exclusions
