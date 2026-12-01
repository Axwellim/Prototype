import pytest
from unittest.mock import Mock, patch
from PIL import Image
from app.signature_columns import read_signature_columns
from test_signatures import line


def source():
    return [line('Párrafo final conservado.',100,600),line(' Atentamente,',400,1050),
            line('PRESIDENTA',100,1200),line('PRESIDENTE',600,1200),
            line('CI. 123456',100,1300),line('Cel: 0123456',600,1340)]


def test_two_columns_preserve_block_order_and_literal_uncertain_readings(tmp_path):
    left = [line('Ing. Ana Pérex',10,10),line('PRESIDENTA',10,40),line('CI. 123456',10,70)]
    right = [line('Sr. Luis Gómez',10,10),line('PRESIDENTE',10,40),line('Cel: 0123456',10,70)]
    with patch('app.signature_columns.tsv_lines',side_effect=[left,right]):
        text = read_signature_columns(Image.new('RGB',(1000,1600),'white'),source(),tmp_path,None,Mock(return_value='Atentamente,'))
    assert text.startswith('Párrafo final conservado.')
    assert text.index('Ana Pérex') < text.index('CI. 123456') < text.index('Luis Gómez')
    assert 'Pérez' not in text


def test_missing_name_or_missing_second_column_keeps_existing_reading(tmp_path):
    engine = Mock(return_value='')
    image = Image.new('RGB',(1000,1600),'white')
    with patch('app.signature_columns.tsv_lines',return_value=[line('PRESIDENTA',10,20)]):
        assert read_signature_columns(image,source(),tmp_path,None,engine) is None
    assert read_signature_columns(image,source()[:3],tmp_path,None,engine) is None


def test_missing_closing_is_recovered_only_from_optical_reading_before_two_roles(tmp_path):
    rows = [item for item in source() if 'Atentamente' not in item['text']]
    left = [line('Ing. Ana Pérez',10,10),line('PRESIDENTA',10,40),line('CI. 123456',10,70)]
    right = [line('Sr. Luis Gómez',10,10),line('PRESIDENTE',10,40),line('Cel: 0123456',10,70)]
    recovered = [line('Ajentamente,',400,70)]
    with patch('app.signature_columns.tsv_lines', side_effect=[recovered, left, right]):
        text = read_signature_columns(Image.new('RGB',(1000,1600),'white'),rows,tmp_path,None,Mock(return_value='Atentamente,'))
    assert 'Atentamente,' in text and 'Ana Pérez' in text and 'Luis Gómez' in text
    with patch('app.signature_columns.tsv_lines', return_value=[]):
        assert read_signature_columns(Image.new('RGB',(1000,1600),'white'),rows,tmp_path,None,Mock(return_value='')) is None


@pytest.mark.parametrize('alternative_name,expected', [('Ing. Ana Pérex', 'Ing. Ana Pérex'), ('Ing. Ana Pérez', 'Ing. Ana Pérez')])
def test_precision_requires_agreement_and_records_both_readings(tmp_path, alternative_name, expected):
    from app.config import Settings
    from app.schemas import OcrVariant
    (tmp_path/'spa.traineddata').write_bytes(b'modelo simulado')
    config = Settings(api_token='x'*40, refinement_tessdata_dir=str(tmp_path))
    left = [line('Ing. Ana Pérex',10,10),line('PRESIDENTA',10,40),line('CI. 123456',10,70)]
    right = [line('Sr. Luis Gómez',10,10),line('PRESIDENTE',10,40),line('Cel: 0123456',10,70)]
    models_used = []
    def optical(path, settings, **kwargs):
        if path.name == 'precision-0-name.png':
            models_used.append(settings.tessdata_dir)
            return 'Ing. Ana Pérez' if settings.tessdata_dir == str(tmp_path) else alternative_name
        return 'Atentamente,'
    traces = []
    with patch('app.signature_columns.tsv_lines',side_effect=[left,right]):
        text = read_signature_columns(Image.new('RGB',(1000,1600),'white'),source(),tmp_path,config,optical,traces=traces)
    assert expected in text
    trace = next(item for item in traces if item['region'] == 'firma-1-name')
    assert [item['texto'] for item in trace['lecturas']] == ['Ing. Ana Pérez', alternative_name]
    assert trace['texto_previo'] == 'Ing. Ana Pérex'
    assert trace['discrepancia'] is (alternative_name != 'Ing. Ana Pérez')
    assert len(OcrVariant(modo='original', texto=text, duracion_ms=1, lecturas_regionales=traces).lecturas_regionales) == len(traces)
    assert text.startswith('Párrafo final conservado.')
    assert str(tmp_path) in models_used and config.tessdata_dir in models_used
