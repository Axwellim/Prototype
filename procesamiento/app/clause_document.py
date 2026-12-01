"""Lectura regional y orden de documentos con cláusulas numeradas."""
import re
from statistics import median

from .coverage import illumination_copy
from .formal_text import email_from_ocr
from .layout import tsv_lines
from rapidfuzz.distance import Levenshtein

CLAUSE = re.compile(r'^\d+[.,]?\s+CL[AÁ]USULA\b', re.I)
SECTION = re.compile(r'^\d+\.\d+[.,]?\s+')
CONTACT = re.compile(r'^(?:Para\s+(?:(?:el|la)\s+)?[A-ZÁÉÍÓÚÑ][A-ZÁÉÍÓÚÑ\d-]+\b|(?i:A la atenci[oó]n\b|Tel[eé]fono\b|Email\b))')


def auxiliary_footer(line, height):
    if line['y'] < height * .85:
        return False
    text = line['text']
    return bool(re.search(r'Administraci[oó]n\s+20\d{2}\s*[-–]\s*20\d{2}', text, re.I) or
                (re.search(r'\b20\d{2}\s*[-–]\s*20\d{2}\b',text) and re.search(r'\bParroqui',text,re.I)) or
                (re.search(r'www', text, re.I) and re.search(r'Parroqui|yahoo|2570', text, re.I)) or
                (re.search(r'\bParroqui', text, re.I) and re.search(r'\S+\.(?:com|es|ec|org)\b', text, re.I)
                 and sum(char.isdigit() for char in text) >= 8))


def render_clause_lines(lines):
    """Reflujo por separación física; mantiene cláusulas, listas y correspondencia."""
    typical = median([word['h'] for line in lines for word in line.get('words', [])
                      if len(word['text']) >= 3]) if lines else 20
    output, previous = '', None
    previous_kind = None
    for line in lines:
        text = line['text'].strip()
        if not text:
            continue
        words = line.get('words', [])
        if len(words) > 2 and words[0]['text'] in ('e', 'o'):
            printed_height = median(w['h'] for w in words[1:])
            if words[0]['h'] < printed_height*.7 and words[0]['w'] < printed_height*.7:
                text = '- ' + ' '.join(w['text'] for w in words[1:])
        email = email_from_ocr(text) if re.match(r'^Email\b', text, re.I) else None
        if email:
            text = re.sub(r'^(Email)\s*(:?).*$', lambda m: m[1] + m[2] + ' ' + email, text, flags=re.I)
        kind = ('clause' if CLAUSE.match(text) else 'section' if SECTION.match(text) else
                'contact' if CONTACT.match(text) else 'bullet' if re.match(r'^[•*+\-]\s', text) else
                'title' if text.isupper() else 'prose')
        if kind == 'bullet':
            text = re.sub(r'^[•*+\-]\s*', '- ', text)
        if previous is not None:
            gap = line['y'] - previous['y'] - previous['h']
            if kind == previous_kind == 'title':
                separator = ' '
            elif kind in ('clause', 'section') or previous_kind in ('clause', 'section', 'title'):
                separator = '\n\n'
            elif kind in ('contact', 'bullet') or previous_kind == 'contact':
                separator = '\n\n' if gap > typical * 1.6 else '\n'
            else:
                separator = '\n\n' if gap > typical * 1.6 else ' '
            output += separator
        output += text
        previous, previous_kind = line, kind
    return output.strip() + '\n'


def split_signer_columns(lines, width):
    """Dos rótulos «Por» alineados autorizan ordenar los firmantes por columna."""
    anchors = [(index, [w for w in line.get('words', []) if re.fullmatch('Por', w['text'], re.I)])
               for index, line in enumerate(lines)]
    anchors = [(i, words) for i, words in anchors if len(words) == 2 and words[1]['x']-words[0]['x'] > width*.3]
    if len(anchors) != 1:
        return lines, False
    index, words = anchors[0]
    tail = lines[index:]
    if not 2 <= len(tail) <= 8 or not all(any(w['x'] < words[1]['x'] for w in line['words']) and
                                         any(w['x'] >= words[1]['x'] for w in line['words']) for line in tail):
        return lines, False
    boundary = words[1]['x'] - 5
    columns = []
    for right in (False, True):
        local = []
        for line in tail:
            kept = [word for word in line['words'] if (word['x'] >= boundary) == right]
            local.append(dict(line, text=' '.join(w['text'] for w in kept), words=kept))
        columns.append({'text':'\n'.join(l['text'] for l in local),'y':tail[0]['y'],
                        'h':tail[-1]['y']+tail[-1]['h']-tail[0]['y'],'words':[]})
    # Usar bloques explícitos para no volver a entrelazar nombres/cargos.
    return lines[:index] + columns, True


