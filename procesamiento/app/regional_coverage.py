"""Relecturas locales de zonas omitidas, conservando las palabras ya reconocidas."""
import re
from pathlib import Path
from statistics import median

from .coverage import coverage, illumination_copy, text_components
from .formal_regions import DATE, confidence
from .layout import tsv_lines
from .signatures import NAME, ROLE
from .formal_text import email_from_ocr

IDENTIFIER = re.compile(r'\b(?:OFICIO|CIRCULAR|MEMORANDO|DELEGACI[ÓO]N)\b.*\d', re.I)
CLOSING = re.compile(r'^Atentamente\s*[,.:;]?$', re.I)
CONTACT = re.compile(r'@|^\s*(?:C[. ]?I[.: ]|Cel\s*:)', re.I)
PROTECTED = re.compile(r'^(?:Oficio|Circular|Memorando|Resoluci[óo]n|Convenio|Informe|Asunto|Estimad[oa]|Señor|Presente|Atentamente)\b', re.I)


def _project(lines, box):
    return [dict(line, x=line['x']+box[0], y=line['y']+box[1],
                 words=[dict(w, x=w['x']+box[0], y=w['y']+box[1]) for w in line['words']],
                 group=('recuperacion-local', box[1])) for line in lines]


def _merge(previous, candidates):
    """Añadir evidencia nueva sin sustituir ni duplicar palabras existentes."""
    result=list(previous)
    for line in candidates:
        missing=[]
        for word in line['words']:
            if word.get('conf',0)<65:
                continue
            def overlaps(other):
                dx=max(0,min(word['x']+word['w'],other['x']+other['w'])-max(word['x'],other['x']))
                dy=max(0,min(word['y']+word['h'],other['y']+other['h'])-max(word['y'],other['y']))
                return dx*dy>=.4*min(word['w']*word['h'],other['w']*other['h'])
            if not any(overlaps(w) for old in result for w in old['words']):
                missing.append(word)
        text=' '.join(w['text'] for w in missing)
        anchor=DATE.search(text) or CLOSING.match(text) or NAME.match(text) or CONTACT.search(text)
        if not missing or (len(missing)<3 and not anchor):
            continue
        x,y=min(w['x'] for w in missing),min(w['y'] for w in missing)
        result.append(dict(line,text=text,words=missing,x=x,y=y,
                           w=max(w['x']+w['w'] for w in missing)-x,
                           h=max(w['y']+w['h'] for w in missing)-y))
    return sorted(result,key=lambda line:(line['y'],line['x']))


