from unittest.mock import Mock

from PIL import Image

from app.config import Settings
from app.optical_consistency import refine_anchors, retain_reliable_words, check_signature, exclude_decorative_prefix, recover_incomplete_subject
from test_formal_regions import row


def test_asunto_omitido_solo_se_recupera_con_dos_lecturas_coincidentes(tmp_path):
    image = Image.new('RGB', (1400, 1800), 'white')
    text = 'ASUNTO: Apoyo para la ejecución del\n\nDe mi consideración:\nCuerpo intacto.'
    lines = [row('ASUNTO: Apoyo para la ejecución del', 300), row('proyecto.', 340), row('De mi consideración:', 400)]
    valid = 'ASUNTO: Apoyo para la ejecución del proyecto.'
    settings = Settings(api_token='x'*40)
    result = recover_incomplete_subject(text, image, lines, tmp_path, settings, Mock(side_effect=[valid]*2))
    assert 'ejecución del proyecto.' in result
    assert result.endswith('De mi consideración:\nCuerpo intacto.')
    for replies in [[valid, valid.replace('proyecto', 'convenio')], [valid.replace('Apoyo', 'Solicitud')]*2]:
        assert recover_incomplete_subject(text, image, lines, tmp_path, settings, Mock(side_effect=replies)) == text


def test_fecha_requiere_dos_lecturas_iguales_y_dia_valido(tmp_path):
    image=Image.new('RGB',(1400,1800),'white');lines=[row('Otra Ciudad, 165 de agosto de 2075',200)]
    original='Otra Ciudad, 165 de agosto de 2075\nCuerpo sin cambios.'
    for replies,expected in [(['Otra Ciudad, 15 de agosto de 2025']*2,True),
                              (['Otra Ciudad, 15 de agosto de 2025','Otra Ciudad, 15 de agosto de 2075'],False),
                              (['Otra Ciudad, 165 de agosto de 2025']*2,False)]:
        result,_,_=refine_anchors(original,image,lines,tmp_path,Settings(api_token='x'*40),Mock(side_effect=replies))
        assert ('15 de agosto de 2025' in result)==expected
        assert result.endswith('Cuerpo sin cambios.')


def test_ciudad_con_abreviatura_distrital_no_se_recorta_ni_se_acepta_sin_ciudad(tmp_path):
    complete='Villa Nueva, D.M., 14 de octubre de 2029'
    incomplete=', D.M., 14 de octubre de 2029'
    image=Image.new('RGB',(1400,1800),'white')
    config=Settings(api_token='x'*40)
    for observed in [complete,incomplete]:
        result,_,_=refine_anchors(observed+'\nCuerpo intacto.',image,[row(observed,200)],tmp_path,config,Mock(return_value=complete))
        assert result==complete+'\nCuerpo intacto.'
    result,_,notes=refine_anchors(complete+'\nCuerpo intacto.',image,[row(complete,200)],tmp_path,config,Mock(return_value=incomplete))
    assert result==complete+'\nCuerpo intacto.' and notes


def test_no_inventa_identificador_ante_discrepancia_de_glifos(tmp_path):
    original='OFICIO No ABCÇ-2028-031-OF\nTexto del cuerpo.'
    engine=Mock(side_effect=['OFICIO No ABCC-2028-031-OF','OFICIO No ABCÇ-2028-031-OF'])
    result,_,notes=refine_anchors(original,Image.new('RGB',(1400,1800),'white'),
        [row('OFICIO No ABCÇ-2028-031-OF',200)],tmp_path,Settings(api_token='x'*40),engine)
    assert result==original
    assert any('identificador' in note for note in notes)


def test_dos_escalados_iguales_no_confirman_codigo_si_la_iluminacion_discrepa(tmp_path):
    original='OFICIO No ABCD1-426-2029\nTexto del cuerpo.'
    lines=[row('OFICIO No ABCD1-426-2029',200)]
    engine=Mock(side_effect=['OFICIO No ABCD1-426-2029']*2+['OFICIO No ABCDI-425-2029'])
    result,_,notes=refine_anchors(original,Image.new('RGB',(1400,1800),'white'),lines,tmp_path,Settings(api_token='x'*40),engine)
    assert result==original
    assert any('Hay discrepancias ópticas' in note for note in notes)


