"""Recuperación de membrete y despedida en correspondencia identificada."""
import re
from pathlib import Path

from .coverage import illumination_copy
from .formal_regions import DATE, NAME, confidence, clean_role_line
from .layout import tsv_lines


def exclude_municipal_logo(text):
    return re.sub(r'\A[^\S\r\n]*[\w -]{2,60}\r?\n[^\S\r\n]*MUNICIPIO[^\S\r\n]*\r?\n(?=[^\S\r\n]*(?:OFICIO|CIRCULAR|MEMORANDO|DELEGACI[ÓO]N)\b)', '', text)


def exclude_institutional_stationery(text):
    horizontal=r'[^\S\r\n]'
    text=re.sub(r'\A'+horizontal+r'*GAD'+horizontal+r'+Parroquial'+horizontal+r'*\r?\n'+horizontal+r'*[^\W\d_][\w -]{1,60}\r?\n'+horizontal+r'*[-–—]'+horizontal+r'*[^\r\n]{2,80}?'+horizontal+r'*[-–—]'+horizontal+r'*\r?\n(?='+horizontal+r'*(?:OFICIO|CIRCULAR|MEMORANDO|DELEGACI[ÓO]N)\b)', '', text,flags=re.I)
    footer=re.search(r'(?:\A|\r?\n)'+horizontal+r'*Administraci[oó]n'+horizontal+r'+20\d{2}'+horizontal+r'*[-–—]'+horizontal+r'*20\d{2}'+horizontal+r'*\r?\n(?P<band>[^\r\n]{1,300}(?:\r?\n[^\r\n]{1,300}){0,2})\s*\Z',text,re.I)
    if footer:
        band=footer['band']
        if (re.search(r'[\w.+-]+@[\w.-]+\.[a-z]{2,}',band,re.I)
                and re.search(r'\b(?:www\.|https?://)',band,re.I)
                and re.search(r'\b\d{3,}\s+\d{3,}\s*[-–—]\s*\d{3,}\s+\d{3,}\b',band)):
            text=text[:footer.start()].rstrip()+'\n'
    return text


def exclude_conagopare_header(text):
    """Apartar solo el logotipo inicial; conservar menciones y firmas del cuerpo."""
    lines=text.splitlines(keepends=True)
    logo=next((i for i,line in enumerate(lines[:10]) if re.fullmatch(
        r'\s*[^\w\s]*\s*(?:[yY][,\s]+)?[Cc]onagopare(?:\s+[A-Za-z]{1,2})?\s*[^\w\s]*\s*',line)),None)
    if logo is None:
        return text
    def auxiliary(line):
        value=line.strip()
        if value.casefold()=='nacional':
            return True
        if re.search(r'\d',value) or re.fullmatch(r'(?:Sr|Sra|Dr|Dra|Ing|Lic|Abg|Econ)\.?',value,re.I):
            return False
        return sum(char.isalpha() for char in value)<=2 or (len(value.split())<=3 and all(len(token)<=2 for token in value.split()))
    if any(not auxiliary(line) for line in lines[:logo]):
        return text
    end=logo+1
    while end<len(lines) and auxiliary(lines[end]):
        end+=1
    return ''.join(lines[end:])