def preserve_contact_reading(candidate, previous):
    """Conservar un correo válido de la primera lectura si la segunda pierde @."""
    result = []
    for line in candidate:
        text = line['text']
        if re.match(r'^Email\b', text, re.I) and email_from_ocr(text) is None:
            matches = [old for old in previous if re.match(r'^Email\b', old['text'], re.I)
                       and abs(old['y']-line['y']) < max(old['h'],line['h'])]
            if len(matches) == 1:
                old_email = email_from_ocr(matches[0]['text'])
                observed = re.sub(r'^Email\s*:?\s*', '', text, flags=re.I)
                if old_email and Levenshtein.distance(observed, old_email) <= 2:
                    line = dict(line, text=re.sub(r'^(Email)\s*(:?).*$', lambda m: m[1]+m[2]+' '+old_email, text, flags=re.I))
        result.append(line)
    return result


def read_clause_document(image, lines, folder, settings, recognize):
    width, height = image.size
    clauses = [line for line in lines if CLAUSE.match(line['text'])]
    if not clauses:
        return None
    titles = [line for line in lines if line['y'] < height*.35 and
              re.match(r'^CONVENIO\s+DE\s+', line['text'], re.I)]
    if titles:
        top = min(line['y'] for line in titles)
    elif min(line['y'] for line in clauses) < height*.3:
        top = min(line['y'] for line in clauses)
    else:
        starts = [line for line in lines if height*.12 < line['y'] < height*.35 and
                  sum(w.get('conf',0) >= 65 and len(w['text']) >= 3 for w in line.get('words', [])) >= 5]
        if not starts:
            return None
        top = min(line['y'] for line in starts)
    # Una continuación puede preceder a la primera cláusula de esta hoja.
    # No confundir ese párrafo con un membrete por estar encima del número.
    preceding = [line for line in lines if line['y'] < top and
                 sum(word.get('conf',0) >= 65 and sum(c.isalpha() for c in word['text']) >= 3
                     for word in line.get('words', [])) >= 6]
    if preceding:
        top = min(line['y'] for line in preceding)
    footers = [line for line in lines if auxiliary_footer(line, height)]
    bottom = min((line['y'] for line in footers), default=height)
    body_words = [[word for word in line.get('words', [])
                   if word.get('conf', 0) >= 65 and len(word['text']) >= 3]
                  for line in lines if top <= line['y'] < bottom]
    body_words = [words for words in body_words if len(words) >= 5]
    if not body_words:
        return None
    row_height = median(word['h'] for words in body_words for word in words)
    # Excluir el borde fotografiado evita que PSM 6 lo mezcle con cada fila.
    # El margen se deriva de las palabras impresas, no de una plantilla fija.
    left = max(0, min(word['x'] for words in body_words for word in words)-round(row_height*2))
    right = min(width, max(round(width*.93), max(word['x']+word['w'] for words in body_words for word in words)+round(row_height*2)))
    box = (left, max(0, top-12), right, min(height, bottom-8 if footers else height))
    path = folder / 'clausulas-contenido.png'
    illumination_copy(image.crop(box)).save(path)
    candidate = tsv_lines(recognize(path, settings, tsv=True, psm=6))
    if not candidate or sum(CLAUSE.match(line['text']) is not None for line in candidate) < len(clauses):
        return None
    if sum(sum(char.isalpha() for char in line['text']) for line in candidate) < sum(
            sum(char.isalpha() for char in line['text']) for line in lines if top <= line['y'] < bottom)*.8:
        return None
    candidate = [dict(line, x=line['x']+box[0], y=line['y']+box[1],
                      words=[dict(w,x=w['x']+box[0],y=w['y']+box[1]) for w in line['words']]) for line in candidate]
    # Una franja de pie mal leída inicialmente puede aparecer nítida tras el recorte.
    footer_y = min((line['y'] for line in candidate if auxiliary_footer(line,height)), default=height)
    candidate = [line for line in candidate if line['y'] < footer_y]
    # Restos del borde bajo el cuerpo: símbolos aislados, separados de la última
    # fila por un gran vacío. No retirar números de documento ni texto legible.
    while len(candidate) > 1:
        last, before = candidate[-1], candidate[-2]
        words = last.get('words', [])
        if not (last['y'] > height*.85 and last['y']-before['y']-before['h'] > row_height*4
                and words and all(sum(c.isalpha() for c in w['text']) < 3 for w in words)
                and not re.search(r'\d{3}',last['text'])
                and sum(w.get('conf',100) < 60 for w in words) >= 2):
            break
        candidate.pop()
    candidate = preserve_contact_reading(candidate, lines)
    candidate, columns = split_signer_columns(candidate, width)
    if columns:
        text = render_clause_lines(candidate[:-2]).rstrip() + '\n\n' + '\n\n'.join(l['text'] for l in candidate[-2:]) + '\n'
    else:
        text = render_clause_lines(candidate)
    return text
