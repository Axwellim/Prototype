"""Señal de lectura incompleta a partir de componentes y cajas, no de precisión."""
import cv2
import numpy as np
from PIL import Image, ImageOps

from .layout import tsv_lines

PAD = 20


def text_components(image):
    sample = image.convert('L')
    sample.thumbnail((1200,1800))
    array = np.array(sample)
    binary = cv2.adaptiveThreshold(array,255,cv2.ADAPTIVE_THRESH_GAUSSIAN_C,cv2.THRESH_BINARY_INV,51,12)
    count, _, stats, centers = cv2.connectedComponentsWithStats(binary,8)
    components = []
    for index in range(1,count):
        x,y,w,h,area = stats[index]
        if (2 <= w <= sample.width*.06 and max(4,sample.height*.004) <= h <= sample.height*.04
                and area >= 5 and .06 < w/h < 6 and x > sample.width*.015 and x+w < sample.width*.985):
            components.append((centers[index][0]/sample.width,centers[index][1]/sample.height,float(area)**.5))
    return np.asarray(components[:25000],dtype=float).reshape((-1,3))


def coverage(lines, size, components):
    if len(components) < 30:
        return 1.0
    width,height = size
    covered = np.zeros(len(components),dtype=bool)
    for line in lines:
        for word in line.get('words',[]):
            if word['h'] > height*.06 or word['w'] > width*.8:
                continue
            covered |= ((components[:,0] >= word['x']/width-.002)
                        & (components[:,0] <= (word['x']+word['w'])/width+.002)
                        & (components[:,1] >= word['y']/height-.002)
                        & (components[:,1] <= (word['y']+word['h'])/height+.002))
    return float(components[covered,2].sum()/components[:,2].sum())


def illumination_copy(image):
    gray = np.array(image.convert('L'))
    background = cv2.GaussianBlur(gray,(0,0),max(8,image.width/80))
    flat = cv2.divide(gray,background,scale=245)
    return Image.fromarray(flat)


def _quantile(values, fraction):
    ordered = sorted(values)
    return ordered[min(len(ordered) - 1, int(len(ordered) * fraction))]


def recover_line_starts(image, lines, folder, settings, engine):
    """Releer el tramo inicial de líneas del cuerpo cortadas por la izquierda.

    Una línea que comienza muy a la derecha del margen del cuerpo con un fragmento en
    minúscula («n equipo…») perdió su inicio en todas las lecturas. Se relee solo esa
    franja (del margen hasta la primera palabra) y se acepta el resultado únicamente si
    completa el fragmento observado («con» termina en «n») con palabras de buena
    confianza. Las líneas alineadas a la derecha (fechas, firmas) no cumplen la señal.
    """
    prose = [line for line in lines if sum(w.get('conf', 0) >= 80 for w in line.get('words', [])) >= 5]
    if len(prose) < 4:
        return lines, []
    heights = [w['h'] for line in prose for w in line['words'] if w.get('conf', 0) >= 80 and len(w['text']) >= 3]
    typical = _quantile(heights, .5) if heights else 20
    margin = _quantile([line['x'] for line in prose], .25)
    right = _quantile([line['x'] + line['w'] for line in prose], .75)
    result = list(lines)
    changed = False
    previous_cut = None
    for index, line in enumerate(lines):
        words = line.get('words', [])
        if not words or line['x'] < margin + typical * 4 or line['y'] < image.height * .08:
            previous_cut = None
            continue
        first = words[0]
        fragment = first['text'][:1].islower() or (len(first['text']) == 1 and first['text'].isalpha())
        full_width = line['x'] + line['w'] >= right - typical * 3
        continuation = previous_cut is not None and 0 <= line['y'] - (previous_cut['y'] + previous_cut['h']) < typical * 1.2
        if not ((fragment and full_width) or continuation):
            previous_cut = None
            continue
        # Con un fragmento se relee también esa palabra para completarla; en una
        # continuación solo el tramo vacío anterior a la primera palabra.
        end = first['x'] + first['w'] + typical * .3 if fragment else first['x'] - typical * .3
        box = (max(0, int(margin - typical)), max(0, int(line['y'] - line['h'] * .35)),
               min(image.width, int(end)), min(image.height, int(line['y'] + line['h'] * 1.35)))
        if box[2] - box[0] < typical * 2:
            previous_cut = None
            continue
        path = folder / f'inicio-linea-{index}.png'
        ImageOps.expand(illumination_copy(image.crop(box)), border=PAD, fill=255).save(path)
        read = sorted((dict(w, x=w['x'] - PAD + box[0], y=w['y'] - PAD + box[1])
                       for row in tsv_lines(engine(path, settings, tsv=True, psm=7)) for w in row['words']),
                      key=lambda w: w['x'])
        if not read:
            previous_cut = None
            continue
        if fragment:
            # La lectura local debe terminar completando la palabra observada («con» → «n»).
            last = read[-1]
            if not (last['text'].rstrip('.,;:').endswith(first['text'].rstrip('.,;:')) and last.get('conf', 0) >= 70):
                previous_cut = None
                continue
            reliable = all(w.get('conf', 0) >= 80 for w in read[:-1])
        else:
            reliable = all(w.get('conf', 0) >= 80 for w in read)
        if not reliable or not any(sum(c.isalpha() for c in w['text']) >= 3 and w.get('conf', 0) >= 85 for w in read):
            previous_cut = None
            continue
        merged = read + (words[1:] if fragment else words)
        left = min(w['x'] for w in merged)
        result[index] = dict(line, words=merged, text=' '.join(w['text'] for w in merged), x=left,
                             w=max(w['x'] + w['w'] for w in merged) - left)
        changed = True
        previous_cut = result[index]
    if not changed:
        return lines, []
    return result, ['relectura óptica del inicio de líneas del cuerpo cortadas por la izquierda']


