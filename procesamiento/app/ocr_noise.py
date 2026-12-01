"""Filtrado conservador de residuos gráficos; no corrige ni inventa palabras."""
import re


PROTECTED = re.compile(r'\d|[@:/=]|^(?:Sr|Sra|Dr|Dra|Ing|Lic|Abg|Econ|CI|RUC)\.?$', re.I)
ANCHOR = re.compile(r'^(?:Ingenier[oa]|Licenciad[oa]|Doctor[a]?|Mag[ií]ster|Economista|Señor[a]?|Asunto\s*:|Oficio\b|De\s+(?:mi|mis|nuestra)\s+consideraci)', re.I)


def graphic_fragment(value):
    value=value.strip()
    if not value or PROTECTED.search(value):
        return False
    words=re.findall(r'[^\W\d_]+',value)
    if any(len(word)>4 for word in words):
        return False
    # Las siglas y numerales romanos completos se conservan.
    if words and all(word.isupper() for word in words):
        return False
    if not words:
        return not re.fullmatch(r'[•*\-–—()[\].,;]+',value)
    singles=len(words)>=3 and all(len(word)==1 for word in words)
    consonants=all(word.islower() and len(word)>=2 and not re.search(r'[aeiouáéíóúü]',word,re.I) for word in words)
    symbols=sum(not c.isalnum() and not c.isspace() for c in value)
    return singles or consonants or (symbols>=3 and sum(map(len,words))<=4)


CLOSING_WORD = 'atentamente'
SIGNER = re.compile(r'^(?:Sra?|Sr|[IÍ]ng|Lic|Dra?|Abg|Econ|Mgs?|Msc|Tlgo|Arq)\.?$', re.I)
KEEP_LINE = re.compile(r'^(?:C[Il1][.:]|Cel\s*:|Tel[eé]?f?|Email|Correo|PRESID|VICEPRESID|SECRETAR|TESOR|DIRECTOR|COORDINADOR|VOCAL|PARROQUIAL|RURAL)', re.I)


def is_closing(text):
    """Despedida «Atentamente» aunque el OCR cambie hasta dos letras («Atentamento;»)."""
    from rapidfuzz.distance import Levenshtein
    value = text.strip()
    if len(value.split()) != 1:
        return False
    letters = re.sub(r'[^A-Za-zÁÉÍÓÚáéíóúñÑ]', '', value).casefold()
    return 9 <= len(letters) <= 13 and Levenshtein.distance(letters, CLOSING_WORD) <= 2


def _trace_word(word):
    """Trazo de firma o sello leído como letras: confianza baja y forma de residuo."""
    text = word['text']
    conf = word.get('conf', 100)
    letters = [c for c in text if c.isalpha()]
    if not any(c.isalnum() for c in text):
        return conf < 60
    if conf >= 50:
        return False
    short = len(letters) <= 3 and not SIGNER.match(text)
    no_vowels = len(letters) >= 2 and not re.search(r'[aeiouáéíóúAEIOUÁÉÍÓÚ]', text)
    return conf < 20 or short or no_vowels


def _confidence(line):
    words = line.get('words', [])
    return sum(w.get('conf', 0) * len(w['text']) for w in words) / max(1, sum(len(w['text']) for w in words))