def recover_missing_regions(image, lines, folder, settings, engine):
    if not lines:
        return lines,[],[]
    width,height=image.size
    words=[w for line in lines for w in line['words'] if len(w['text'])>=3 and w.get('conf',0)>=65]
    if not words:
        return lines,[],[]
    typical=median(w['h'] for w in words)
    precise=settings
    if settings.refinement_tessdata_dir and (Path(settings.refinement_tessdata_dir)/'spa.traineddata').is_file():
        precise=settings.model_copy(update={'tessdata_dir':settings.refinement_tessdata_dir})
    result=list(lines);operations=[];notes=[]

    def read(box, label):
        box=tuple(map(round,(max(0,box[0]),max(0,box[1]),min(width,box[2]),min(height,box[3]))))
        if box[2]<=box[0] or box[3]<=box[1]:
            return []
        path=Path(folder)/f'recuperacion-{label}.png'
        illumination_copy(image.crop(box)).save(path)
        return _project(tsv_lines(engine(path,precise,tsv=True,psm=6)),box)

    identifiers=[line for line in lines if line['y']<height*.35 and IDENTIFIER.search(line['text'])]
    if len(identifiers)==1 and not any(DATE.search(line['text']) for line in lines if line['y']<height*.35):
        code=identifiers[0]
        local=read((code['x']-typical*4,code['y']-typical,code['x']+code['w']+typical*3,code['y']+typical*6),'fecha')
        dates=[line for line in local if DATE.search(line['text']) and confidence(line)>=65]
        if dates:
            result=_merge(result,dates)
            operations.append('relectura óptica de fecha omitida junto al identificador')

    # Un oficio sin número también puede tener fecha; no depender del identificador.
    if not any(DATE.search(line['text']) for line in result if line['y']<height*.35):
        salutations=[line for line in lines if line['y']<height*.5 and re.match(r'^(?:Presente|De\s+(?:mis?|nuestras?)\s+consideraci)',line['text'],re.I)]
        if salutations:
            top_end=min(height*.4,min(line['y'] for line in salutations))
            local=read((width*.04,height*.04,width*.96,top_end),'cabecera-sin-fecha')
            dates=[line for line in local if DATE.search(line['text']) and confidence(line)>=65]
            if len(dates)==1:
                result=_merge(result,dates)
                operations.append('recuperación óptica de fecha en cabecera sin número de oficio')
            else:
                notes.append('No se pudo confirmar ópticamente la fecha del documento; consulta el original.')

    roles=[line for line in lines if re.match(r'^(?:PRESIDENT[EA]|VICEPRESIDENT[EA]|SECRETARI[OA]|DIRECTOR[AE]?|COORDINADOR[AE]?|VOCAL)\b',line['text'],re.I) and line['y']>height*.3]
    prose=[line for line in lines if len(line['text'].split())>=6 and confidence(line)>=65 and line['y']<height*.85]
    if roles and prose and not any(CLOSING.match(line['text']) for line in lines):
        role=min(roles,key=lambda line:line['y'])
        previous=[line for line in prose if line['y']+line['h']<role['y']]
        if previous:
            top=max(max(line['y']+line['h'] for line in previous),role['y']-typical*13)
            left=min(line['x'] for line in prose)-typical
            right=max(line['x']+line['w'] for line in prose)+typical
            local=read((left,top,right,role['y']+role['h']+typical*9),'cierre')
            selected=[]
            for line in local:
                closing=[w for w in line['words'] if CLOSING.match(w['text'])]
                if closing:
                    w=closing[0]
                    selected.append(dict(line,text=w['text'],words=[w],x=w['x'],y=w['y'],w=w['w'],h=w['h']))
                elif NAME.match(line['text']) or ROLE.match(line['text']) or CONTACT.search(line['text']):
                    selected.append(line)
                # Una marca de la firma puede preceder al tratamiento impreso.
                titles=[i for i,w in enumerate(line['words']) if re.fullmatch(r'(?:Ing|Lic|Dr|Dra|Econ|Abg)\.',w['text'],re.I)]
                if len(titles)==1 and len(line['words'][titles[0]:])>=3:
                    title=line['words'][titles[0]]
                    for index,old in enumerate(result):
                        if not old['words'] or not re.fullmatch(r'(?:g|ng|ic)\.',old['words'][0]['text'],re.I):
                            continue
                        if abs(old['words'][0]['y']-title['y'])>typical:
                            continue
                        box=(max(0,title['x']-8),max(0,line['y']-6),min(width,line['x']+line['w']+8),min(height,line['y']+line['h']+6))
                        path=Path(folder)/'tratamiento-impreso.png';illumination_copy(image.crop(box)).save(path)
                        readings=[engine(path,settings,psm=7).strip(),engine(path,precise,psm=7 if precise.tessdata_dir!=settings.tessdata_dir else 13).strip()]
                        treatments=[re.match(r'^[^\w]*(Ing|Lic|Dr|Dra|Econ|Abg)\.',value,re.I) for value in readings]
                        if all(treatments) and len({m.group(1).casefold() for m in treatments})==1:
                            first=old['words'][0]['text']
                            result[index]=dict(old,text=old['text'].replace(first,title['text'],1),words=[dict(old['words'][0],text=title['text'])]+old['words'][1:])
                            operations.append('confirmación óptica del tratamiento impreso con dos lecturas locales')
            merged=_merge(result,selected)
            if len(merged)>len(result):
                result=merged
                operations.append('relectura óptica del cierre y datos impresos omitidos')
            for index,line in enumerate(result):
                if line['y']<=role['y'] or line['y']>role['y']+height*.2 or not re.search(r'\.(?:com|ec|org|net)\b',line['text'],re.I):
                    continue
                if email_from_ocr(line['text']):
                    continue
                box=(max(0,line['x']-8),max(0,line['y']-8),min(width,line['x']+line['w']+8),min(height,line['y']+line['h']+8))
                path=Path(folder)/'correo-impreso.png';illumination_copy(image.crop(box)).save(path)
                emails=[email_from_ocr(engine(path,settings,psm=7).strip()),email_from_ocr(engine(path,precise,psm=7 if precise.tessdata_dir!=settings.tessdata_dir else 13).strip())]
                if emails[0] and emails[0]==emails[1]:
                    result[index]=dict(line,text=emails[0],words=[dict(line['words'][0],text=emails[0],x=line['x'],y=line['y'],w=line['w'],h=line['h'])])
                    operations.append('confirmación óptica del correo impreso con dos lecturas locales')
                else:
                    notes.append('No se pudo confirmar ópticamente un correo del bloque de firma; consulta el original.')

    # Comprobar bandas estrechas: una sola línea omitida no debe diluirse en la cobertura global.
    if len(prose)>=4:
        left=max(0,min(line['x'] for line in prose)-typical)
        right=min(width,max(line['x']+line['w'] for line in prose)+typical)
        top=min(line['y'] for line in prose);bottom=max(line['y']+line['h'] for line in prose)
        components=text_components(image)
        points=components[(components[:,0]>=left/width)&(components[:,0]<=right/width)&
                          (components[:,1]>=top/height)&(components[:,1]<=bottom/height)]
        bands=[]
        for point in sorted(points,key=lambda p:p[1]):
            if not bands or (point[1]-bands[-1][-1][1])*height>max(4,typical*.45):
                bands.append([])
            bands[-1].append(point)
        import numpy as np
        gaps=[np.asarray(band) for band in bands if len(band)>=12 and max(p[0] for p in band)-min(p[0] for p in band)>.2]
        gaps=[band for band in gaps if coverage(result,image.size,band)<.5]
        for index,band in enumerate(gaps[:3]):
            local=read((left,min(band[:,1])*height-typical*.7,right,max(band[:,1])*height+typical*.7),f'linea-{index}')
            result=_merge(result,[line for line in local if confidence(line)>=65])
        if gaps:
            operations.append('relectura óptica de líneas con cobertura insuficiente')
        if any(coverage(result,image.size,band)<.5 for band in gaps):
            notes.append('Persisten zonas de texto sin una lectura fiable; consulta el original.')
    return result,operations,notes


