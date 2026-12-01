"""Oficios con apartados y continuación: lectura impresa en una copia en color."""
import re
from statistics import median
from pathlib import Path
import cv2
import numpy as np
from PIL import Image
from .layout import tsv_lines, render_lines
from .formal_regions import DATE
from .signatures import NAME, ROLE
from .formal_text import formal_label
from .paragraphs import reflow_paragraphs
from .clause_document import auxiliary_footer
from .ocr_noise import clean_closing_zone, is_closing


def refine_repeated_glyphs(image, lines, folder, settings, recognize):
    """Confirmar m/rn solo con otra lectura fiable del mismo término y píxeles."""
    lexicon={w['text'].casefold() for line in lines for w in line['words']
             if w['text'].isalpha() and w.get('conf',0)>=95}
    attempts=0
    for line in lines:
        for word in line['words']:
            token=word['text']
            if attempts>=2 or not token.isalpha() or not token.islower() or len(token)<6 or word.get('conf',100)>=90:
                continue
            candidates={token[:i]+'rn'+token[i+1:] for i,char in enumerate(token) if char=='m'} & lexicon
            if len(candidates)!=1:
                continue
            attempts+=1
            path=folder/'palabra-consistencia.png'
            image.crop((max(0,word['x']-8),max(0,word['y']-8),min(image.width,word['x']+word['w']+8),min(image.height,word['y']+word['h']+8))).save(path)
            observed=recognize(path,settings,psm=7).strip()
            if observed.isalpha() and observed.casefold() in candidates:
                line['text']=re.sub(r'(?<!\w)'+re.escape(token)+r'(?!\w)',observed,line['text'],count=1)
    return lines


