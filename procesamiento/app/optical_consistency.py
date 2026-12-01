"""Contrastar variantes OCR con los píxeles, sin referencias de documentos."""
import re
from difflib import SequenceMatcher
from functools import lru_cache
from pathlib import Path

from rapidfuzz.distance import Levenshtein
from spylls.hunspell import Dictionary

from .coverage import illumination_copy
from .signatures import NAME, ROLE

MONTH = re.compile(r'\b(?:enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|octubre|noviembre|diciembre)\b',re.I)
DATE = re.compile(r'\b([0-9]{1,2})\s+de\s+('+MONTH.pattern[2:-2]+r')\s+de[l]?\s+([0-9]{4})\b',re.I)
LABEL = re.compile(r'^(?:OFICIO|CIRCULAR|DELEGACI[ÓO]N|MEMORANDO|RESOLUCI[ÓO]N)\b',re.I)
CODE = re.compile(r'(?<!\w)[A-ZÇ0-9]+(?:-[A-ZÇ0-9]+){2,}(?!\w)')
TOKEN = re.compile(r'\w+(?:-\w+)*',re.UNICODE)
PLACE = re.compile(r'[A-ZÁÉÍÓÚÑ][a-záéíóúñ]+(?:[ -][A-ZÁÉÍÓÚÑ]?[a-záéíóúñ]+){0,4}(?:,\s*(?:[A-Z]\.\s*){1,3})?,?')


def recover_incomplete_subject(text, image, lines, folder, settings, engine):
    """Recuperar un final omitido solo si dos lecturas ópticas coinciden."""
    subject = re.search(r'(?ims)^\s*ASUNTO\s*[:.–-]\s*(.+?)(?=^\s*De\s+mi[s]?\s+consideraci[oó]n|\Z)', text)
    if not subject or not re.search(r'\b(?:del|de|para|con|por|las|los|el|la|y)\s*$', subject[1], re.I):
        return text
    starts = [line for line in lines if re.match(r'^\s*ASUNTO\b', line['text'], re.I)]
    if len(starts) != 1:
        return text
    start = starts[0]
    ends = [line for line in lines if line['y'] > start['y'] and re.match(r'^\s*De\s+mi[s]?\s+consideraci', line['text'], re.I)]
    if not ends:
        return text
    bottom = min(line['y'] for line in ends)
    if bottom - start['y'] > image.height * .25:
        return text
    box = (max(0, start['x']-20), max(0, start['y']-8), image.width, bottom-3)
    crop = image.crop(box).convert('RGB')
    path = Path(folder)/'asunto-incompleto.png'
    crop.save(path)
    first = ' '.join(engine(path, settings, psm=6).split())
    illumination_copy(crop).resize((crop.width*2, crop.height*2)).save(path)
    second = ' '.join(engine(path, settings, psm=6).split())
    if first != second:
        return text
    candidate = re.sub(r'^\s*ASUNTO\s*[:.–-]\s*', '', first, flags=re.I)
    previous = TOKEN.findall(subject[1].casefold())
    current = TOKEN.findall(candidate.casefold())
    if not previous or current[:len(previous)] != previous or not 1 <= len(current)-len(previous) <= 20:
        return text
    return text[:subject.start(1)] + candidate + '\n\n' + text[subject.end(1):]


@lru_cache(maxsize=1)
def lexicon():
    path=Path(__file__).resolve().parents[2]/'laravel/resources/lexico/es'
    dictionary = Dictionary.from_files(str(path))
    regional={line.strip().casefold() for line in path.with_name('terminos-institucionales.txt').read_text(encoding='utf-8').splitlines() if line.strip() and not line.startswith('#')}
    return lru_cache(maxsize=20000)(lambda word:word in regional or dictionary.lookup(word))


def _valid_date(value):
    found=DATE.search(value)
    return bool(found and 1<=int(found[1])<=31 and 1900<=int(found[3])<=2100)