def test_codigo_solo_se_actualiza_si_tres_lecturas_opticas_coinciden(tmp_path):
    original='OFICIO No ABCD1-426-2029\nTexto del cuerpo.'
    engine=Mock(return_value='OFICIO No ABCDI-425-2029')
    result,_,notes=refine_anchors(original,Image.new('RGB',(1400,1800),'white'),[row(original.splitlines()[0],200)],tmp_path,Settings(api_token='x'*40),engine)
    assert result=='OFICIO No ABCDI-425-2029\nTexto del cuerpo.'
    assert not notes and engine.call_count==3


def test_recupera_palabra_valida_de_la_primera_pasada_sin_sugerencias(tmp_path):
    image=Image.new('RGB',(1400,1800),'white');lines=[row('Confirmamos su presencia durante la sesión.',400)]
    lines[0]['words'][2]['conf']=79
    text='Confirmamos su presencla durante la sesión.'
    result,count=retain_reliable_words(text,image,lines,tmp_path,Settings(api_token='x'*40),Mock(),
        known=lambda word:word in {'presencia'})
    assert result=='Confirmamos su presencia durante la sesión.' and count==1


def test_no_cambia_dos_palabras_validas_ni_nombres_desconocidos(tmp_path):
    image=Image.new('RGB',(1400,1800),'white');lines=[row('Casa Nombre Apellido durante la sesión.',400)]
    text='Cosa Nombrx Apellidx durante la sesión.'
    result,count=retain_reliable_words(text,image,lines,tmp_path,Settings(api_token='x'*40),Mock(),
        known=lambda word:word in {'casa','cosa'})
    assert result==text and count==0


def test_cifra_solo_se_recupera_con_dos_lecturas_del_recorte(tmp_path):
    lines=[row('Actividad durante el año 2028 para todos.',400)]
    text='Actividad durante el año 2078 para todos.'
    for replies,changed in [(['2028','2028'],True),(['2028','2078'],False)]:
        result,count=retain_reliable_words(text,Image.new('RGB',(1400,1800),'white'),lines,tmp_path,
            Settings(api_token='x'*40),Mock(side_effect=replies),known=lambda _:False)
        assert (count==1)==changed
        assert ('2028' in result)==changed


def test_firma_no_legible_genera_aviso_sin_completar_nombre(tmp_path):
    name=row('Ig. Noma Apellidq',1250);name['words'][0]['conf']=20
    lines=[row('Atentamente,',1180),name,row('PRESIDENTA DE LA JUNTA',1290)]
    text='Atentamente,\nIg. Noma Apellidq\nPRESIDENTA DE LA JUNTA'
    result,notes=check_signature(text,Image.new('RGB',(1400,1800),'white'),lines,tmp_path,
        Settings(api_token='x'*40),Mock(side_effect=['Ing. Noma Apellidq','Ig. Noma Apellidq']))
    assert result==text and any('firmante' in note for note in notes)


def test_ruido_inicial_se_retira_sin_borrar_titulo_legitimo():
    lines=[row('X',40),row('Ciudad, 8 de julio de 2028',200),row('OFICIO No ABC-2028-001',240)]
    text='X\n| hf BR tm\nCiudad, 8 de julio de 2028\nOFICIO No ABC-2028-001\nCuerpo.'
    clean=exclude_decorative_prefix(text,lines,(1400,1800),known=lambda _:False)
    assert clean.startswith('Ciudad, 8 de julio de 2028') and clean.endswith('Cuerpo.')
    title=text.replace('X\n| hf BR tm','INFORME')
    assert exclude_decorative_prefix(title,lines,(1400,1800),known=lambda _:False)==title

def test_fecha_sin_localidad_amplia_recorte_y_exige_coincidencia(tmp_path):
    image = Image.new('RGB', (1400, 1800), 'white')
    lines = [row('19 de octubre del 2026', 200)]
    original = '19 de octubre del 2026\nCuerpo intacto.'
    for replies, expected in [(['Villa Nueva, 19 de octubre del 2026'] * 2, True),
                              (['Villa Nueva, 19 de octubre del 2026', 'Otra Ciudad, 19 de octubre del 2026'], False),
                              (['LOGOTIPO MUNICIPIO 19 de octubre del 2026'] * 2, False)]:
        engine = Mock(side_effect=replies)
        result, _, _ = refine_anchors(original, image, lines, tmp_path, Settings(api_token='x'*40), engine)
        assert result.startswith('Villa Nueva,') == expected
        assert result.endswith('Cuerpo intacto.')
        crop = Image.open(engine.call_args_list[0].args[0])
        assert crop.width > 100