def exclude_graphic_letterhead(text, lines, size):
    """Excluir solo el bloque gráfico inicial, nunca menciones institucionales del cuerpo."""
    width,height=size
    if not any(IDENTIFIER.search(line['text']) or ROLE.match(line['text']) for line in lines):
        return text
    prose=[line for line in lines if len(line['text'].split())>=5 and confidence(line)>=65]
    if len(prose)<3:
        return text
    typical=median(w['h'] for line in prose for w in line['words'] if w.get('conf',0)>=65)
    cutoff=min(height*.25,min(line['y'] for line in prose))
    identifiers=[line['y'] for line in lines if IDENTIFIER.search(line['text'])]
    if identifiers:
        cutoff=min(cutoff,min(identifiers))
    prefix=[line for line in lines if line['y']+line['h']<cutoff and line['x']+line['w']<width*.65
            and not PROTECTED.match(line['text']) and not DATE.search(line['text'])]
    seeds=[line for line in prefix if any(w['h']>typical*1.4 and len(w['text'])>=4 for w in line['words'])]
    if not seeds:
        return text
    last=max(line['y']+line['h'] for line in seeds)+typical*2
    removed={' '.join(line['text'].split()) for line in prefix if line['y']<=last}
    rows=text.splitlines(keepends=True);result=[];initial=True
    for row in rows:
        value=' '.join(row.split())
        if initial and value in removed:
            continue
        if value and (PROTECTED.match(value) or DATE.search(value) or len(value.split())>=5):
            initial=False
        result.append(row)
    return ''.join(result).lstrip('\r\n')


