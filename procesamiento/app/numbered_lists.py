"""Recuperación óptica de listas anunciadas por un encabezado, sin inferir números."""
import re
from difflib import SequenceMatcher
from pathlib import Path

from .coverage import illumination_copy
from .layout import tsv_lines


ITEM = re.compile(r'^(\d{1,2})[.,)]\s+(.+)$')


def recover_numbered_list(text, image, lines, folder, settings, engine):
    anchors = [line for line in lines if re.search(r'\b(?:orden del d[ií]a|siguiente agenda)\s*:', line['text'], re.I)]
    if len(anchors) != 1:
        return text
    anchor = anchors[0]
    top = round(anchor['y'] + anchor['h'] + 2)
    left = round(max(0, anchor['x'] - image.width*.07))
    bottom = round(min(image.height*.9, top + image.height*.29))
    if bottom <= top:
        return text
    crop = illumination_copy(image.crop((left, top, round(image.width*.96), bottom)))
    crop = crop.resize((crop.width*2, crop.height*2))
    path = Path(folder)/'lista-numerada-local.png'
    crop.save(path)
    local = tsv_lines(engine(path, settings, tsv=True, psm=6))
    items = []
    for line in local:
        match = ITEM.match(line['text'].strip())
        if match:
            number = int(match[1])
            if number != len(items)+1:
                return text
            words = line['words']
            content_x = words[1]['x'] if len(words)>1 else line['x']+line['h']
            items.append({'number':number,'text':match[2],'x':content_x,'bottom':line['y']+line['h'],'height':line['h']})
        elif items:
            previous = items[-1]
            if line['x'] < previous['x'] - previous['height']*.6 or line['y']-previous['bottom'] > previous['height']*1.4:
                break
            previous['text'] += ' '+line['text'].strip()
            previous['bottom'] = line['y']+line['h']
    if len(items)<3:
        return text
    def phrase(words):
        return r'\s+'.join(re.escape(word) for word in words)
    first = re.search(phrase(items[0]['text'].split()[:3]),text)
    if not first:
        return text
    last_words = items[-1]['text'].split()[-4:]
    endings = list(re.finditer(phrase(last_words),text[first.start():]))
    if len(endings)!=1:
        return text
    start, end = first.start(), first.start()+endings[0].end()
    prefix = text[:start]
    # Incluir un marcador ya reconocido únicamente al comienzo de esa fila.
    marker = re.search(r'(?m)^\s*1[.)]\s*$',prefix)
    if marker and not prefix[marker.end():].strip():
        start = marker.start()
    observed = '\n'.join(f"{item['number']}. {item['text']}" for item in items)
    plain = lambda value: re.sub(r'[^a-záéíóúüñ]+','',value.casefold())
    if SequenceMatcher(None,plain(text[start:end]),plain(observed),autojunk=False).ratio()<.94:
        return text
    # No permitir que una relectura de lista cambie cifras dentro de su contenido.
    old_numbers = re.findall(r'\d+',text[start:end])
    body_numbers = re.findall(r'\d+',' '.join(item['text'] for item in items))
    if any(number not in body_numbers and number not in [str(item['number']) for item in items] for number in old_numbers):
        return text
    return text[:start] + observed + text[end:]
