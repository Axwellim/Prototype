"""Recuperar prosa omitida antes de una planificación y un cierre impresos."""
import re
from statistics import median
import numpy as np
from .layout import tsv_lines, render_lines
from .coverage import text_components, illumination_copy
from .paragraphs import reflow_paragraphs
from .signatures import NAME, ROLE
from .formal_text import email_from_ocr
from pathlib import Path
from PIL import Image


def recover_continuation(image, lines, folder, settings, recognize):
    width,height=image.size
    closings=[line for line in lines if re.fullmatch(r'Atentamente[,.:]?',line['text'],re.I)]
    if len(closings)!=1:
        return None
    closing=closings[0]
    labels=[line for line in lines if line['y']<closing['y'] and re.match(r'^(?:Fecha|Hora|Lugar)\s*:',line['text'],re.I)]
    if len(labels)<2:
        return None
    names=[line for line in lines if line['y']>closing['y'] and NAME.match(line['text'])]
    if len(names)!=1 or not any(ROLE.match(line['text']) for line in lines if line['y']>names[0]['y']):
        return None
    body=[line for line in lines if height*.09<line['y']<closing['y'] and len(line['text'].split())>=5]
    heights=[w['h'] for line in body for w in line.get('words',[]) if w.get('conf',0)>=65]
    if not heights:
        return None
    row_h=median(heights)
    left=max(0,round(median(line['x'] for line in body)-row_h))
    right=min(width,max(line['x']+line['w'] for line in body)+round(row_h))
    components=text_components(image)
    points=components[(components[:,0]>left/width)&(components[:,0]<right/width)&
                      (components[:,1]>.09)&(components[:,1]<closing['y']/height)]
    starts=[]
    for y in np.arange(.09,closing['y']/height,row_h/height*.6):
        band=points[(points[:,1]>=y)&(points[:,1]<y+row_h/height)]
        if len(band)>=15 and np.ptp(band[:,0])>.35:
            starts.append(y*height)
    if not starts:
        return None
    top=max(0,round(min(starts)-row_h*.4))
    old=[line for line in lines if top<=line['y']<closing['y']]
    if not old or min(line['y'] for line in old)-top<row_h*1.5:
        return None
    path=folder/'continuacion-cuerpo.png'
    illumination_copy(image.crop((left,top,right,closing['y']-5))).save(path)
    local=tsv_lines(recognize(path,settings,tsv=True,psm=6))
    old_count=sum(len(line['text'].split()) for line in old)
    if sum(len(line['text'].split()) for line in local)<old_count+12:
        return None
    for line in local:
        if line['text'].count('|')==1:
            line['text']=re.sub(r'\b(al|el)\s+\|(?=\s+[A-ZÁÉÍÓÚ])',r'\1 I',line['text'])
        if 'correo' not in line['text'].lower() or email_from_ocr(line['text']):
            continue
        words=line['words']
        index=next((i+1 for i,w in enumerate(words) if re.fullmatch(r'electr[oó]nico',w['text'],re.I)),None)
        if index is None:
            continue
        tokens=[]
        for word in words[index:index+6]:
            if word['text'].strip(',').lower() in ('hasta','para','antes') or word['text']==',':
                break
            tokens.append(word)
            if word['text'].endswith(','):
                break
        if not tokens:
            continue
        contact_box=(max(0,left+tokens[0]['x']-8),max(0,top+min(w['y'] for w in tokens)-12),
                     min(width,left+max(w['x']+w['w'] for w in tokens)+8),min(height,top+max(w['y']+w['h'] for w in tokens)+12))
        patch=image.crop(contact_box)
        patch=patch.resize((patch.width*2,patch.height*2),Image.Resampling.BICUBIC)
        contact_path=folder/'continuacion-correo.png';patch.save(contact_path)
        config=settings
        if settings.refinement_tessdata_dir and (Path(settings.refinement_tessdata_dir)/'spa.traineddata').is_file():
            config=settings.model_copy(update={'tessdata_dir':settings.refinement_tessdata_dir})
        email=email_from_ocr(recognize(contact_path,config,psm=7).strip())
        if email:
            observed=' '.join(w['text'] for w in tokens)
            line['text']=line['text'].replace(observed,email+(',' if observed.endswith(',') else ''),1)
    prefix=render_lines([line for line in lines if line['y']+line['h']<top]).rstrip()
    suffix=render_lines([line for line in lines if line['y']>=closing['y']]).strip()
    return (prefix+'\n\n' if prefix else '')+reflow_paragraphs(render_lines(local),body_only=True).strip()+'\n\n'+suffix+'\n'
