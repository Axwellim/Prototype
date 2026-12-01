"""Detecta indicios locales de texto OCR dañado; no modifica la transcripción."""
import json
import re
import sys
from pathlib import Path
from functools import lru_cache
from spylls.hunspell import Dictionary

DICTIONARY = Path(__file__).resolve().parents[1] / 'laravel/resources/lexico/es'


def evaluate(pages):
    dictionary = Dictionary.from_files(str(DICTIONARY))
    known = lru_cache(maxsize=20000)(dictionary.lookup)
    regional = {line.strip() for line in DICTIONARY.with_name('terminos-institucionales.txt').read_text(encoding='utf-8').splitlines()
                if line.strip() and not line.startswith('#')}
    results = []
    for page in pages:
        text = page.get('texto', '')
        original_text = text
        text = re.sub(r'https?://\S+|www\.\S+|[\w.+-]+@[\w.-]+', ' ', text)
        # Unir palabras cortadas únicamente al final de línea.
        text = re.sub(r'([a-záéíóúüñ])-\s*\n\s*([a-záéíóúüñ])', r'\1\2', text)
        tokens = re.findall(r'(?<![\w@])[a-záéíóúüñÁÉÍÓÚÜÑA-Z]+(?![\w@])', text)
        unknown = []
        for token in tokens:
            # No convertir nombres propios, siglas ni direcciones en supuestos errores.
            # Una mayúscula inicial no oculta una tilde imposible en una palabra común.
            lower = token.lower()
            accent_error = token.istitle() and any(
                known(lower[:i] + dict(zip('áéíóú', 'aeiou'))[letter] + lower[i+1:])
                for i, letter in enumerate(lower) if letter in 'áéíóú') and not known(lower)
            if len(token) < 4 or len(token) > 25 or (not token.islower() and not accent_error) or lower in regional:
                continue
            if not known(lower):
                unknown.append(token)
        unique = set(unknown)
        clear = set()
        for word in unique:
            for index, letter in enumerate(word.lower()):
                if letter in 'áéíóú':
                    alternative = word.lower()[:index] + dict(zip('áéíóú', 'aeiou'))[letter] + word.lower()[index+1:]
                    if known(alternative):
                        clear.add(word)
        # Confusión OCR de s/g: «log» existe en el diccionario, pero no actúa
        # como determinante después de estas preposiciones. Señalar, no sustituir.
        contextual = set(re.findall(r'\b(?:de|a|con|para|por)\s+(log|tas)\s+(?=[a-záéíóúüñ]{4,}\b)', text))
        unique.update(contextual)
        clear.update(contextual)
        # Tratamientos aislados con una o dos letras iniciales perdidas.
        titles={'ingeniera','ingeniero','licenciada','licenciado','doctora','doctor','economista','abogada','abogado'}
        title_case_damaged=False
        for line in text.splitlines()[:20]:
            candidate=line.strip().strip('.,:;')
            if len(candidate)>=5 and any(candidate.casefold()==title[missing:] for title in titles for missing in (1,2)):
                if candidate.islower():
                    unique.add(candidate);clear.add(candidate)
                else:
                    title_case_damaged=True
        reasons = []
        # El diccionario por sí solo no detecta «orden del dí», ni fragmentos
        # cortos que quedaron fuera del filtro léxico. Señalar, nunca inventar.
        if re.search(r'\borden\s+del\s+d[ií]\b(?!a)',original_text,re.I):
            reasons.append('lista_incompleta')
        if re.search(r'[.!?][ \t]+[A-Z]{1,2}[ \t]*(?=\n\s*\n|\Z)',original_text):
            reasons.append('residuo_grafico')
        for fragment in re.finditer(r'(?<!\w)([a-záéíóúñ]{2,5})[ \t]+([a-zñ]{1,3})(?!\w)',text):
            left,right=fragment.groups()
            if left not in regional and right not in regional and not known(left) and (not known(right) or right=='pp'):
                # «pp. 12» puede ser una cita bibliográfica; no confundirla con ruido.
                if right=='pp' and re.match(r'\.?\s*\d',text[fragment.end():]):continue
                reasons.append('fragmento_corto_deteriorado')
                break
        # Los contactos se verifican antes de ocultar URL/correos al diccionario.
        for contact in re.findall(r'(?im)\b(?:e-?mail|correo(?:\s+electr[oó]nico)?)\s*:?\s*([^\r\n]+)',original_text):
            if re.search(r'\b[\w.%+-]+\.[a-z]{2,}\b',contact,re.I) and not re.search(r'[\w.%+-]+@[\w.-]+\.[a-z]{2,}\b',contact,re.I):
                reasons.append('contacto_deteriorado')
        marginal = re.findall(r'(?m)\S[ \t]+([A-Z])[ \t]*$',original_text)
        if any(marginal.count(letter)>=3 for letter in set(marginal)):
            reasons.append('glifos_marginales')
        for line in original_text.splitlines()[-4:]:
            if (not re.match(r'^\s*(?:Anexos?|Nota|Adjuntos?)\s*[:.]',line,re.I)
                and re.search(r'\b(?:www|waw|wwv|wvv)[.\\]',line,re.I)
                and re.search(r'[>\\]|\b[A-ZÁÉÍÓÚÑ]{4,}\s+[A-ZÁÉÍÓÚÑ]{4,}\b',line)):
                reasons.append('pie_grafico_deteriorado')
            if (re.search(r'\b20\d{2}\s*[-–—]\s*20\d{2}\b',line)
                and re.search(r'\b(?:gad|cad|parroqu\w*|administraci\w*)\b',line,re.I)
                and len(re.findall(r'\d{3,}',line))>=3
                and (re.search(r'[<>€$]|\b[A-Z]\s+[A-Z]\b',line) or '@' in line)):
                reasons.append('pie_grafico_deteriorado')
        if title_case_damaged:reasons.append('bloque_incompleto')
        if len(unique) >= 2 or clear:
            reasons.append('palabras_sospechosas')
        # Señales acotadas de concordancia; no equivalen a una revisión semántica completa.
        if re.search(r'\bse\s+encuentra\s+(?:ubicados|ubicadas|afectados|afectadas)\b|\b(?:los|las)\s+mism[oa]s\s+se\s+encuentra\b', text, re.I):
            reasons.append('concordancia_sospechosa')
        # Segundo control: integridad de bloques, independiente del diccionario.
        # No intentar completar con texto inventado lo que falta en la imagen.
        dangling = r'\b(?:del|de|para|con|por|las|los|el|la|y)\s*[,;:]?\s*$'
        subject = re.search(r'(?ims)^[ \t]*ASUNTO\s*[:.–-][ \t]*(.+?)(?=\n[ \t]*\n|^[ \t]*De\s+(?:mis?|nuestras?)\s+consideraci[oó]n|\Z)', text)
        closing = re.search(r'(?im)^\s*Atentament[eo]\s*[,.:;]?\s*$', text)
        if (subject and re.search(dangling, subject[1], re.I)) or (closing and re.search(dangling, text[:closing.start()], re.I)):
            reasons.append('bloque_incompleto')
        # El diccionario general omite siglas y nombres; comprobar por separado
        # las palabras comunes de cargos, sin completar nombres propios.
        role_words={'parroquial','municipal','institucional','provincial','presidenta','presidente','secretaria','secretario','gobierno','coordinacion'}
        for line in text.splitlines():
            if re.match(r'^\s*(?:PRESIDENT[EA]|DIRECTOR[AE]?|SECRETARI[OA]|VOCAL|GOBIERNO|GAD)\b',line):
                words=re.findall(r'\b[A-ZÁÉÍÓÚÜÑ]{5,}\b',line)
                if any(not known(word.lower()) and word.lower() not in regional
                       and any(full.startswith(word.lower()) and 1<=len(full)-len(word)<=5 for full in role_words) for word in words):
                    reasons.append('bloque_incompleto')
        if closing:
            tail=text[closing.end():].strip()
            signature_words=re.findall(r'[^\W\d_]+',tail)
            if not signature_words or max(map(len,signature_words))<3:
                reasons.append('firma_incompleta')
            # El ruido de una rúbrica puede parecer letras válidas al diccionario.
            # Las iniciales con punto no cuentan como letras sueltas deterioradas.
            for line in [row for row in tail.splitlines() if row.strip()][:3]:
                if len(re.findall(r'(?<!\w)[A-Za-z](?![\w.])',line))>=3:
                    reasons.append('firma_con_ruido')
                    break
        present=re.search(r'(?im)^\s*Presente[. –-]*$',text)
        formal_heading=present or re.search(r'(?im)^\s*ASUNTO\s*[:.]',text)
        if formal_heading and re.search(r'\bDe\s+(?:mis?|nuestras?)\s+consideraci[oó]n',text,re.I):
            heading=text[:formal_heading.start()]
            if not re.search(r'\b\d{1,2}\s+de\s+(?:enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|octubre|noviembre|diciembre)\s+(?:de[l]?\s+)?\d{4}\b',heading,re.I):
                reasons.append('fecha_no_detectada')
        if re.search(r'\b\d{5,}\s*[ap]\.?m\b',text,re.I):
            reasons.append('hora_deteriorada')
        if re.search(r'(?im)^[ \t]*(?!muy[ \t])[^\n]{1,15}[ \t]+Atentamente[ \t]*[,.:;]?[ \t]*$',text):
            reasons.append('firma_con_ruido')
        if re.search(r'(?i)(?<![\w@])[\w.%-]{6,}(?:gmail|qmail|hotmail|outlook|yahoo)\.(?:com|es|ec)\b',text):
            reasons.append('contacto_deteriorado')
        if re.search(r'(?im)^\s*(?:OFICIO|CIRCULAR|MEMORANDO|DELEGACI[ÓO]N)\b[^\n]*\b[A-Z]{2,}[01][A-Z]*-\d', text):
            reasons.append('identificador_ambiguo')
        # Ruido concentrado: una línea deteriorada no debe diluirse en una página buena.
        for line in text.splitlines():
            words = re.findall(r'\b[a-záéíóúüñ]{4,}\b', line)
            damaged = {word for word in words if word in unique}
            if len(damaged) >= 3 and len(damaged) / max(1, len(words)) >= .4:
                reasons.append('bloque_deteriorado')
                break
        fragments = []
        for line in text.splitlines():
            words = sorted(word for word in unique if re.search(r'(?<!\w)' + re.escape(word) + r'(?!\w)', line))
            for word in words:
                position = re.search(r'(?<!\w)' + re.escape(word) + r'(?!\w)', line)
                context = line[max(0, position.start()-150):position.end()+150]
                existing = next((f for f in fragments if f['contexto'] == context), None)
                if existing:
                    existing['palabras'].append(word)
                else:
                    fragments.append({'contexto': context, 'palabras': [word]})
        results.append({'numero': int(page['numero']), 'motivos': reasons,
                        'palabras_sospechosas': len(unique),
                        'indicios_claros': len(clear),
                        'palabras_analizadas': sum(len(t) >= 4 and t.islower() for t in tokens),
                        'fragmentos': fragments[:12]})
    return results


if __name__ == '__main__':
    print(json.dumps(evaluate(json.load(sys.stdin)), ensure_ascii=True))
