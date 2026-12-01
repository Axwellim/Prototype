"""Relectura de listas impresas de destinatarios, sin repertorios de personas."""
import re
from statistics import median
from .layout import tsv_lines, render_lines
from .coverage import illumination_copy
from pathlib import Path

TITLE=re.compile(r'^(?:Ingenier[oa]|Licenciad[oa]|Doctor[a]?|Mag[ií]ster|Economista|Señor[a]?)$',re.I)
ROLE=re.compile(r'^PRESIDENT[EA]\b',re.I)


def fragmented_addressees(lines):
    titles=[line for line in lines if TITLE.fullmatch(line['text'])]
    roles=[line for line in lines if ROLE.match(line['text'])]
    if len(titles)<3 or len(roles)<3:
        return False
    presents=[line for line in lines if re.fullmatch('Presente',line['text'],re.I)]
    if len(titles)<len(roles) or len(presents)<len(roles):
        return True
    if any(line['text'].count(')')>line['text'].count('(') for line in roles):
        return True
    first=min(line['y'] for line in titles)
    last=max(line['y'] for line in roles)
    fragments=[line for line in lines if first<line['y']<last and not TITLE.fullmatch(line['text'])
               and sum(sum(c.isalpha() for c in word['text'])>=3 for word in line.get('words',[]))<=1
               and any(word.get('conf',100)<65 for word in line.get('words',[]))]
    return len(fragments)>=2


def recover_addressees(image,lines,folder,settings,recognize):
    roles=[line for line in lines if ROLE.match(line['text'])]
    titles=[line for line in lines if TITLE.fullmatch(line['text'])]
    presents=[line for line in lines if re.fullmatch('Presente',line['text'],re.I)]
    if len(roles)<3 or len(titles)<3 or len(presents)<3:
        return None
    bottom=max(line['y']+line['h'] for line in presents)
    row_h=median(w['h'] for line in roles for w in line['words'] if len(w['text'])>=3)
    top=max(0,min(min(line['y'] for line in titles),min(line['y'] for line in roles)-round(row_h*5)))
    left=max(0,round(median(line['x'] for line in roles)-row_h))
    kept=[line for line in lines if top<=line['y']<bottom]
    right=min(image.width,max(w['x']+w['w'] for line in kept for w in line['words'] if w.get('conf',0)>=65)+round(row_h))
    path=folder/'destinatarios.png'
    illumination_copy(image.crop((left,max(0,top-10),right,bottom+10))).save(path)
    config=settings
    if any(line['text'].count(')')>line['text'].count('(') for line in roles) and settings.refinement_tessdata_dir and (Path(settings.refinement_tessdata_dir)/'spa.traineddata').is_file():
        config=settings.model_copy(update={'tessdata_dir':settings.refinement_tessdata_dir})
    local=tsv_lines(recognize(path,config,tsv=True,psm=6))
    if sum(ROLE.match(line['text']) is not None for line in local)<len(roles) or sum(TITLE.fullmatch(line['text']) is not None for line in local)<len(titles):
        return None
    result=[]
    for line in local:
        text=line['text'].strip()
        if TITLE.fullmatch(text) and result:
            result.append('')
        result.append(text)
    prefix=render_lines([line for line in lines if line['y']+line['h']<top]).rstrip()
    suffix=render_lines([line for line in lines if line['y']>=bottom]).strip()
    return (prefix+'\n\n' if prefix else '')+'\n'.join(result)+'\n\n'+suffix+'\n'