def recover_structured_letter(image, lines, folder, settings, recognize):
    width,height=image.size
    headings=[line for line in lines if re.fullmatch(r'(?:Antecedentes?|Solicitud)\s*:',line['text'],re.I)]
    if not headings:
        return None
    dates=[line for line in lines if line['y']<height*.35 and DATE.search(line['text'])]
    identifiers=[line for line in lines if line['y']<height*.35 and re.search(r'\bOFICIO\b',line['text'],re.I)]
    closings=[line for line in lines if re.fullmatch(r'Atentamente\s*[,.:;]?',line['text'],re.I)]
    has_header=len(dates)==1 and len(identifiers)==1
    names=[(line,w) for line in lines for w in line.get('words',[]) if NAME.match(w['text']+' ')
           and w['y']>height*.5]
    roles=[(line,w) for line in lines for w in line.get('words',[]) if ROLE.match(w['text']) and w['y']>height*.5]
    if not has_header and not (len(closings)==1 and len(names)==1 and len(roles)==1):
        return None
    top=min(line['y'] for line in dates+identifiers) if has_header else min(line['y'] for line in headings)
    footer=min((line['y'] for line in lines if auxiliary_footer(line,height)),default=height)
    content=[line for line in lines if top<=line['y']<footer]
    word_rows=[[w for w in line.get('words',[]) if w.get('conf',0)>=65 and len(w['text'])>=3] for line in content]
    word_rows=[words for words in word_rows if len(words)>=5]
    if not word_rows:
        return None
    typical=median(w['h'] for words in word_rows for w in words)
    left=max(0,min(w['x'] for words in word_rows for w in words)-round(typical))
    right=min(width,max(w['x']+w['w'] for words in word_rows for w in words)+round(typical))
    array=np.asarray(image.convert('RGB')).astype(np.float32)
    blue=array[:,:,2]
    flat=cv2.divide(blue,cv2.GaussianBlur(blue,(0,0),max(8,width/80)),scale=245)
    flat+=np.maximum(0,blue-array[:,:,0])*3
    box=(left,max(0,top-12),right,min(height,footer-10 if footer<height else height))
    copy=Image.fromarray(np.clip(flat,0,255).astype(np.uint8)).crop(box)
    path=folder/'oficio-apartados.png';copy.save(path)
    local=tsv_lines(recognize(path,settings,tsv=True,psm=6))
    if not local or not any(re.fullmatch(r'(?:Antecedentes?|Solicitud)\s*:',l['text'],re.I) for l in local):
        return None
    # No aceptar una mejora visual a costa de perder importes o identificadores.
    protected=r'\b[A-Z]{2,}(?:-\d+)+\b|\b\d{4,}(?:[.-]\d+)*\b|\b\d+[.,]\d{2}\b'
    old_numbers=set(re.findall(protected,render_lines(content)))
    if not old_numbers.issubset(set(re.findall(protected,render_lines(local)))):
        return None
    if sum(len(l['text'].split()) for l in local)<sum(len(l['text'].split()) for l in content)*.85:
        return None
    greeting=next((line for line in lines if re.match(r'^De\s+(?:mi|nuestra)\s+consideraci[oó]n',line['text'],re.I)),None)
    if greeting is not None:
        previous_names=[line for line in content if line['y']<greeting['y'] and NAME.match(line['text']) and
                        sum(w.get('conf',0)*len(w['text']) for w in line['words'])/max(1,sum(len(w['text']) for w in line['words']))>=85]
        for line in local:
            if line['y']+box[1]>=greeting['y'] or not NAME.match(line['text']):
                continue
            matches=[old for old in previous_names if abs(old['y']-(line['y']+box[1]))<=typical]
            if len(matches)==1:
                line['text']=matches[0]['text']
    # Relectura óptica del marcador de lista, nunca inferirlo por el siguiente.
    precise=settings
    if settings.refinement_tessdata_dir and (Path(settings.refinement_tessdata_dir)/'spa.traineddata').is_file():
        precise=settings.model_copy(update={'tessdata_dir':settings.refinement_tessdata_dir})
    local=refine_repeated_glyphs(copy,local,folder,precise,recognize)
    for line in local:
        words=line['words']
        if words and re.fullmatch(r'\d+[.)]',words[0]['text']):
            word=words[0];patch=folder/'marcador-lista.png'
            copy.crop((max(0,word['x']-8),max(0,word['y']-8),min(copy.width,word['x']+word['w']+8),min(copy.height,word['y']+word['h']+8))).save(patch)
            confirmed=recognize(patch,precise,psm=7).strip()
            if re.fullmatch(r'\d+[.)]',confirmed):
                line['text']=confirmed+line['text'][len(word['text']):]
        # Los subrayados a veces se leen como guiones bajos entre palabras.
        for word in words:
            if '_' not in word['text']:
                continue
            patch=folder/'palabra-subrayada.png'
            copy.crop((max(0,word['x']-8),max(0,word['y']-8),min(copy.width,word['x']+word['w']+8),min(copy.height,word['y']+word['h']+8))).save(patch)
            confirmed=recognize(patch,precise,psm=7).strip()
            if confirmed and '_' not in confirmed and re.sub(r'[_\s]','',word['text'])==re.sub(r'\s','',confirmed):
                line['text']=line['text'].replace(word['text'],confirmed,1)
    # Rúbricas, sellos y el pie gráfico se leen en esta copia como letras sueltas de baja
    # confianza; se apartan del cierre sin cambiar palabras leídas con claridad.
    local,_=clean_closing_zone(local,reference=lines,typical=typical)
    closing=next((l for l in local if is_closing(l['text'])),None)
    if closing is not None:
        printed=[(l,i) for l in local if l['y']>closing['y'] for i,w in enumerate(l['words']) if NAME.match(w['text']+' ')]
        if len(printed)==1:
            name,index=printed[0]
            tail=[l for l in local if l['y']>name['y']]
            accepted=[]
            for line in tail:
                words=line['words']
                start=next((i for i,w in enumerate(words) if ROLE.match(w['text']) or re.fullmatch(r'PARROQUIAL|RURAL|C[Il1][.:]|Cel:',w['text'],re.I)),None)
                if start is not None:
                    accepted.append(formal_label(' '.join(w['text'] for w in words[start:])))
                elif len(line['text'].split())>=4 and sum(w.get('conf',0)>=65 for w in words)>=4:
                    return None  # No ocultar anexos ni notas posteriores.
            if any(ROLE.match(text) for text in accepted):
                prefix=reflow_paragraphs(render_lines([l for l in local if l['y']<=closing['y']]),body_only=not has_header)
                role_text='\n'.join(accepted)
                role_text=re.sub(r'(PRESIDENT[EA][^\n]*)\n((?:PARROQUIAL|RURAL)\b)',r'\1 \2',role_text)
                return prefix.rstrip()+'\n\n'+formal_label(' '.join(w['text'] for w in name['words'][index:]))+'\n'+role_text+'\n'
    return reflow_paragraphs(render_lines(local),body_only=not has_header)
