"""Comparar lecturas con un ejemplo revisado, sin modificar ni generar OCR."""
import json
import re
import sys
import unicodedata
from rapidfuzz.distance import Levenshtein


def tokens(text):
    return re.findall(r'\w+', unicodedata.normalize('NFC', text).casefold())


def compare(reference, text):
    expected, actual = tokens(reference), tokens(text)
    if not expected:
        raise ValueError('El ejemplo revisado no contiene palabras.')
    changes = Levenshtein.editops(expected, actual)
    details = []
    for change in list(changes)[:40]:
        details.append({'tipo': change.tag,
                        'esperado': expected[change.src_pos] if change.tag != 'insert' else '',
                        'obtenido': actual[change.dest_pos] if change.tag != 'delete' else ''})
    return {'palabras': len(expected), 'errores': len(changes),
            'omitidas': sum(c.tag == 'delete' for c in changes),
            'cambiadas': sum(c.tag == 'replace' for c in changes),
            'agregadas': sum(c.tag == 'insert' for c in changes),
            'tasa_error': round(100 * len(changes) / len(expected), 2),
            'diferencias': details}


def main():
    data = json.load(sys.stdin)
    if any(not isinstance(data.get(key), str) or len(data[key]) > 500000 for key in ('referencia', 'antes', 'despues')):
        raise ValueError('Texto de comparación inválido o demasiado extenso.')
    print(json.dumps({'politica': 'palabras-nfc-minusculas-v1', 'antes': compare(data['referencia'], data['antes']),
                      'despues': compare(data['referencia'], data['despues'])}, ensure_ascii=True))


if __name__ == '__main__':
    main()
