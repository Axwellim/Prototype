from unittest.mock import Mock

from PIL import Image

from app.config import Settings
from app.numbered_lists import recover_numbered_list
from app.paragraphs import reflow_paragraphs
from test_formal_regions import row, tsv


def run(tmp_path, numbers=(1,2,3), text=None):
    entries=['Primera actividad de apertura.','Segunda actividad para la comunidad.','Tercera actividad de cierre.']
    original=text or 'Orden del día:\n'+'\n'.join(entries)+'\nPárrafo final del documento.'
    rows=[row(f'{n}. {entry}',20+index*40,x=50) for index,(n,entry) in enumerate(zip(numbers,entries))]
    engine=Mock(return_value=tsv(rows))
    result=recover_numbered_list(original,Image.new('RGB',(1400,1800),'white'),
        [row('Orden del día:',400)],tmp_path,Settings(api_token='x'*40),engine)
    return original,result


def test_recupera_numeros_observados_y_conserva_cierre(tmp_path):
    _,result=run(tmp_path)
    assert '1. Primera actividad' in result
    assert '2. Segunda actividad' in result
    assert '3. Tercera actividad' in result
    assert result.endswith('Párrafo final del documento.')
    assert '\n2. Segunda' in reflow_paragraphs('De mi consideración:\n'+result)


def test_no_infiere_numero_omitido_por_motor(tmp_path):
    original,result=run(tmp_path,numbers=(1,3,4))
    assert result==original


def test_no_reemplaza_lista_con_otro_contenido(tmp_path):
    original,result=run(tmp_path,text='Orden del día:\nContenido distinto sin las actividades observadas.')
    assert result==original


def test_no_altera_cantidad_impresa_previamente(tmp_path):
    original='Orden del día:\nPrimera actividad de apertura.\nSegunda actividad para la comunidad 250.\nTercera actividad de cierre.\nPárrafo final del documento.'
    _,result=run(tmp_path,text=original)
    assert result==original