def recover_stationery(image, lines, folder, settings, engine):
    height, width = image.height, image.width
    dates = [line for line in lines if line['y'] < height * .3 and DATE.search(line['text'])]
    identifiers = [line for line in lines if line['y'] < height * .35 and re.match(r'^(?:Oficio|Circular|Delegaci[oó]n|Memorando|Resoluci[oó]n)\s+(?:Nro|N[°ºo.]|No)', line['text'], re.I)]
    greetings = [line for line in lines if re.match(r'^De\s+(?:mis?|nuestras?)\s+consideraci[oó]n(?:es)?', line['text'], re.I)]
    if len(dates) != 1:
        return lines, []
    date = dates[0]
    result = list(lines)
    operations = []
    if len(identifiers)==1:
        identifier=identifiers[0]
        removed=[line for line in result if min(date['y'],identifier['y'])<=line['y']<max(date['y'],identifier['y'])
                 and line not in (date,identifier) and line['h']<min(date['h'],identifier['h'])*.5 and confidence(line)<60
                 and not any(char.isdigit() for char in line['text'])]
        if removed:
            result=[line for line in result if line not in removed]
            operations.append('exclusión de fragmentos diminutos de baja confianza entre fecha e identificador')
        for line in result:
            if line is date and ',,' in line['text']:
                result=[dict(old,text=re.sub(r',{2,}',',',old['text'])) if old is date else old for old in result]
                operations.append('normalización de comas duplicadas por OCR en la fecha')
    left_heading = [line for line in lines if line['y'] < date['y'] and line['x'] + line['w'] < date['x']
                    and sum(char.isalpha() for char in line['text']) >= 4 and confidence(line) >= 65]
    labels = [line for line in left_heading if re.search(r'\bGAD\s+Parroquial\b|\bMunicipalidad\b|\bJunta\b', line['text'], re.I)]
    if labels and len(left_heading) >= 2:
        # Solo el bloque gráfico lateral anterior a la fecha, nunca menciones
        # institucionales del destinatario, cuerpo o firmante. Sin OCR adicional.
        result = [line for line in result if not (line['y'] < date['y'] and line['x'] + line['w'] < date['x'])]
        operations.append('exclusión del membrete decorativo anterior a la fecha y separado del identificador')
    if len(identifiers) != 1 or len(greetings) != 1:
        return result, operations
    identifier, greeting = identifiers[0], greetings[0]
    if not date['y'] < identifier['y'] < greeting['y']:
        return result, operations
    names = [line for line in lines if line['y'] > height * .55 and NAME.match(line['text'])]
    for name in names:
        cleaned = clean_role_line(name)
        if cleaned is not name:
            result = [cleaned if line is name else line for line in result]
            operations.append('separación de marcas diminutas de baja confianza junto al nombre impreso')
    if len(names) == 1 and not any(re.fullmatch(r'Atentamente\s*[,.:]?', line['text'], re.I) for line in lines):
        name = names[0]
        body = [line for line in lines if greeting['y'] < line['y'] < name['y'] and confidence(line) >= 70 and len(line['text'].split()) >= 3]
        if body:
            last = max(body, key=lambda line: line['y'])
            margin = max(8, round(last['h'] * .4))
            box = (max(0, min(line['x'] for line in body) - margin), last['y'] + last['h'],
                   min(width, max(line['x'] + line['w'] for line in body) + margin), max(last['y'] + last['h'] + 1, name['y'] - margin))
            if last['h'] * 2 < box[3] - box[1] < height * .2:
                path = Path(folder) / 'despedida-local.png'
                illumination_copy(image.crop(box)).save(path)
                recovered = tsv_lines(engine(path, settings, tsv=True, psm=6))
                for line in recovered:
                    words = [word for word in line['words'] if word.get('conf', 0) >= 60 and re.fullmatch(r'Atentamente\s*[,.:]?', word['text'], re.I)]
                    if len(words) == 1:
                        word = words[0]
                        absolute = dict(word, x=word['x'] + box[0], y=word['y'] + box[1])
                        result.append({'text': word['text'], 'x': absolute['x'], 'y': absolute['y'], 'w': word['w'], 'h': word['h'], 'words': [absolute], 'group': ('despedida', 'local')})
                        operations.append('recuperación óptica de la despedida omitida antes del firmante')
                        break
    contacts = [line for line in lines if re.match(r'^(?:CEL|TEL|Contacto)\s*[.:]', line['text'], re.I) and re.search(r'\d{7,}', line['text'])]
    if contacts:
        end = max(line['y'] + line['h'] for line in contacts)
        previous_count = len(result)
        result = [line for line in result if not (line['y'] > end and confidence(line) < 60 and sum(char.isalpha() for char in line['text']) <= 3 and not any(char.isdigit() for char in line['text']))]
        if len(result) < previous_count:
            operations.append('separación de fragmentos marginales de baja confianza posteriores al contacto')
    return sorted(result, key=lambda line: (line['y'], line['x'])), operations