def clean_closing_zone(lines, reference=(), typical=None):
    """Limpiar la zona posterior a la despedida en una lectura con palabras TSV.

    - Retira líneas formadas solo por trazos de rúbrica o sello (confianza baja y
      fragmentos cortos o sin vocales).
    - Retira trazos de baja confianza pegados al inicio de un nombre, cargo o contacto
      cuando el resto de la línea se leyó con claridad.
    - Retira la franja gráfica del pie (iconos, redes, teléfonos) separada del cierre
      por un gran vacío y leída con baja confianza.
    - Si un firmante quedó con el tratamiento deformado, toma la línea de la lectura de
      referencia solo cuando el resto de sus palabras coincide exactamente.
    Nunca corrige palabras por diccionario: solo quita residuos o reutiliza otra lectura
    óptica del mismo documento.
    """
    closing = next((i for i, line in enumerate(lines) if is_closing(line['text'])), None)
    if closing is None:
        return lines, []
    heights = [w['h'] for line in lines[:closing] for w in line.get('words', []) if w.get('conf', 0) >= 65 and len(w['text']) >= 3]
    typical = typical or (sorted(heights)[len(heights) // 2] if heights else 20)
    head, tail = list(lines[:closing + 1]), lines[closing + 1:]
    operations = []
    kept = []
    previous_bottom = lines[closing]['y'] + lines[closing]['h']
    for index, line in enumerate(tail):
        words = list(line.get('words', []))
        if not words:
            continue
        gap = line['y'] - previous_bottom
        low = _confidence(line) < 60
        clear_words = sum(w.get('conf', 0) >= 80 and sum(c.isalpha() for c in w['text']) >= 3 for w in words)
        if kept and gap > typical * 6 and low and clear_words < 3 and not KEEP_LINE.match(line['text']):
            # Pie gráfico separado del cierre: se descarta esta franja y lo que sigue
            # si también es de baja confianza.
            rest = tail[index:]
            if all(_confidence(other) < 60 and not KEEP_LINE.match(other['text']) for other in rest):
                operations.append('exclusión del pie gráfico separado del cierre y leído con baja confianza')
                break
        if all(_trace_word(w) for w in words):
            operations.append('exclusión de trazos de rúbrica o sello leídos como letras sueltas')
            previous_bottom = max(previous_bottom, line['y'] + line['h'])
            continue
        start = 0
        while start < len(words) - 1 and _trace_word(words[start]):
            start += 1
        rest = words[start:]
        if start and len(rest) >= 2 and _confidence({'words': rest}) >= 75:
            operations.append('separación de trazos de baja confianza al inicio de una línea del cierre')
            words = rest
        text = ' '.join(w['text'] for w in words)
        # Tratamiento deformado («ng.») junto a un nombre leído con claridad: reutilizar
        # la lectura de referencia solo si el nombre coincide palabra por palabra.
        if len(words) >= 3 and not SIGNER.match(words[0]['text']):
            names = [old for old in reference if len(old.get('words', [])) == len(words)
                     and SIGNER.match(old['words'][0]['text']) and _confidence(old) >= 85
                     and [w['text'] for w in old['words'][1:]] == [w['text'] for w in words[1:]]]
            if len(names) == 1:
                operations.append('tratamiento del firmante tomado de la lectura completa con el mismo nombre')
                words = [dict(w) for w in names[0]['words']]
                text = names[0]['text']
        kept.append(dict(line, text=text, words=words))
        previous_bottom = line['y'] + line['h']
    return head + kept, list(dict.fromkeys(operations))


def exclude_ocr_noise(text, evidence=()):
    """Retirar fragmentos aislados con evidencia de ruido, conservando texto dudoso."""
    rows=text.splitlines(keepends=True)
    nonempty=[i for i,row in enumerate(rows) if row.strip()]
    remove=set()
    # Residuos del borde o logotipo antes del comienzo formal del documento.
    prefix=[]
    for index in nonempty:
        if graphic_fragment(rows[index]):
            prefix.append(index)
        else:
            if len(prefix)>=2 and ANCHOR.match(rows[index].strip()):
                remove.update(prefix)
            break
    by_text={}
    for line in evidence:
        by_text.setdefault(line['text'].strip(),[]).append(line)
    for index in nonempty:
        value=rows[index].strip()
        if not graphic_fragment(value):
            continue
        matches=by_text.get(value,[])
        if not matches:
            continue
        # Nunca borrar una palabra reconocida de forma fiable en otra aparición.
        words=[word for line in matches for word in line.get('words',[])]
        if not words or any(word.get('conf',100)>=60 for word in words):
            continue
        isolated=(index==0 or not rows[index-1].strip()) and (index==len(rows)-1 or not rows[index+1].strip())
        if isolated:
            remove.add(index)
    if not remove:
        return text
    cleaned=''.join(row for index,row in enumerate(rows) if index not in remove)
    return re.sub(r'\n[ \t]*\n(?:[ \t]*\n)+','\n\n',cleaned).lstrip('\r\n')