def recover_missing_identifier(text, image, lines, folder, settings, engine):
    """Buscar encima de la fecha un oficio omitido; nunca inferir su número."""
    if any(LABEL.match(row.strip()) for row in text.splitlines()[:16]):
        return text, []
    dates = [line for line in lines if line['y'] < image.height * .35 and _valid_date(line['text'])]
    if len(dates) != 1:
        return text, []
    date = dates[0]
    box = tuple(map(round, (max(0, date['x'] - image.width * .12),
                           max(0, date['y'] - date['h'] * 4),
                           min(image.width, date['x'] + date['w'] + image.width * .08),
                           date['y'])))
    crop = image.crop(box).convert('RGB')
    path = Path(folder) / 'identificador-omitido.png'
    candidates = []
    for variant in (crop, crop.resize((crop.width * 2, crop.height * 2)), illumination_copy(crop)):
        variant.save(path)
        found = [row.strip() for row in engine(path, settings, psm=6).splitlines()
                 if LABEL.match(row.strip()) and len(CODE.findall(row)) == 1]
        candidates.append(found[0] if len(found) == 1 else None)
    if not any(candidates):
        return text, []  # Una carta puede carecer legítimamente de número.
    if not all(candidates):
        return text, ['No se pudo confirmar ópticamente el identificador del documento; consulta el original.']
    if len(set(candidates)) != 1:
        return text, ['Hay discrepancias ópticas en el identificador del documento; requiere contraste visual.']
    rows = text.splitlines(keepends=True)
    matches = [i for i, row in enumerate(rows[:16]) if _valid_date(row)]
    if len(matches) == 1:
        rows.insert(matches[0], candidates[0] + '\n')
    return ''.join(rows), []


def merge_recovered_header(text, identifier, date):
    """Sustituir solo fragmentos redundantes que coinciden con la cabecera confirmada."""
    identifier = re.sub(r'\bN\s*[*º°]\s*(?=[A-ZÇ0-9])', 'N° ', identifier)
    code = CODE.search(identifier).group(0).split('-')
    rows = text.splitlines()
    kept = []
    in_heading = True
    for index, row in enumerate(rows):
        value = row.strip()
        if index >= 6 or re.match(r'^(?:ASUNTO|Estimad[oa]|Señor[ae]?|Presente|De\s+(?:mis?|nuestras?)\s+consideraci)\b', value, re.I):
            in_heading = False
        fragment = re.fullmatch(r'([A-Z]{3,8})\s+(\d{1,2})', value)
        redundant_code = fragment and code[0].startswith(fragment[1]) and any(fragment[2] in part for part in code[1:-1])
        redundant_date = re.fullmatch(r'de\s+\w+\s+del?', value, re.I) and value.casefold() in date.casefold()
        if in_heading and (redundant_code or redundant_date):
            continue
        kept.append(row)
    return identifier + '\n' + date + '\n\n' + '\n'.join(kept).lstrip()


def recover_missing_header(text, image, lines, folder, settings, engine):
    """Recuperar oficio y fecha perdidos juntos, sin usar ninguno como ancla."""
    rows = text.splitlines()
    if any(_valid_date(row) for row in rows[:16]) or any(LABEL.match(row.strip()) and CODE.search(row) for row in rows[:16]):
        return text, []
    body = [line for line in lines if re.match(r'^(?:ASUNTO\b|Estimad[oa]\b|Señor[ae]?\b|Presente\b|De\s+(?:mis?|nuestras?)\s+consideraci)', line['text'], re.I)]
    if not body:
        return text, []
    bottom = min(image.height * .34, min(line['y'] for line in body) - 5)
    if bottom < image.height * .07:
        return text, []
    evidence = any(MONTH.search(row) or LABEL.match(row.strip()) for row in rows[:6] if not re.match(r'^ASUNTO\b', row, re.I))
    for label, left in [('derecha', .42), ('completa', .03)]:
        crop = image.crop(tuple(map(round, (image.width * left, image.height * .025, image.width * .97, bottom)))).convert('RGB')
        path = Path(folder) / f'cabecera-omitida-{label}.png'
        candidates = []
        for variant in (crop, crop.resize((crop.width * 2, crop.height * 2)), illumination_copy(crop)):
            variant.save(path)
            read = [row.strip() for row in engine(path, settings, psm=6).splitlines() if row.strip()]
            identifiers = [row for row in read if LABEL.match(row) and len(CODE.findall(row)) == 1]
            dates = [row for row in read if _valid_date(row) and DATE.search(row).end() == len(row)]
            evidence = evidence or bool(identifiers or dates)
            if len(identifiers) != 1 or len(dates) != 1:
                candidates.append(None)
            else:
                candidates.append((identifiers[0], dates[0]))
        if all(candidates) and len(set(candidates)) == 1:
            identifier, date = candidates[0]
            return merge_recovered_header(text, identifier, date), []
    return text, ['No se pudo confirmar ópticamente la fecha y el identificador de la cabecera; consulta el original.'] if evidence else []


