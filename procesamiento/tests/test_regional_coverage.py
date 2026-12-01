from unittest.mock import Mock

from PIL import Image

from app.config import Settings
from app.layout import render_lines
from app.regional_coverage import recover_missing_regions, exclude_graphic_letterhead, exclude_graphic_footer, _merge
from test_formal_regions import row, tsv


def prose():
    return [row('Texto del documento que permanece reconocido correctamente.', 400+i*35) for i in range(5)]


def test_recupera_fecha_de_carta_sin_numero_de_oficio(tmp_path):
    lines=[row('Ingeniera',260),row('Presente.',340),row('De mi consideración:',370)]+prose()
    engine=Mock(return_value=tsv([row('Villa Nueva, 8 de mayo de 2029',30,x=700)]))
    result,operations,_=recover_missing_regions(Image.new('RGB',(1400,1800),'white'),lines,tmp_path,Settings(api_token='x'*40),engine)
    assert 'Villa Nueva, 8 de mayo de 2029' in render_lines(result)
    assert any('sin número' in operation for operation in operations)


def test_fecha_ausente_se_advierte_sin_inventarla(tmp_path):
    lines=[row('Presente.',340)]+prose()
    engine=Mock(return_value=tsv([row('Texto sin fecha visible',30)]))
    result,_,notes=recover_missing_regions(Image.new('RGB',(1400,1800),'white'),lines,tmp_path,Settings(api_token='x'*40),engine)
    assert render_lines(result)==render_lines(lines)
    assert any('No se pudo confirmar ópticamente la fecha' in note for note in notes)


def test_recupera_fecha_omitida_sin_reescribir_identificador(tmp_path):
    lines=[row('OFICIO N° ABC-123-2029',250,x=600)]+prose()
    original=render_lines(lines)
    engine=Mock(return_value=tsv([row('Localidad, 8 de mayo de 2029',50,x=20)]))
    image=Image.new('RGB',(1400,1800),'white');before=image.tobytes()
    recovered,operations,notes=recover_missing_regions(image,lines,tmp_path,Settings(api_token='x'*40),engine)
    assert 'Localidad, 8 de mayo de 2029' in render_lines(recovered)
    assert 'OFICIO N° ABC-123-2029' in render_lines(recovered)
    assert render_lines(lines)==original and image.tobytes()==before
    assert engine.call_count==1


def test_no_inventa_fecha_si_la_relectura_no_la_observa(tmp_path):
    lines=[row('OFICIO N° ABC-123-2029',250,x=600)]+prose()
    engine=Mock(return_value=tsv([row('Texto sin fecha legible',50,x=20)]))
    recovered,_,_=recover_missing_regions(Image.new('RGB',(1400,1800),'white'),lines,tmp_path,Settings(api_token='x'*40),engine)
    assert render_lines(recovered)==render_lines(lines)


def test_despega_despedida_de_marca_de_firma_sin_agregar_esa_marca(tmp_path):
    lines=prose()+[row('PRESIDENTA DEL GOBIERNO LOCAL',1000,x=500)]
    engine=Mock(return_value=tsv([row('Atentamente, (',30,x=20)]))
    recovered,_,_=recover_missing_regions(Image.new('RGB',(1400,1800),'white'),lines,tmp_path,Settings(api_token='x'*40),engine)
    assert 'Atentamente,' in render_lines(recovered)
    assert 'Atentamente, (' not in render_lines(recovered)


def test_conserva_palabras_y_cifras_previas_ante_relectura_discrepante():
    original=row('Número 1234567890 confirmado',600)
    changed=row('Número 9234567890 cambiado',600)
    result=_merge([original],[changed,row('Atentamente,',800)])
    assert '1234567890' in render_lines(result)
    assert '9234567890' not in render_lines(result)
    assert render_lines(result).count('Número')==1
    assert 'Atentamente,' in render_lines(result)


def test_separa_marca_inicial_sin_borrar_fecha_destinatario_ni_mencion_del_cuerpo():
    logo=row('VillaNueva',90,x=100,h=60)
    lines=[logo,row('OFICIO N° ABC-123-2029',270,x=600),row('Localidad, 8 de mayo de 2029',320,x=500),
           row('Señora Persona de Prueba',370),*prose(),row('PRESIDENTA DEL GOBIERNO LOCAL',1000)]
    text=render_lines(lines)+'\nVillaNueva\n'
    result=exclude_graphic_letterhead(text,lines,(1400,1800))
    assert result.count('VillaNueva')==1
    assert '8 de mayo de 2029' in result and 'Señora Persona de Prueba' in result
    assert 'ABC-123-2029' in result


