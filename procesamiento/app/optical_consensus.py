"""Lecturas independientes: la confianza no autoriza sustituir palabras."""
from .layout import tsv_lines, render_lines
import re
import unicodedata
from time import perf_counter


def combine_by_confidence(primary, alternative, trim_noise=False):
    # Nombre conservado para compatibilidad con llamadas antiguas. No mezclar
    # palabras ni completar una lectura vacía con la alternativa.
    return literal_reading(primary)[0]


def literal_reading(raw):
    if not raw.startswith('level\tpage_num\t'):
        return raw.strip(), []
    lines = tsv_lines(raw)
    return render_lines(lines).strip(), [word['conf'] for line in lines for word in line['words']]


def same_reading(first, second):
    return ' '.join(unicodedata.normalize('NFC', first).split()) == ' '.join(unicodedata.normalize('NFC', second).split())


def read_region_pair(path, primary_settings, alternative_settings, recognize, traces,
                     region, box, image_size, previous='', origin=(0, 0), page_size=None):
    """Dos ejecuciones secuenciales; coordenadas relativas a la página preparada."""
    page_width, page_height = page_size or image_size
    x0, y0, x1, y1 = box
    width, height = image_size
    clipped = (max(0, min(width, x0)), max(0, min(height, y0)),
               max(0, min(width, x1)), max(0, min(height, y1)))
    readings = []
    for model, config in (('precision', primary_settings), ('principal', alternative_settings)):
        started = perf_counter()
        raw = recognize(path, config, tsv=True, psm=7)
        text, confidence = literal_reading(raw)
        readings.append({'modelo': model, 'motor': 'tesseract', 'idioma': 'spa', 'psm': 7,
                         'texto': text, 'confianzas': confidence,
                         'duracion_ms': round((perf_counter() - started) * 1000),
                         'configuracion': {'psm': 7, 'dpi': config.render_dpi}})
    discrepancy = not same_reading(readings[0]['texto'], readings[1]['texto'])
    traces.append({'region': region, 'caja': [(clipped[0] + origin[0]) / page_width,
                   (clipped[1] + origin[1]) / page_height, (clipped[2] + origin[0]) / page_width,
                   (clipped[3] + origin[1]) / page_height],
                   'coordenadas': 'pagina_preprocesada', 'texto_previo': previous,
                   'lecturas': readings, 'discrepancia': discrepancy,
                   'decision': 'conservar_previa' if discrepancy else 'coincidencia'})
    return None if discrepancy else readings[0]['texto']


def agreed_literal_name(primary, alternative):
    """Rescatar el nombre coincidente cuando la firma oculta su tratamiento."""
    texts = [combine_by_confidence(raw, '') for raw in (primary, alternative)]
    names = [re.findall(r'\b[A-ZÁÉÍÓÚÜÑ][a-záéíóúüñ]+(?:[-\'][A-ZÁÉÍÓÚÜÑ]?[a-záéíóúüñ]+)*\b', text) for text in texts]
    return ' '.join(names[0]) if len(names[0]) >= 2 and names[0] == names[1] else None