def test_identificador_omitido_se_recupera_solo_con_tres_lecturas(tmp_path):
    from app.optical_consistency import recover_missing_identifier
    original = 'Villa Nueva, 8 de septiembre del 2029\nDestinatario intacto.'
    lines = [row(original.splitlines()[0], 250)]
    identifier = 'OFICIO N° ABC-298-2029'
    for replies, recovered, warning in [([identifier]*3, True, False),
                                         ([identifier, identifier, 'OFICIO N° ABC-299-2029'], False, True),
                                         (['', '', ''], False, False),
                                         ([identifier, '', identifier], False, True)]:
        engine = Mock(side_effect=replies)
        result, notes = recover_missing_identifier(original, Image.new('RGB', (1400,1800), 'white'), lines, tmp_path, Settings(api_token='x'*40), engine)
        assert result.startswith(identifier) == recovered
        assert bool(notes) == warning
        assert result.endswith('Destinatario intacto.')
        assert engine.call_count == 3


def test_identificador_existente_no_genera_otra_relectura(tmp_path):
    from app.optical_consistency import recover_missing_identifier
    text = 'OFICIO N° ABC-298-2029\nVilla Nueva, 8 de septiembre del 2029'
    engine = Mock()
    assert recover_missing_identifier(text, Image.new('RGB',(1400,1800)), [], tmp_path, Settings(api_token='x'*40), engine) == (text, [])
    engine.assert_not_called()

def test_cabecera_sin_fecha_ni_codigo_se_busca_sin_anclas_mutuas(tmp_path):
    from app.optical_consistency import recover_missing_header
    original = 'de octubre del\n\nASUNTO: Solicitud de equipos.\nDe mi consideraci\u00f3n:\nTexto intacto.'
    lines = [row('ASUNTO: Solicitud de equipos.', 500)]
    candidate = 'OFICIO N\u00b0 ABCD-872-2029\nVilla Nueva, 12 de octubre del 2029'
    engine = Mock(return_value=candidate)
    result, notes = recover_missing_header(original, Image.new('RGB',(1400,1800),'white'), lines, tmp_path, Settings(api_token='x'*40), engine)
    assert result.startswith(candidate)
    assert result.endswith('Texto intacto.')
    assert engine.call_count == 3 and not notes


def test_cabecera_discrepante_no_se_inventa_y_carta_sin_numero_no_se_penaliza(tmp_path):
    from app.optical_consistency import recover_missing_header
    original = 'ASUNTO: Solicitud.\nDe mi consideraci\u00f3n:\nTexto intacto.'
    lines = [row('ASUNTO: Solicitud.',500)]
    config = Settings(api_token='x'*40)
    image = Image.new('RGB',(1400,1800),'white')
    a = 'OFICIO N\u00b0 ABCD-872-2029\nVilla Nueva, 12 de octubre del 2029'
    b = a.replace('872','873')
    result, notes = recover_missing_header(original,image,lines,tmp_path,config,Mock(side_effect=[a,b,a,a,b,a]))
    assert result == original and notes
    result, notes = recover_missing_header(original,image,lines,tmp_path,config,Mock(return_value=''))
    assert result == original and not notes


def test_cabecera_recuperada_elimina_solo_fragmentos_redundantes():
    from app.optical_consistency import merge_recovered_header
    original = 'ABCD 7\nde octubre del\nDestinataria intacta\nASUNTO: Pedido.\nde octubre del\nTexto intacto.'
    result = merge_recovered_header(original, 'OFICIO N* ABCDE-872-2029', 'Villa Nueva, 12 de octubre del 2029')
    assert result.startswith('OFICIO N\u00b0 ABCDE-872-2029\nVilla Nueva, 12 de octubre del 2029')
    assert '\nABCD 7\n' not in result
    assert result.endswith('Destinataria intacta\nASUNTO: Pedido.\nde octubre del\nTexto intacto.')