def recover_missing_bands(image, lines, folder, settings, engine):
    """Releer franjas del cuerpo que ninguna lectura transcribió pero contienen texto.

    Un bloque completo (por ejemplo, el destinatario entre la fecha y el asunto) puede
    quedar sin ninguna palabra en todas las pasadas. Se busca un hueco vertical grande
    entre dos líneas leídas que, sin embargo, contiene componentes con forma de letras;
    se relee solo esa franja y se aceptan únicamente líneas con buena confianza.
    """
    prose = [line for line in lines if sum(w.get('conf', 0) >= 80 for w in line.get('words', [])) >= 5]
    if len(prose) < 4:
        return lines, []
    components = text_components(image)
    if len(components) < 30:
        return lines, []
    width, height = image.size
    heights = [w['h'] for line in prose for w in line['words'] if w.get('conf', 0) >= 80 and len(w['text']) >= 3]
    typical = _quantile(heights, .5) if heights else 20
    margin = _quantile([line['x'] for line in prose], .25)
    right = _quantile([line['x'] + line['w'] for line in prose], .75)
    ordered = sorted((line for line in lines if line.get('words')), key=lambda line: line['y'])
    result = list(lines)
    added = []
    for upper, lower in zip(ordered, ordered[1:]):
        top, bottom = upper['y'] + upper['h'], lower['y']
        if bottom - top < typical * 3 or top < height * .08 or bottom > height * .9:
            continue
        xs, ys = components[:, 0] * width, components[:, 1] * height
        ink = components[(ys > top + typical * .3) & (ys < bottom - typical * .3) & (xs >= margin - typical) & (xs <= right + typical)]
        # Varias letras alineadas: no un trazo, una sombra ni el borde de un logotipo.
        if len(ink) < 12:
            continue
        box = (max(0, int(margin - typical)), int(top + 2), min(width, int(right + typical)), int(bottom - 2))
        path = folder / f'franja-{len(added)}-{int(top)}.png'
        ImageOps.expand(illumination_copy(image.crop(box)), border=PAD, fill=255).save(path)
        for row in tsv_lines(engine(path, settings, tsv=True, psm=6)):
            words = [dict(w, x=w['x'] - PAD + box[0], y=w['y'] - PAD + box[1]) for w in row['words']]
            letters = sum(len(w['text']) for w in words)
            confidence = sum(w.get('conf', 0) * len(w['text']) for w in words) / max(1, letters)
            if confidence < 75 or not any(sum(c.isalpha() for c in w['text']) >= 3 and w.get('conf', 0) >= 85 for w in words):
                continue
            words = [w for w in words if w.get('conf', 0) >= 50]
            left = min(w['x'] for w in words)
            top_word = min(w['y'] for w in words)
            added.append(dict(row, words=words, text=' '.join(w['text'] for w in words), x=left, y=top_word,
                              w=max(w['x'] + w['w'] for w in words) - left, h=max(w['y'] + w['h'] for w in words) - top_word,
                              group=('franja', int(top), row['group'])))
    if not added:
        return lines, []
    return sorted(result + added, key=lambda line: (line['y'], line['x'])), ['relectura óptica de franjas del cuerpo sin lectura que contienen texto']


