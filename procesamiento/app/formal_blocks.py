"""Recuperación regional de saludos omitidos y cierres con copia institucional."""
import re
from statistics import median
from .layout import tsv_lines,render_lines
from .coverage import illumination_copy
from .formal_regions import DATE
from .signatures import NAME,ROLE
from .paragraphs import reflow_paragraphs
from pathlib import Path


def recover_formal_blocks(image,lines,folder,settings,recognize):
    width,height=image.size
    if any(DATE.search(line['text']) for line in lines if line['y']<height*.3):
        return None
    role_words=[w for line in lines for w in line.get('words',[]) if ROLE.match(w['text'])]
    presents=[line for line in lines if re.fullmatch('Presente',line['text'],re.I)]
    copy_notes=[line for line in lines if re.match(r'^cc[.:]\s',line['text'],re.I)]
    printed=[line for line in lines if NAME.match(line['text'])]
    closing_mode=len(copy_notes)==1 and len(printed)==1 and len(role_words)==1
    salutation_mode=len(role_words)==1 and role_words[0]['y']<height*.35 and len(presents)==1
    if not (closing_mode or salutation_mode):
        return None
    body_rows=[]
    for line in lines:
        words=[w for w in line.get('words',[]) if w.get('conf',0)>=65 and sum(c.isalpha() for c in w['text'])>=3]
        if len(words)>=5 and line['y']<height*.85:
            body_rows.append(words)
    if not body_rows:
        return None
    typical=median(w['h'] for words in body_rows for w in words)
    left=max(0,min(w['x'] for words in body_rows for w in words)-round(typical))
    right=min(width,max(w['x']+w['w'] for words in body_rows for w in words)+round(typical))
    first_prose=min(min(w['y'] for w in words) for words in body_rows)
    top=max(0,min(first_prose,role_words[0]['y']-6*typical)) if salutation_mode else first_prose
    footer=[line for line in lines if line['y']>height*.85]
    bottom=copy_notes[0]['y']+copy_notes[0]['h']+12 if closing_mode else min((l['y'] for l in footer),default=height)
    box=(left,max(0,round(top)-12),right,min(height,round(bottom)))
    crop=illumination_copy(image.crop(box))
    if closing_mode:
        crop=illumination_copy(crop)
    path=folder/'bloques-formales.png';crop.save(path)
    precise=settings
    if settings.refinement_tessdata_dir and (Path(settings.refinement_tessdata_dir)/'spa.traineddata').is_file():
        precise=settings.model_copy(update={'tessdata_dir':settings.refinement_tessdata_dir})
    local=tsv_lines(recognize(path,precise,tsv=True,psm=6))
    previous=[l for l in lines if box[1]<=l['y']<bottom]
    if not local or sum(len(l['text'].split()) for l in local)<sum(len(l['text'].split()) for l in previous)*.8:
        return None
    if salutation_mode:
        if not any(ROLE.match(l['text']) for l in local) or not any(re.match(r'^De\s+(?:mi|mis|nuestra)\s+consideraci[oó]n',l['text'],re.I) for l in local):
            return None
    if closing_mode:
        closing=[(l,w) for l in local for w in l['words'] if re.fullmatch(r'Atentamente[,.:;]?',w['text'],re.I)]
        names=[l for l in local if NAME.match(l['text'])]
        notes=[l for l in local if re.match(r'^cc[.:]\s',l['text'],re.I)]
        if len(closing)!=1 or len(names)!=1 or len(notes)!=1:
            return None
        closing_line,word=closing[0];name=names[0]
        if not closing_line['y']<name['y']<notes[0]['y']:
            return None
        gap=[l for l in local if closing_line['y']<l['y']<name['y']]
        if any(sum(w.get('conf',0)>=70 and len(w['text'])>=3 and not w['text'].isupper() for w in l['words'])>=2 for l in gap):
            return None  # No retirar anotaciones legibles entre cierre y nombre.
        local=[dict(l,text=word['text']) if l is closing_line else l for l in local if l not in gap]
    text=reflow_paragraphs(render_lines(local),body_only=closing_mode)
    suffix=render_lines([l for l in lines if l['y']>=bottom]).strip()
    return text.rstrip()+('\n\n'+suffix if suffix else '')+'\n'