def refine_anchors(text,image,lines,folder,settings,engine):
    operations=[];notes=[];height=image.height
    def reads(box,label,psm=7):
        box=tuple(map(round,(max(0,box[0]),max(0,box[1]),min(image.width,box[2]),min(height,box[3]))))
        crop=image.crop(box).convert('RGB');path=Path(folder)/f'consistencia-{label}.png'
        crop.save(path);first=' '.join(engine(path,settings,psm=psm).split())
        crop.resize((crop.width*2,crop.height*2)).save(path)
        second=' '.join(engine(path,settings,psm=psm).split())
        return first,second
    date_lines=[l for l in lines if l['y']<height*.35 and MONTH.search(l['text'])]
    if len(date_lines)==1:
        line=date_lines[0];words=line['words'];month=next((i for i,w in enumerate(words) if MONTH.search(w['text'])),None)
        if month is not None and month>=2:
            # El membrete puede compartir fila TSV: empezar en la ciudad, no en el logotipo.
            selected=words[max(0,month-3):]
            observed_date = DATE.search(line['text'])
            prefix = line['text'][:observed_date.start()].strip() if observed_date else ''
            complete_place = bool(PLACE.fullmatch(prefix))
            # Una localidad de varias palabras o con «D.M.» ocupa más de tres
            # tokens anteriores al mes. Conservar toda la fila si es una localidad.
            if complete_place:
                selected=words
            x=min(w['x'] for w in selected);y=min(w['y'] for w in selected)
            right=max(w['x']+w['w'] for w in selected);bottom=max(w['y']+w['h'] for w in selected)
            # Una fecha reconocida no garantiza que se haya leído la localidad.
            # Si falta el prefijo, incluir el margen izquierdo de la misma fila.
            missing_place = bool(observed_date and (not prefix.strip(' ,.-') or re.fullmatch(r'[,\s.-]*(?:[A-Z]\.\s*){1,3},?',prefix)))
            if missing_place:
                x = max(image.width * .02, x - image.width * .18)
            a,b=reads((x-15,y-9,right+15,bottom+7),'fecha')
            if (missing_place or complete_place) and a == b and _valid_date(a):
                recovered = DATE.search(a)
                prefix = a[:recovered.start()].strip()
                if (prefix and not PLACE.fullmatch(prefix)) or (complete_place and not prefix):
                    a = ''
            if a==b and _valid_date(a):
                rows=text.splitlines(keepends=True)
                matches=[i for i,r in enumerate(rows[:16]) if MONTH.search(r)]
                if len(matches)==1 and rows[matches[0]].strip()!=a:
                    rows[matches[0]]=a+'\n';text=''.join(rows)
                    operations.append('confirmación óptica de fecha con dos escalas del recorte original')
            elif re.search(r'\d{1,3}\s+de\s+\w+\s+de[l]?\s+\d{4,5}',line['text'],re.I):
                notes.append('No se pudo confirmar ópticamente la fecha del documento; consulta el original.')
    identifiers=[l for l in lines if l['y']<height*.35 and LABEL.match(l['text'])]
    if len(identifiers)==1:
        line=identifiers[0]
        a,b=reads((line['x']-12,line['y']-10,line['x']+line['w']+max(15,image.width*.06),line['y']+line['h']+10),'identificador')
        ca,cb=CODE.findall(a),CODE.findall(b)
        confirmed=len(ca)==len(cb)==1 and ca[0]==cb[0]
        if len(ca)==len(cb)==1 and ca!=cb:
            notes.append('Hay discrepancias ópticas en el identificador del documento; requiere contraste visual.')
        if confirmed:
            box=(max(0,line['x']-12),max(0,line['y']-10),min(image.width,line['x']+line['w']+max(15,image.width*.06)),min(height,line['y']+line['h']+10))
            crop=illumination_copy(image.crop(tuple(map(round,box))))
            path=Path(folder)/'consistencia-identificador-luz.png'
            crop.resize((crop.width*2,crop.height*2)).save(path)
            independent=CODE.findall(engine(path,settings,psm=7))
            confirmed=independent==ca
            if independent and not confirmed:
                notes.append('Hay discrepancias ópticas en el identificador del documento; requiere contraste visual.')
        if confirmed:
            rows=text.splitlines(keepends=True)
            for i,row in enumerate(rows[:16]):
                if LABEL.match(row) and len(CODE.findall(row))==1:
                    candidate=CODE.sub(lambda _:ca[0],row,count=1)
                    if candidate!=row:
                        rows[i]=candidate;operations.append('confirmación óptica del identificador en dos escalas y con iluminación corregida sin inferir caracteres')
                    break
            text=''.join(rows)
        if not confirmed or any(w.get('conf',100)<75 for w in line['words'] if CODE.search(w['text'])):
            notes.append('No se pudo confirmar ópticamente el identificador del documento; consulta el original.')
    # En asuntos, las columnas y las mayúsculas requieren segmentación de bloque.
    starts=[i for i,l in enumerate(lines) if re.match(r'^ASUNTO\s*[.:]',l['text'],re.I)]
    if len(starts)==1:
        selected=[lines[starts[0]]]
        for line in lines[starts[0]+1:]:
            if line['y']-selected[-1]['y']-selected[-1]['h']>selected[-1]['h']*1.6 or not line['text'].isupper():break
            selected.append(line)
        crop=image.crop((max(0,min(l['x'] for l in selected)-10),max(0,min(l['y'] for l in selected)-10),
            min(image.width,max(l['x']+l['w'] for l in selected)+10),min(height,max(l['y']+l['h'] for l in selected)+10)))
        path=Path(folder)/'consistencia-asunto.png';crop.save(path)
        a=' '.join(engine(path,settings,psm=6).split());illumination_copy(crop).save(path)
        b=' '.join(engine(path,settings,psm=6).split())
        if a==b and re.match(r'^ASUNTO\s*[.:]',a,re.I):
            match=re.search(r'(?ms)^ASUNTO\s*[.:].*?(?=\n\s*De\s+(?:mis?|nuestras?)\s+consideraci)',text,re.I)
            if match and Levenshtein.normalized_distance(' '.join(match[0].split()),a)<.12:
                text=text[:match.start()]+a+'\n\n'+text[match.end():]
                operations.append('confirmación óptica del asunto mediante dos copias del bloque impreso')
    return text,operations,notes