def incomplete_regions(lines, size, components):
    if coverage(lines, size, components) < .75:
        return True
    # Una cabecera bien leída no compensa un cuerpo o pie sin transcribir.
    for top, bottom in ((.05, .3), (.3, .6), (.6, .8), (.8, .95)):
        region = components[(components[:, 1] >= top) & (components[:, 1] < bottom)]
        if len(region) >= 30 and coverage(lines, size, region) < .6:
            return True
    return False


def _overlap(word, other):
    dx = max(0, min(word['x'] + word['w'], other['x'] + other['w']) - max(word['x'], other['x']))
    dy = max(0, min(word['y'] + word['h'], other['y'] + other['h']) - max(word['y'], other['y']))
    return dx * dy


def _same_row(word, line):
    top = max(word['y'], line['y'])
    bottom = min(word['y'] + word['h'], line['y'] + line['h'])
    return bottom - top >= .5 * min(word['h'], line['h'])


# Una palabra de la primera lectura sustituye a otra lectura del mismo lugar solo si
# es claramente más fiable; así no se pierde texto por una pasada de iluminación peor.
RELIABLE = 90
MARGIN = 8


def retain_missing_words(previous, recovered):
    """Una mejora global de cobertura no autoriza perder texto ya reconocido.

    Se decide palabra por palabra, comparando lecturas de los mismos píxeles:
    - si ambas pasadas leen el mismo lugar, se conserva la lectura más fiable;
    - una o dos palabras fiables de la primera lectura que faltan en la segunda se
      insertan en su misma fila, en su posición horizontal;
    - una frase ausente (tres palabras o un identificador) se añade como línea propia,
      igual que antes; nunca se insertan residuos sueltos de baja confianza.
    """
    result = [dict(line, words=[dict(word) for word in line.get('words', [])]) for line in recovered]
    recognized = [word for line in result for word in line['words']]
    changed = set()
    for line in previous:
        missing = []
        for word in line.get('words', []):
            if word.get('conf', 0) < 70 or len(word['text']) < 2:
                continue
            matches = [other for other in recognized
                       if _overlap(word, other) >= .4 * min(word['w'] * word['h'], other['w'] * other['h'])]
            if matches:
                if len(matches) == 1 and word.get('conf', 0) >= RELIABLE and matches[0]['text'] != word['text'] \
                        and matches[0].get('conf', 0) + MARGIN <= word['conf'] and any(c.isalpha() for c in word['text']):
                    other = matches[0]
                    other.update(text=word['text'], conf=word['conf'], x=min(other['x'], word['x']),
                                 w=max(other['x'] + other['w'], word['x'] + word['w']) - min(other['x'], word['x']))
                    changed.update(id(row) for row in result if any(w is other for w in row['words']))
                continue
            missing.append(word)
        if len(missing) < 3 and not any(any(char.isdigit() for char in word['text']) and len(word['text']) >= 5 for word in missing):
            # Una o dos palabras fiables sueltas (p. ej. «Reciba» antes de «un cordial»)
            # se insertan en su fila; antes se descartaban. Una frase completa ausente
            # (tres o más palabras) se sigue añadiendo como línea propia.
            for word in missing:
                if word.get('conf', 0) < RELIABLE or sum(c.isalpha() for c in word['text']) < 2:
                    continue
                rows = [candidate for candidate in result if candidate['words'] and _same_row(word, candidate)]
                if len(rows) == 1:
                    inserted = dict(word)
                    rows[0]['words'].append(inserted)
                    recognized.append(inserted)
                    changed.add(id(rows[0]))
            continue
        left, top = min(word['x'] for word in missing), min(word['y'] for word in missing)
        result.append(dict(line, text=' '.join(word['text'] for word in missing), words=missing, x=left, y=top,
                           w=max(word['x'] + word['w'] for word in missing) - left,
                           h=max(word['y'] + word['h'] for word in missing) - top))
    for line in result:
        if id(line) in changed:
            line['words'].sort(key=lambda word: word['x'])
            words = line['words']
            left = min(word['x'] for word in words)
            line.update(text=' '.join(word['text'] for word in words), x=left,
                        w=max(word['x'] + word['w'] for word in words) - left)
    return sorted(result, key=lambda line: (line['y'], line['x']))
