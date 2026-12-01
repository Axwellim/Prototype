"""Palabras y líneas perdidas al combinar lecturas (caso real: oficio GADPRI-337-2026)."""
from PIL import Image, ImageDraw

from app.coverage import recover_line_starts, recover_missing_bands, retain_missing_words


def word(text, x, y, conf, w=None, h=24):
    return {'text': text, 'x': x, 'y': y, 'w': w or 12 * len(text), 'h': h, 'conf': conf}


def line(*words, group=(1, 1)):
    left = min(w['x'] for w in words)
    top = min(w['y'] for w in words)
    return {'text': ' '.join(w['text'] for w in words), 'x': left, 'y': top,
            'w': max(w['x'] + w['w'] for w in words) - left, 'h': max(w['y'] + w['h'] for w in words) - top,
            'group': group, 'words': list(words)}


def tsv(*rows):
    """Tabla TSV de Tesseract con una fila de palabras por línea."""
    header = 'level\tpage_num\tblock_num\tpar_num\tline_num\tword_num\tleft\ttop\twidth\theight\tconf\ttext'
    out = [header]
    for number, words in enumerate(rows, start=1):
        for index, (text, x, y, conf) in enumerate(words, start=1):
            out.append(f'5\t1\t1\t1\t{number}\t{index}\t{x}\t{y}\t{12 * len(text)}\t24\t{conf}\t{text}')
    return '\n'.join(out) + '\n'


def test_conserva_la_lectura_mas_fiable_de_cada_palabra():
    previa = [line(word('Reciba', 288, 692, 97), word('un', 367, 692, 97), word('cordial', 400, 692, 95)),
              line(word('funciones', 288, 722, 97, w=95), word('que', 393, 722, 97))]
    recuperada = [line(word('n', 380, 692, 49, w=14), word('cordial', 400, 692, 96)),
                  line(word('1es', 358, 723, 86, w=30), word('que', 394, 723, 96))]
    resultado = retain_missing_words(previa, recuperada)
    assert [l['text'] for l in resultado] == ['Reciba un cordial', 'funciones que']


def test_no_sustituye_si_la_otra_lectura_es_igual_de_fiable_ni_inserta_residuos():
    previa = [line(word('casa', 100, 100, 92), word('xq', 200, 100, 75))]
    recuperada = [line(word('cosa', 100, 100, 90), word('azul', 300, 100, 95))]
    # 92 frente a 90 no es una diferencia clara; «xq» (75) no es fiable para insertarse.
    assert [l['text'] for l in retain_missing_words(previa, recuperada)] == ['cosa azul']


def _page(lines):
    image = Image.new('RGB', (1440, 1920), 'white')
    draw = ImageDraw.Draw(image)
    # Cada letra es un componente pequeño, como en una página fotografiada.
    for row in lines:
        for w in row['words']:
            for index in range(len(w['text'])):
                x = w['x'] + 12 * index
                draw.rectangle((x, w['y'] + 6, x + 7, w['y'] + w['h'] - 4), fill='black')
    return image


def _cuerpo():
    return [line(*(word(f'palabra{i}', 288 + 110 * i, y, 96) for i in range(8)), group=(2, y)) for y in (800, 830, 860, 890, 920)]


def test_relee_el_inicio_de_una_linea_cortada_por_la_izquierda(tmp_path):
    asunto = line(word('n', 623, 539, 89), word('equipo', 643, 539, 93), word('caminero', 719, 539, 92),
                  word('mantenimiento', 1027, 539, 96, w=150), group=(1, 1))
    final = line(word('Quitumba', 622, 572, 93), group=(1, 2))
    lineas = [asunto, final] + _cuerpo()
    lecturas = iter([
        tsv([('ASUNTO:', 20, 20, 95), ('Solicitud', 140, 20, 96), ('de', 260, 20, 96), ('apoyo', 300, 20, 95), ('con', 380, 20, 93)]),
        tsv([('vial', 20, 20, 95), ('del', 80, 20, 96), ('sector', 130, 20, 96), ('Santa', 220, 20, 94), ('Barbara', 290, 20, 93), ('de', 380, 20, 95)]),
    ])
    resultado, operaciones = recover_line_starts(_page(lineas), lineas, tmp_path, None, lambda *a, **k: next(lecturas))
    textos = [l['text'] for l in resultado]
    assert textos[0] == 'ASUNTO: Solicitud de apoyo con equipo caminero mantenimiento'
    assert textos[1] == 'vial del sector Santa Barbara de Quitumba'
    assert operaciones


def test_no_toca_fechas_alineadas_a_la_derecha_ni_lecturas_que_no_completan_el_fragmento(tmp_path):
    fecha = line(word('Imantag,', 815, 312, 92), word('04', 911, 312, 97), word('noviembre', 976, 312, 91, w=110), word('2026', 1129, 312, 97))
    cortada = line(word('n', 623, 539, 89), word('equipo', 643, 539, 93), word('mantenimiento', 1027, 539, 96, w=150))
    lineas = [fecha, cortada] + _cuerpo()
    # La relectura no termina en una palabra que complete «n»: se conserva la línea.
    engine = lambda *a, **k: tsv([('Solicitud', 140, 20, 96), ('de', 260, 20, 96), ('apoyo', 300, 20, 95)])
    resultado, operaciones = recover_line_starts(_page(lineas), lineas, tmp_path, None, engine)
    assert resultado == lineas and operaciones == []


def test_relee_una_franja_sin_lectura_que_contiene_texto(tmp_path):
    fecha = line(word('Imantag,', 815, 312, 92), word('2026', 1129, 312, 97))
    asunto = line(*(word(f'asunto{i}', 288 + 110 * i, 539, 95) for i in range(8)), group=(3, 1))
    destinatario = [line(word('Estimado', 263, 375, 0)), line(word('Richard', 263, 425, 0), word('Calderón', 360, 425, 0)),
                    line(word('PREFECTO', 263, 450, 0), word('DE', 380, 450, 0), word('IMBABURA', 420, 450, 0))]
    lineas = [fecha, asunto] + _cuerpo()
    pagina = _page(lineas + destinatario)  # la tinta del destinatario existe, pero ninguna lectura la tiene
    engine = lambda *a, **k: tsv([('Estimado', 20, 45, 96)], [('Richard', 20, 95, 95), ('Calderón', 120, 95, 93), ('Saltos', 240, 95, 94)],
                                 [('PREFECTO', 20, 120, 96), ('DE', 140, 120, 95), ('IMBABURA', 180, 120, 96)], [('~~', 400, 150, 20)])
    resultado, operaciones = recover_missing_bands(pagina, lineas, tmp_path, None, engine)
    textos = [l['text'] for l in resultado]
    assert textos[1:4] == ['Estimado', 'Richard Calderón Saltos', 'PREFECTO DE IMBABURA']
    assert '~~' not in ' '.join(textos) and operaciones


def test_un_hueco_sin_tinta_no_se_relee(tmp_path):
    lineas = [line(word('Imantag,', 815, 312, 92), word('2026', 1129, 312, 97)),
              line(*(word(f'asunto{i}', 288 + 110 * i, 539, 95) for i in range(8)), group=(3, 1))] + _cuerpo()
    llamado = []
    resultado, operaciones = recover_missing_bands(_page(lineas), lineas, tmp_path, None, lambda *a, **k: llamado.append(1) or tsv())
    assert resultado == lineas and operaciones == [] and not llamado
