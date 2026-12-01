"""Zona de cierre: rúbricas, sellos y pie gráfico leídos como letras de baja confianza."""
from app.ocr_noise import clean_closing_zone, is_closing


def row(y, *words, x=100):
    """Línea TSV con palabras (texto, confianza)."""
    result, cursor = [], x
    for text, conf in words:
        result.append({'text': text, 'conf': conf, 'x': cursor, 'y': y, 'w': 12 * len(text), 'h': 20})
        cursor += 12 * len(text) + 10
    return {'text': ' '.join(w['text'] for w in result), 'x': x, 'y': y, 'w': cursor - x, 'h': 20, 'words': result, 'group': (y,)}


# Caso real: oficio fotografiado con firma azul, sello y pie con iconos de redes.
LOCAL = [
    row(600, ('Agradeciendo', 95), ('su', 96), ('atención,', 94), ('nos', 95), ('despedimos', 96)),
    row(723, ('Atentamento;', 90)),
    row(814, ('AS', 15), ('Ve', 14), ('A', 45)),
    row(886, ('Y', 37), ('A', 33), ('y', 47)),
    row(920, ('102', 40), ('ng.', 64), ('Erika', 69), ('Cristina', 94), ('Bolaños', 96), ('Escudero', 97)),
    row(951, ('PRESIDENCIA', 94), ('PRESIDENTA', 96), ('DEL', 93), ('GAD', 92)),
    row(978, (':', 0), ('PARROQUIAL', 96), ('DE', 93), ('IMANTAG', 91)),
    row(1008, ('Cl.', 88), ('100465725-8', 88)),
    row(1036, ('Cel:', 96), ('0990667817', 96)),
    row(1567, ('200', 37), ('e', 7), ('AN', 19), ('O', 66), ('hintammantagiyatooos', 0), ('€)', 21), ('Imantag', 34),
        ('ad', 58), ('Parroquial', 46), ('(7)', 41), ('2920:430-2610', 0), ('100', 70), ('¿Y', 2), ('vo', 22), x=0),
]
REFERENCE = [row(1202, ('Ing.', 97), ('Erika', 94), ('Cristina', 96), ('Bolaños', 97), ('Escudero', 97), x=498)]


def texts(lines):
    return [line['text'] for line in lines]


def test_despedida_reconocida_con_letras_deformadas():
    assert is_closing('Atentamento;') and is_closing('Atentamente,') and is_closing('Atenlamente')
    assert not is_closing('Atentamente le saludo') and not is_closing('Atención:') and not is_closing('Antecedente:')


def test_retira_rubrica_sello_y_pie_sin_tocar_el_cierre_impreso():
    cleaned, operations = clean_closing_zone(LOCAL, REFERENCE)
    assert texts(cleaned) == [
        'Agradeciendo su atención, nos despedimos', 'Atentamento;',
        'Ing. Erika Cristina Bolaños Escudero', 'PRESIDENCIA PRESIDENTA DEL GAD',
        'PARROQUIAL DE IMANTAG', 'Cl. 100465725-8', 'Cel: 0990667817',
    ]
    assert any('pie gráfico' in operation for operation in operations)
    assert any('rúbrica o sello' in operation for operation in operations)


def test_sin_lectura_de_referencia_no_inventa_el_tratamiento():
    cleaned, _ = clean_closing_zone(LOCAL, ())
    assert 'ng. Erika Cristina Bolaños Escudero' in texts(cleaned)


def test_conserva_el_texto_cuando_no_hay_despedida_o_es_fiable():
    sin_cierre = [row(100, ('Texto', 95), ('del', 95), ('cuerpo', 95)), row(200, ('AS', 15), ('Ve', 14))]
    assert clean_closing_zone(sin_cierre)[0] == sin_cierre
    # Palabras cortas leídas con claridad (siglas, cargos) nunca se retiran.
    fiable = [row(100, ('Atentamente,', 95)), row(160, ('Ing.', 95), ('Ana', 92), ('Paz', 93)),
              row(190, ('VOCAL', 96), ('DE', 95), ('LA', 94), ('JP', 91))]
    assert texts(clean_closing_zone(fiable)[0]) == texts(fiable)


def test_pie_con_datos_legibles_o_contacto_se_conserva():
    lineas = [row(100, ('Atentamente,', 95)), row(160, ('Ing.', 95), ('Ana', 92), ('Paz', 93)),
              row(900, ('Teléfono:', 45), ('2920', 40), ('430', 41))]
    assert 'Teléfono: 2920 430' in texts(clean_closing_zone(lineas)[0])
