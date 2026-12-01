from unittest.mock import patch
import numpy as np
from PIL import Image
from app.config import load_settings
from app.continuation import recover_continuation
from app.addressees import recover_addressees
from app.addressees import fragmented_addressees
from app.formal_text import email_from_ocr
from test_signatures import line
from test_layout import HEADER


def config():
    return load_settings().model_copy(update={'api_token':'x'*40,'refinement_tessdata_dir':''})


def table(text):
    return HEADER+''.join(f'5\t1\t1\t1\t1\t{i+1}\t{10+i*10}\t20\t8\t15\t95\t{word}\n' for i,word in enumerate(text.split()))


def rows():
    return [line('Fecha: viernes 10 de mayo',100,300),line('Hora: 09h00',100,350),
            line('Texto presente con parte de una solicitud.',100,500),
            line('Atentamente,',100,800),line('Ing. Ana Pérez',100,1000),line('PRESIDENTA',100,1040)]


def test_missing_prose_is_recovered_without_changing_signer(tmp_path):
    points=np.array([(x,.105,1.) for x in np.linspace(.1,.59,40)])
    restored='Párrafo inicial recuperado con información antes omitida. '+ 'Texto de la planificación y requisitos de participación. '*5
    with patch('app.continuation.text_components',return_value=points):
        result=recover_continuation(Image.new('RGB',(1000,1600),'white'),rows(),tmp_path,config(),lambda *a,**k:table(restored))
    assert result and 'Párrafo inicial recuperado' in result
    assert 'Ing. Ana Pérez\nPRESIDENTA' in result


def test_complete_or_unrelated_page_needs_no_extra_ocr(tmp_path):
    def unexpected(*a,**k): raise AssertionError('No releer sin evidencia de omisión')
    assert recover_continuation(Image.new('RGB',(1000,1600),'white'),rows()[:-1],tmp_path,config(),unexpected) is None
    points=np.empty((0,3))
    with patch('app.continuation.text_components',return_value=points):
        assert recover_continuation(Image.new('RGB',(1000,1600),'white'),rows(),tmp_path,config(),unexpected) is None


def test_incomplete_recipient_reread_keeps_previous_reading(tmp_path):
    original=[]
    for i in range(3):
        original += [line('Ingeniero',100,200+i*120),line('Persona Apellido',100,230+i*120),
                     line('PRESIDENTE DEL CONSEJO',100,260+i*120),line('Presente',100,290+i*120)]
    assert recover_addressees(Image.new('RGB',(1000,1600),'white'),original,tmp_path,config(),lambda *a,**k:table('Ingeniero Persona Apellido')) is None


def test_email_punctuation_from_isolated_ocr_does_not_complete_domain_letters():
    assert email_from_ocr('persona(odominio gob.ec,')=='persona@dominio.gob.ec'
    assert email_from_ocr('persona(Odominio pob.ec,')=='persona@dominio.pob.ec'
    assert email_from_ocr('persona dominio gob.ec') is None


def test_fragmented_list_checks_geometry_instead_of_global_coverage():
    original=[]
    for i in range(3):
        original += [line('Ingeniero',100,200+i*120),line('Persona Apellido',100,230+i*120),
                     line('PRESIDENTE DEL CONSEJO',100,260+i*120),line('Presente',100,290+i*120)]
    assert not fragmented_addressees(original)
    noise=[line('xy',100,325,confidence=20),line('zz',100,445,confidence=20)]
    assert fragmented_addressees(original+noise)
    missing=original+[line('PRESIDENTE DEL CONSEJO',100,700),line('Presente',100,730)]
    assert fragmented_addressees(missing)
