from unittest.mock import Mock

from PIL import Image

from app.config import Settings
from app.formal_blocks import recover_formal_blocks
from test_formal_regions import row, tsv


def fixture():
    return [row('GRAFICO Y RUIDO', 20),
            row('Agradecemos el apoyo de todas las instituciones participantes.', 200),
            row('Con sentimientos de distinguida consideración.', 260),
            row('Atentamente,', 330), row('SELLO ELECTRONICO', 380),
            row('Ing. Persona Nueva', 440), row('PRESIDENTA NACIONAL', 480),
            row('INSTITUCION', 520), row('cc. Dirección de proyectos', 570)]


def test_regional_closing_omits_stamp_but_keeps_printed_signer_and_copy(tmp_path):
    rows=fixture()
    engine=Mock(return_value=tsv(rows[1:]))
    result=recover_formal_blocks(Image.new('RGB',(1300,1800),'white'),rows,tmp_path,Settings(api_token='x'*40),engine)
    assert 'SELLO' not in result and 'GRAFICO' not in result
    assert 'Ing. Persona Nueva' in result and 'cc. Dirección de proyectos' in result
    engine.assert_called_once()


def test_authored_note_between_closing_and_name_is_not_deleted(tmp_path):
    rows=fixture()
    rows[4]=row('Se adjuntan documentos adicionales.',380)
    result=recover_formal_blocks(Image.new('RGB',(1300,1800),'white'),rows,tmp_path,Settings(api_token='x'*40),Mock(return_value=tsv(rows[1:])))
    assert result is None


def test_plain_page_does_not_request_extra_ocr(tmp_path):
    engine=Mock()
    assert recover_formal_blocks(Image.new('RGB',(1300,1800)),fixture()[:3],tmp_path,Settings(api_token='x'*40),engine) is None
    engine.assert_not_called()


def test_missing_addressee_and_salutation_require_optical_confirmation(tmp_path):
    rows=[row('PRESIDENTA DEL GOBIERNO LOCAL',350),row('Presente',400),
          row('Reciba un atento saludo de las instituciones participantes.',650)]
    local=[row('Licenciada',20),row('Nombre Apellido Diferente',60),row('PRESIDENTA DEL GOBIERNO LOCAL',100),
           row('Presente',140),row('De mi consideración:',210),rows[-1]]
    result=recover_formal_blocks(Image.new('RGB',(1300,1800)),rows,tmp_path,Settings(api_token='x'*40),Mock(return_value=tsv(local)))
    assert 'Nombre Apellido Diferente' in result and 'De mi consideración:' in result
    assert recover_formal_blocks(Image.new('RGB',(1300,1800)),rows,tmp_path,Settings(api_token='x'*40),Mock(return_value=tsv(rows))) is None
