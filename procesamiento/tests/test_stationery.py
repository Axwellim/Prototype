from unittest.mock import Mock

from PIL import Image

from app.config import Settings
from app.coverage import retain_missing_words
from app.layout import render_lines
from app.stationery import recover_stationery
from app.stationery import exclude_conagopare_header
from app.stationery import exclude_municipal_logo, exclude_institutional_stationery
from test_formal_regions import row, tsv


def test_logo_municipal_antes_del_oficio_no_borra_ciudad_fecha_ni_cuerpo():
    body='OFICIO No ABC-2029-001\nVilla Nueva, 4 de mayo de 2029\nEl MUNICIPIO participa.'
    assert exclude_municipal_logo('Villa Nueva\nMUNICIPIO\n'+body)==body
    assert exclude_municipal_logo(body)==body
    legitimate='MUNICIPIO DE VILLA NUEVA\n'+body
    assert exclude_municipal_logo(legitimate)==legitimate


def test_logotipo_y_banda_administrativa_conservan_firma_y_menciones_del_cuerpo():
    body='OFICIO No ABC-2029-001\nVilla Nueva, 4 de mayo de 2029\nEl GAD Parroquial participa.\nAtentamente,\nNombre Apellido\nCorreo: persona@ejemplo.org\nTeléfono: 0991234567\n'
    footer='Administración 2024 - 2028\ncontacto@ejemplo.org Gobierno local 2345 123 - 2345 456 www.ejemplo.org/'
    text='GAD Parroquial\nVilla Nueva\n- Trabajamos unidos -\n'+body+'\n'+footer
    assert exclude_institutional_stationery(text)==body
    assert exclude_institutional_stationery(body)==body
    legal=body+'\nAdministración 2024 - 2028\nTexto relevante sobre obligaciones de la entidad.'
    assert exclude_institutional_stationery(legal)==legal


def test_logo_fragments_are_removed_but_body_and_signature_are_preserved():
    for logo in ['conagopare j','% conagopare ,','y, Conagopare']:
        text=logo+'\n%\nNacional\nQuito, 14 de octubre de 2026\nCONAGOPARE\n'
        assert exclude_conagopare_header(text)=='Quito, 14 de octubre de 2026\nCONAGOPARE\n'
    assert exclude_conagopare_header('Texto del cuerpo\nconagopare\n')=='Texto del cuerpo\nconagopare\n'


def test_illumination_recovery_keeps_date_and_identifier_without_duplicating_body():
    date = row('Lugar, 12 de junio de 2028', 100)
    code = row('Delegación Nro. ABC-47-2028', 150)
    body = row('Texto que aparece en ambas lecturas.', 400)
    tail = row('Texto final recuperado.', 900)
    result = retain_missing_words([date, code, body], [body, tail])
    text = render_lines(result)
    assert '12 de junio de 2028' in text
    assert 'ABC-47-2028' in text
    assert text.count('Texto que aparece en ambas lecturas.') == 1
    assert 'Texto final recuperado.' in text


def test_missing_words_in_shared_logo_date_line_are_kept_individually():
    previous = row('GAD Parroquial Ciudad, 12 de junio de 2028', 100)
    recovered = dict(previous, words=previous['words'][:2], text='GAD Parroquial', w=125)
    result = retain_missing_words([previous], [recovered])
    assert [line['text'] for line in result] == ['GAD Parroquial', 'Ciudad, 12 de junio de 2028']


def test_stationery_reads_only_identified_header_and_missing_closing(tmp_path):
    heading = row('GAD Parroquial', 70, x=100)
    brand = row('Localidad', 105, x=100, h=35)
    rows = [heading, brand, row('Localidad, 3 de junio de 2028', 160, x=550),
            row('Delegación Nro. ABC-47-2028', 220, x=500), row('De mis consideraciones:', 500),
            row('Texto del cuerpo que permanece sin modificaciones.', 650),
            row('Última línea del cuerpo impreso.', 1050), row('Ing. Persona Distinta', 1320, x=300),
            row('PRESIDENTA DEL GOBIERNO LOCAL', 1370, x=300), row('CEL: 0123456789', 1470, x=300), row('| al', 1570)]
    closing = row('Atentamente, X', 100, x=300)
    for word in rows[-1]['words']:
        word['conf'] = 20
    def engine(path, settings, **kwargs):
        return tsv([closing]) if kwargs.get('tsv') else 'GAD Parroquial\nLocalidad\nLema visible'
    result, operations = recover_stationery(Image.new('RGB', (1200, 1600), 'white'), rows,
                                            tmp_path, Settings(api_token='x' * 40), engine)
    text = render_lines(result)
    assert 'GAD Parroquial' not in text and 'Lema visible' not in text
    assert 'Localidad, 3 de junio de 2028' in text and 'ABC-47-2028' in text
    assert 'Atentamente,' in text
    assert 'Atentamente, X' not in text
    assert 'Persona Distinta' in text and '0123456789' in text
    assert '| al' not in text
    assert any('despedida' in operation for operation in operations)


def test_unidentified_document_needs_no_additional_ocr(tmp_path):
    rows = [row('Texto sin identificación formal.', 100)]
    engine = Mock(side_effect=AssertionError('No debe releer'))
    result, operations = recover_stationery(Image.new('RGB', (1200, 1600), 'white'), rows,
                                            tmp_path, Settings(api_token='x' * 40), engine)
    assert result is rows and not operations
    engine.assert_not_called()