def test_titulo_legitimo_no_se_excluye_como_logotipo():
    lines=[row('INFORME',90,x=100,h=60),*prose(),row('PRESIDENTA DEL GOBIERNO LOCAL',1000)]
    assert exclude_graphic_letterhead(render_lines(lines),lines,(1400,1800))==render_lines(lines)


def test_pie_grafico_no_elimina_contactos_del_firmante():
    signature=row('Correo: persona@ejemplo.org www.ejemplo.org',1200,h=20)
    footer=row('Contacto: oficina@ejemplo.org www.ejemplo.org 123456 789',1700,h=10)
    lines=prose()+[signature,footer]
    result=exclude_graphic_footer(render_lines(lines),lines,(1400,1800))
    assert signature['text'] in result and footer['text'] not in result


def test_pie_separado_por_espacio_no_se_confunde_con_parrafo_del_cuerpo():
    footer=row('Contacto: oficina@ejemplo.org www.ejemplo.org 123456 789',1720,h=20)
    lines=prose()+[footer]
    assert footer['text'] not in exclude_graphic_footer(render_lines(lines),lines,(1400,1800))
    close=prose()+[row('Texto final del firmante completo.',1675),footer]
    assert footer['text'] in exclude_graphic_footer(render_lines(close),close,(1400,1800))


def test_correo_discrepante_se_conserva_y_queda_advertido(tmp_path):
    contact=row('personaMejemplo.com',1090,x=500)
    lines=prose()+[row('PRESIDENTA DEL GOBIERNO LOCAL',1000,x=500),contact]
    def engine(path,settings,**kwargs):
        if kwargs.get('tsv'):
            return tsv([row('Atentamente,',30,x=20)])
        return 'persona@ejemplo.com' if kwargs.get('psm')==7 else 'personas@ejemplo.com'
    result,_,notes=recover_missing_regions(Image.new('RGB',(1400,1800),'white'),lines,tmp_path,Settings(api_token='x'*40),engine)
    assert contact['text'] in render_lines(result)
    assert 'persona@ejemplo.com' not in render_lines(result)
    assert any('No se pudo confirmar ópticamente un correo' in note for note in notes)


def test_pie_con_logotipos_y_periodo_administrativo_se_retira_como_bloque():
    lines=prose()+[row('CEL: 0991234567',1430),row('Admimstracion 2024-2028',1670,h=18),row('fragmentos www.ejemplo.org',1710,h=18)]
    result=exclude_graphic_footer(render_lines(lines),lines,(1400,1800))
    assert '2024-2028' not in result and 'fragmentos' not in result
    assert 'CEL: 0991234567' in result


def test_anexo_posterior_no_se_retira_como_pie():
    lines=prose()+[row('Anexo: requisitos de presentación.',1670),row('Consultar www.ejemplo.org',1710)]
    assert exclude_graphic_footer(render_lines(lines),lines,(1400,1800))==render_lines(lines)


def test_pie_deteriorado_sin_web_ni_correo_reconocibles():
    first=row('Adrnistrac',1660,h=10)
    banner=row('yr GudParroqal B 2510120-2530 105 zz ejemplo oo',1690,h=10)
    for line in [first,banner]:
        for word in line['words']:word['conf']=35
    contact=row('CEL: 0991234567',1400)
    lines=prose()+[contact,first,banner]
    result=exclude_graphic_footer(render_lines(lines),lines,(1400,1800))
    assert first['text'] not in result and banner['text'] not in result
    assert contact['text'] in result
    # La misma línea junto al cuerpo no constituye un pie aislado.
    adjacent=prose()+[row('Última línea del cuerpo con contenido relevante.',1660),banner]
    assert banner['text'] in exclude_graphic_footer(render_lines(adjacent),adjacent,(1400,1800))


def test_pie_grafico_con_cajas_ocr_altas_tambien_se_excluye():
    banner=row('zr logo agencia B 2510-2530 105 texto irregular',1710,h=35)
    banner['w']=450
    for word in banner['words']:word['conf']=25
    lines=prose()+[banner]
    assert banner['text'] not in exclude_graphic_footer(render_lines(lines),lines,(1400,1800))
    paragraph=dict(banner,text='La ejecución de 2510 obras en 2530 beneficia a 105 familias.')
    lines=prose()+[paragraph]
    assert paragraph['text'] in exclude_graphic_footer(render_lines(lines),lines,(1400,1800))
