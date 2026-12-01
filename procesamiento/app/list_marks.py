"""Reconocer vistos confundidos con letras mediante posición y forma óptica."""
import re

import cv2
import numpy as np

# El trazo final del visto a veces se lee como un signo pegado a la «Y» («Y”», «Y.»).
MARK = re.compile(r'^[Yy][”“"\'’.,:;]?$')
ROW = re.compile(r'^[Yy][”“"\'’.,:;]?\s+[^:]{2,65}:')
RECOGNIZED = re.compile(r'^[✓✔]')


def _check_shape(image, mark):
    """El visto tiene un brazo izquierdo corto y bajo; la Y tiene dos brazos altos."""
    crop = image.crop((mark['x'], mark['y'], mark['x']+mark['w'], mark['y']+mark['h'])).convert('L')
    _, ink = cv2.threshold(np.array(crop), 0, 255, cv2.THRESH_BINARY_INV | cv2.THRESH_OTSU)
    count, labels, stats, _ = cv2.connectedComponentsWithStats(ink)
    if count < 2:
        return False
    component = 1 + int(np.argmax(stats[1:, cv2.CC_STAT_AREA]))
    ys, xs = np.where(labels == component)
    x0, x1, y0, y1 = xs.min(), xs.max(), ys.min(), ys.max()
    width, height = x1-x0+1, y1-y0+1
    if width < 6 or height < 6:
        return False
    left = ys[xs <= x0 + width*.2]
    right = ys[xs >= x0 + width*.8]
    bottom = xs[ys >= y0 + height*.85]
    return bool(left.size and right.size and bottom.size
                and left.min() > y0 + height*.3
                and right.min() < y0 + height*.25
                and float(np.median(bottom)) < x0 + width*.6)


def restore_checkmarks(text, lines, image):
    candidates = []
    for line in lines:
        words = line.get('words', [])
        if len(words) < 3 or not MARK.match(words[0]['text'].strip()):
            continue
        mark, following = words[:2]
        if not ROW.match(line['text']):
            continue
        if following['x'] - mark['x'] - mark['w'] < mark['w'] * .7:
            continue
        if _check_shape(image, mark):
            candidates.append(line)
    # Una lista: otra fila alineada con la misma forma, o un visto ya reconocido como tal.
    recognized = [line for line in lines if line.get('words') and RECOGNIZED.match(line['words'][0]['text'].strip())]
    confirmed = [line for line in candidates if any(
        other is not line and abs(other['x']-line['x']) <= max(12, line['words'][0]['w'])
        for other in candidates + recognized)]
    for line in confirmed:
        # Sustituir únicamente la fila ópticamente comprobada, antes del reflujo.
        pattern = r'(?m)^' + re.escape(line['text'].strip()) + r'\s*$'
        replacement = '✓' + re.sub(r'^[Yy][”“"\'’.,:;]?', '', line['text'].strip(), count=1)
        text = re.sub(pattern, lambda match: replacement, text, count=1)
    return text