def exclude_graphic_footer(text, lines, size):
    width,height=size
    prose=[w for line in lines if .15*height<line['y']<.85*height and len(line['words'])>=5
           for w in line['words'] if w.get('conf',0)>=65]
    if not prose:
        return text
    typical=median(w['h'] for w in prose)
    footer=set()
    tail=sorted([line for line in lines if line['y']>height*.87],key=lambda line:line['y'])
    for line in tail:
        earlier=[other['y']+other['h'] for other in lines if other['y']+other['h']<line['y']]
        block=[other for other in tail if other['y']>=line['y']]
        marker=any(re.search(r'www[.\s]|https?://|@|20\d{2}\s*[-–]\s*20\d{2}',other['text'],re.I) for other in block)
        seed=bool(re.search(r'www[.\s]|https?://|@|20\d{2}\s*[-–]\s*20\d{2}',line['text'],re.I)) or (len(line['text'].split())<=8 and not re.search(r'[.!?]\s*$',line['text']))
        protected=any(re.match(r'^(?:Anexos?|Nota|Atentamente|Ing\.|Lic\.|PRESIDENT[EA])\b',other['text'],re.I) for other in block)
        if earlier and line['y']-max(earlier)>typical*3 and marker and seed and not protected:
            footer.update(' '.join(other['text'].split()) for other in block)
            break
    for line in lines:
        if line['y']<height*.9 or not line['words']:
            continue
        size_small=median(w['h'] for w in line['words'])<typical*.85
        has_site=bool(re.search(r'www[.\s]|https?://',line['text'],re.I))
        has_contact=bool(re.search(r'@|yahoo|gmail|\b\d{3,}[ -]+\d{3,}',line['text'],re.I))
        earlier=[other['y']+other['h'] for other in lines if other['y']+other['h']<line['y']]
        separated=bool(earlier) and line['y']-max(earlier)>typical*3 and line['y']>height*.94
        if (size_small or separated) and has_site and has_contact:
            footer.add(' '.join(line['text'].split()))
        # En un pie deteriorado también desaparecen @, www y los años.
        # Combinar posición, separación, letra pequeña y varias cifras; nunca
        # retirar por este criterio un párrafo, una firma o un contacto aislado.
        numeric_groups=re.findall(r'\d{2,}',line['text'])
        body_before=[other['y']+other['h'] for other in lines if other['y']+other['h']<line['y']
                     and not (other['y']>height*.87 and len(other['words'])<=3 and confidence(other)<65)]
        isolated=bool(body_before) and line['y']-max(body_before)>typical*3
        protected=bool(re.match(r'^(?:Anexos?|Nota|Atentamente|Ing\.|Lic\.|PRESIDENT[EA]|C[. ]?I[.: ]|Cel\s*:)',line['text'],re.I))
        banner_style=size_small or (line['y']>height*.92 and line['w']>width*.25 and confidence(line)<40
                                    and median(w['h'] for w in line['words'])<typical*2.5)
        damaged_banner=banner_style and isolated and len(line['words'])>=8 and len(numeric_groups)>=3 and confidence(line)<65
        if damaged_banner and not protected and not re.search(r'[.!?]\s*$',line['text']):
            footer.add(' '.join(line['text'].split()))
            for previous in tail:
                if 0 < line['y']-(previous['y']+previous['h']) < typical*3 and len(previous['words'])<=3 and confidence(previous)<65:
                    if not re.match(r'^(?:Anexos?|Nota|Atentamente|Ing\.|Lic\.|PRESIDENT[EA]|C[. ]?I[.: ]|Cel\s*:)',previous['text'],re.I):
                        footer.add(' '.join(previous['text'].split()))
    return ''.join(row for row in text.splitlines(keepends=True) if ' '.join(row.split()) not in footer)