def retain_reliable_words(text,image,lines,folder,settings,engine,known=None):
    """No sustituir una palabra válida por otra deformada al recuperar omisiones."""
    if known is None:
        try:known=lexicon()
        except OSError:return text,0
    originals=[(m.group(),w) for l in lines for w in l['words'] for m in TOKEN.finditer(w['text'])]
    matches=list(TOKEN.finditer(text));current=[m.group() for m in matches]
    alignment=SequenceMatcher(None,[t.casefold() for t,_ in originals],[t.casefold() for t in current],autojunk=False)
    patches=[];numeric_reads=0;lexical_reads=0
    for tag,i,j,k,l in alignment.get_opcodes():
        if tag!='replace' or j-i!=l-k or j-i>3:continue
        for offset in range(j-i):
            old,word=originals[i+offset];new=current[k+offset]
            if word.get('conf',0)<30 or old==new or Levenshtein.distance(old.casefold(),new.casefold())>2:continue
            accept=False
            if len(old)>=4 and old.isalpha() and new.isalpha() and known(old.casefold()) and not known(new.casefold()):
                # Se conserva una palabra realmente observada, nunca una sugerida por el diccionario.
                accept=word.get('conf',0)>=75
                if not accept and lexical_reads<3:
                    lexical_reads+=1;pad=max(5,word['h']*.3)
                    crop=image.crop((max(0,round(word['x']-pad)),max(0,round(word['y']-pad)),min(image.width,round(word['x']+word['w']+pad)),min(image.height,round(word['y']+word['h']+pad))))
                    path=Path(folder)/'consistencia-palabra.png';crop.save(path)
                    a=engine(path,settings,psm=7).strip(' \n\r.,:;');illumination_copy(crop).save(path)
                    b=engine(path,settings,psm=7).strip(' \n\r.,:;')
                    accept=a.casefold()==b.casefold()==old.casefold()
            elif old.isdigit() and new.isdigit() and len(old)>=3 and numeric_reads<3 and word.get('conf',0)>=88:
                numeric_reads+=1;pad=max(4,word['h']*.25)
                crop=image.crop((max(0,round(word['x']-pad)),max(0,round(word['y']-pad)),min(image.width,round(word['x']+word['w']+pad)),min(image.height,round(word['y']+word['h']+pad))))
                path=Path(folder)/'consistencia-cifra.png';crop.save(path)
                a=engine(path,settings,psm=7).strip(' \n\r.,:;');crop.resize((crop.width*2,crop.height*2)).save(path);b=engine(path,settings,psm=7).strip(' \n\r.,:;')
                accept=a==b==old
            if accept:patches.append((matches[k+offset].start(),matches[k+offset].end(),old))
    for start,end,value in reversed(patches):text=text[:start]+value+text[end:]
    return text,len(patches)


