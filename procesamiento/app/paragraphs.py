"""Reflujo conservador del cuerpo de oficios; conserva encabezado y firmantes."""
import re

GREETING = re.compile(r'^De\s+(?:mis?|nuestras?)\s+consideraci[oó]n(?:es)?[\s.,:;—–-]*$', re.I)
CLOSING = re.compile(r'^A[tf]entamente[\s.,:;—–-]*$', re.I)
LABEL = re.compile(r'^(?:Antecedentes?|Asunto|Fecha|Lugar|Direcci[oó]n|Hora|Anexos?|Observaciones|Nota)\s*:', re.I)


def structural(line):
    if re.match(r'^Nota\s*:', line, re.I) and len(line.split()) >= 5:
        return False
    return (line.isupper() or bool(LABEL.match(line)) or (line.endswith(':') and len(line.split()) <= 4) or
            bool(re.match(r'^(?:[✓✔•*▪+-][.]?\s|\d+[.)]\s|[A-Za-z][)]\s)', line)) or '\t' in line or '|' in line)


def reflow_paragraphs(text, body_only=False):
    lines = text.splitlines()
    greeting = next((index for index, line in enumerate(lines) if GREETING.fullmatch(line.strip())), None)
    closing = next((index for index, line in enumerate(lines) if CLOSING.fullmatch(line.strip())), len(lines))
    if body_only:
        start = 0
    elif greeting is not None:
        start = greeting + 1
    elif closing < len(lines) and lines and len(lines[0].split()) >= 6 and not structural(lines[0]):
        # Continuación de un oficio en una página que empieza directamente con prosa.
        start = 0
    else:
        return text
    if closing <= start:
        return text
    output = ''
    previous = None
    blank = False
    quoted_title = False
    letter_item = False
    body_lines = lines[start:closing]
    for index, raw in enumerate(body_lines):
        line = raw.strip()
        if not line:
            blank = True
            continue
        title_start = False
        if line.startswith(('“', '«', '"')) and line[1:].isupper():
            quote_end = {'“': '”', '«': '»', '"': '"'}[line[0]]
            # Solo títulos entrecomillados cerrados, con un máximo de ocho filas.
            # Una comilla suelta no puede absorber los párrafos siguientes.
            for following in body_lines[index+1:index+9]:
                if quote_end in following:
                    title_start = True
                    break
                if following.strip() and not following.isupper():
                    break
        if previous is not None:
            if letter_item and previous.endswith(';') and line[:1].isupper():
                separator = '\n\n'
                letter_item = False
            elif quoted_title or (title_start and previous.endswith(':')):
                separator = ' '
            elif (re.match(r'^(?:\d+[.)]|[A-Za-z][)])\s',previous) and len(previous.split())>=5 and not structural(line) and (not blank or line[:1].islower())) or (
                    re.fullmatch(r'[A-ZÁÉÍÓÚÑ]{2,12}\.',line) and re.search(r'\b(?:de|del|en|con)$',previous,re.I)):
                separator = ' '
            elif structural(previous) or structural(line):
                separator = '\n\n' if blank else '\n'
            else:
                terminal = bool(re.search(r'[.!?:;][”"\')]*$', previous))
                connector = bool(re.search(r'\b(?:de|del|la|el|y|a|con|sus|un|una|para|los|las|por|en|al)$', previous, re.I))
                continuation = not terminal and (line[:1].islower() or connector)
                separator = '\n\n' if blank and not continuation else ' '
            output += separator
        output += line
        if re.match(r'^[A-Za-z][)]\s',line):
            letter_item = True
        elif structural(line):
            letter_item = False
        if not quoted_title and title_start:
            closing_quote = {'“': '”', '«': '»', '"': '"'}[line[0]]
            quoted_title = closing_quote not in line[1:]
        elif quoted_title and any(char in line for char in '”»"'):
            quoted_title = False
        previous, blank = line, False
    if not output:
        return text
    prefix = '\n'.join(lines[:start]).rstrip()
    suffix = '\n'.join(lines[closing:]).strip('\n')
    result = (prefix + '\n\n' if prefix else '') + output
    if suffix:
        result += '\n\n' + suffix
    return result + ('\n' if text.endswith('\n') else '')


def format_ocr_letter(text):
    """Separa títulos del emisor y viñetas; reúne únicamente el asunto."""
    text='\n'.join(re.sub(r'\b(al|el)\s+\|(?=\s+[A-ZÁÉÍÓÚ])',r'\1 I',line)
                   if line.count('|')==1 and len(line.split())>=8 else line for line in text.split('\n'))
    lines=text.splitlines()
    lines = [re.sub(r'^(ASUNTO)\s*[.:]\s*[-–—]?\s*', r'\1: - ', line, flags=re.I)
             if re.match(r'^ASUNTO\s*[.:]\s*[-–—]', line, re.I) else line for line in lines]
    greeting=next((i for i,line in enumerate(lines) if GREETING.fullmatch(line.strip())),None)
    if greeting is None:
        return text
    subject=next((i for i,line in enumerate(lines[:greeting]) if re.match(r'^ASUNTO\s*:',line,re.I)),None)
    if subject is not None:
        # El asunto puede preceder al destinatario. No absorber sus nombres/cargos.
        end = subject + 1
        while end < greeting:
            line = lines[end].strip()
            if not line or re.match(r'^(?:Ing(?:enier[oa])?|Econ|Lic|Dr[a]?|Sr[a]?|Señor[a]?|Abg|Arq)\.?\s', line, re.I):
                break
            if re.match(r'^(?:Presentes?\s*[.\-]*|President[ea]|Director[ae]?|Gobierno\s+Aut[oó]nomo)\b', line, re.I):
                break
            end += 1
        lines[subject:end]=[' '.join(line.strip() for line in lines[subject:end] if line.strip())]
    # Solo los títulos consecutivos al comienzo: no modifica los datos del destinatario.
    title_end=0
    while title_end<len(lines) and lines[title_end].strip() and lines[title_end].isupper():
        title_end+=1
    if title_end>=2 and not re.search(r'OFICIO|ASUNTO', ' '.join(lines[:title_end]),re.I):
        lines[:title_end]='\n\n'.join(lines[:title_end]).splitlines()
    output=[]
    for line in lines:
        if line.isupper() and re.match(r'^(?:RURAL|PARROQUIAL|PROVINCIAL)\s+DE\b', line) and output and output[-1].isupper() and re.match(r'^(?:PRESIDENT|DIRECTOR|SECRETAR|VOCAL)', output[-1]):
            output[-1] += ' ' + line
            continue
        if re.match(r'^\s*\+[.]?\s+',line):
            line=re.sub(r'^\s*\+[.]?\s+','- ',line)
        if line.startswith('- ') and output and not output[-1] and len(output)>=2 and output[-2].startswith('- '):
            output.pop()
        elif line.startswith('- ') and output and output[-1] and not output[-1].startswith('- '):
            output.append('')
        output.append(line)
    return '\n'.join(output)+ ('\n' if text.endswith('\n') else '')