def check_signature(text,image,lines,folder,settings,engine):
    """No confundir un nombre degradado bajo una rúbrica con una firma verificada."""
    roles=[line for line in lines if line['y']>image.height*.5 and ROLE.match(line['text'])]
    if not roles or not re.search(r'Atentamente',text,re.I):return text,[]
    role=min(roles,key=lambda line:line['y'])
    candidates=[line for line in lines if role['y']-role['h']*2.5<line['y']<role['y']
        and 2<=len(line['text'].split())<=5 and len(line['text'])>=8
        and not re.search(r'Atentamente|PRESIDENCIA|firmado',line['text'],re.I)]
    if len(candidates)!=1:return text,[]
    line=candidates[0]
    if NAME.match(line['text']) and all(w.get('conf',0)>=75 for w in line['words']):return text,[]
    crop=image.crop((max(0,line['x']-6),max(0,line['y']-3),min(image.width,line['x']+line['w']+6),min(image.height,line['y']+line['h']+3)))
    path=Path(folder)/'consistencia-firmante.png';crop.save(path)
    a=' '.join(engine(path,settings,psm=7).split());illumination_copy(crop).save(path)
    b=' '.join(engine(path,settings,psm=7).split())
    if a==b and NAME.match(a) and len(a.split())<=5:
        pattern=r'(?m)^'+re.escape(line['text'])+r'[ \t]*$'
        return re.sub(pattern,lambda _:a,text,count=1),[]
    return text,['No se pudo confirmar ópticamente el nombre del firmante; consulta el original.']


def exclude_decorative_prefix(text,lines,size,known=None):
    """Retirar únicamente residuos cortos anteriores al comienzo formal confirmado."""
    rows=text.splitlines(keepends=True)
    anchors=[i for i,row in enumerate(rows[:16]) if LABEL.match(row) or _valid_date(row)]
    if not anchors or not any(LABEL.match(row) for row in rows[:16]):return text
    first=min(anchors);prefix=''.join(rows[:first])
    if not prefix.strip() or len(prefix)>160:return text
    if known is None:
        try:known=lexicon()
        except OSError:return text
    words=re.findall(r'[^\W\d_]{4,}',prefix)
    if any(re.match(r'^(?:INFORME|ANEXO|RESERVADO|URGENTE|COPIA|ASUNTO|Señor|Ing\.|Lic\.)\b',row.strip(),re.I) for row in rows[:first]):return text
    if words and sum(known(word.casefold()) for word in words)/len(words)>.5:return text
    header=[line for line in lines if line['y']<size[1]*.3]
    if not header:return text
    result=rows[first:]
    # Las pasadas globales pueden ordenar un símbolo del logo entre fecha y código.
    for i,row in enumerate(result[:5]):
        value=row.strip()
        if len(value)==1 and value.isalpha() and any(line['text'].strip()==value and line['x']<size[0]*.3 for line in header):
            result[i]=''
    return ''.join(result)
