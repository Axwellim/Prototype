from revisar_lenguaje import evaluate


def test_vocabulario_institucional_no_genera_falsas_alarmas():
    result = evaluate([{'numero': 1, 'texto': 'Se solicita humectación con volquetas y compactador para mejorar la transitabilidad vehicular.'}])[0]
    assert result['motivos'] == []
    assert result['palabras_sospechosas'] == 0


def test_fragmento_incluye_palabra_sospechosa_al_final_de_parrafo_largo():
    result = evaluate([{'numero': 2, 'texto': 'La comunidad solicita apoyo. ' * 50 + ' Agradecemos su cónsideración.'}])[0]
    assert result['indicios_claros'] == 1
    assert result['palabras_sospechosas'] == 1
    assert result['fragmentos'][0]['palabras'] == ['cónsideración']
    assert 'cónsideración' in result['fragmentos'][0]['contexto']
    assert len(result['fragmentos'][0]['contexto']) < 350


def test_contactos_siglas_y_nombres_no_se_proponen_como_correcciones():
    result = evaluate([{'numero': 1, 'texto': 'GAD XQZ PERSONA Ejemplificativa persona@ejemplo.invalid https://ejemplo.invalid gobiernoparroquialruralimantag'}])[0]
    assert result['fragmentos'] == []


def test_palabras_incompletas_se_detallan_sin_inventar_su_correccion():
    result = evaluate([{'numero': 1, 'texto': 'La rroquia solicita apoyo para sus tunciones.'}])[0]
    assert result['motivos'] == ['palabras_sospechosas']
    words = {word for fragment in result['fragmentos'] for word in fragment['palabras']}
    assert words == {'rroquia', 'tunciones'}


def test_palabra_valida_en_contexto_incorrecto_y_tilde_con_mayuscula():
    result = evaluate([{'numero': 1, 'texto': 'El cumplimiento de log componentes. Parroquía y comunidad.'}])[0]
    words = {word for fragment in result['fragmentos'] for word in fragment['palabras']}
    assert words == {'log', 'Parroquía'}
    assert result['indicios_claros'] == 2


def test_asunto_y_cuerpo_truncados_se_distinguen_de_errores_lexicos():
    for text in ['ASUNTO: Solicitud de apoyo para la ejecución del\n\nDe mi consideración:\nTexto.',
                 'La colaboración en beneficio de\n\nAtentamente,\nNombre Apellido']:
        assert 'bloque_incompleto' in evaluate([{'numero': 1, 'texto': text}])[0]['motivos']


def test_no_marca_asunto_multilinea_completo_ni_termino_tecnico_log():
    text = 'ASUNTO: Solicitud para la ejecución del\nproyecto.\nDe mi consideración:\nEl log contiene registros.\nAtentamente,\nNombre Apellido'
    result = evaluate([{'numero': 1, 'texto': text}])[0]
    assert 'bloque_incompleto' not in result['motivos']
    assert 'log' not in {word for f in result['fragmentos'] for word in f['palabras']}


def test_codigo_alfabetico_con_digito_confundible_no_se_corrige_por_diccionario():
    result = evaluate([{'numero': 1, 'texto': 'OFICIO N° ABCD1-428-2029'}])[0]
    assert 'identificador_ambiguo' in result['motivos']
    assert result['fragmentos'] == []


def test_cierre_ocr_deteriorado_no_oculta_ruido_de_rubrica():
    text='Solicitud de materiales para la comunidad.\nAtentamento;\nAS Ve A Y A y 102 ng. Rosa Castillo\nPRESIDENTA DEL GAD'
    assert 'firma_con_ruido' in evaluate([{'numero':2,'texto':text}])[0]['motivos']
    clean='Solicitud de materiales para la comunidad.\nAtentamente,\nIng. A. B. C. Castillo\nPRESIDENTA DEL GAD'
    assert 'firma_con_ruido' not in evaluate([{'numero':2,'texto':clean}])[0]['motivos']


def test_contacto_sin_arroba_pie_danado_y_glifos_repetidos_no_dependen_del_diccionario():
    text='Email personaOorganizacion.org\nAsistencia técnica. E\nAportes comunitarios. E\nServicios rurales. E\nión 2028-2021 O O localidadOcorreo EJ Gad Parroquíd $8) 2570 130-2570105 E> sitio com'
    reasons=evaluate([{'numero':4,'texto':text}])[0]['motivos']
    assert {'contacto_deteriorado','pie_grafico_deteriorado','glifos_marginales'} <= set(reasons)
    clean='Email persona@organizacion.org\nCódigo E\nAnexo A\nEstos datos corresponden al período 2028-2032.'
    reasons=evaluate([{'numero':4,'texto':clean}])[0]['motivos']
    assert not {'contacto_deteriorado','pie_grafico_deteriorado','glifos_marginales'} & set(reasons)


def test_anomalias_cortas_se_evalúan_por_contexto_sin_borrar_palabras_validas():
    cases=[('El siguiente orden del dí\n1. Registro de participantes.','lista_incompleta'),
           ('Palabras de bienvenida. ua pp Presentación de la actividad.','fragmento_corto_deteriorado'),
           ('Manifestaciones que cong n a las comunidades.','fragmento_corto_deteriorado'),
           ('Se invita a participar en la celebración. ES\n\nSeguros de contar con usted.','residuo_grafico'),
           ('Consideración y estima.\n\nWaw.ejemplo > Festival de la ciudad SELLOS GRAFICOS\nY','pie_grafico_deteriorado')]
    for text,reason in cases:
        assert reason in evaluate([{'numero':1,'texto':text}])[0]['motivos']
    clean='Le dí una copia del programa. El documento ES válido. Referencia pp. 12-14.\nOrden del día:\n1. Registro de participantes.\nAnexo: www.ejemplo.gob.ec > programa de actividades'
    reasons=evaluate([{'numero':1,'texto':clean}])[0]['motivos']
    assert not {'lista_incompleta','fragmento_corto_deteriorado','residuo_grafico','pie_grafico_deteriorado'} & set(reasons)


def test_asunto_cortado_sin_saludo_y_contacto_hora_firma_danados():
    text='ASUNTO: Seguimiento de\n\nA nombre de la institución.\nA las 11100 am.\ncon Atentamente,\npersonaejemploQqmail.com'
    reasons=evaluate([{'numero':1,'texto':text}])[0]['motivos']
    assert {'bloque_incompleto','hora_deteriorada','firma_con_ruido','contacto_deteriorado'} <= set(reasons)


def test_hora_y_contacto_validos_no_se_confunden_con_errores():
    text='ASUNTO: Seguimiento de\nactividades.\n\nDe nuestra consideración:\nA las 11h00 am.\nMuy Atentamente,\npersona@gmail.com'
    reasons=evaluate([{'numero':1,'texto':text}])[0]['motivos']
    assert not {'bloque_incompleto','hora_deteriorada','firma_con_ruido','contacto_deteriorado'} & set(reasons)


def test_determinante_corto_erroneo_no_escapa_por_ser_palabra_valida():
    result=evaluate([{'numero':1,'texto':'La reunión con tas instituciones participantes.'}])[0]
    assert result['indicios_claros']==1
    assert result['fragmentos'][0]['palabras']==['tas']


def test_despedida_normal_no_arrastra_palabras_del_parrafo_anterior():
    for text in ['estima.\n\nAtentamente,\nNombre Apellido','Muy Atentamente,\nNombre Apellido']:
        assert 'firma_con_ruido' not in evaluate([{'numero':1,'texto':text}])[0]['motivos']


def test_bloques_incompletos_no_se_diluyen_en_un_cuerpo_legible():
    text='ngeniera\nPersona Apellido\nPRESIDENTA DEL GAD PARROQU\nPresente.\nDe mi consideración.\n'+'La comunidad solicita apoyo para realizar actividades. '*30+'\nAtentamente;\nme Aa\n'
    result=evaluate([{'numero':1,'texto':text}])[0]
    assert {'palabras_sospechosas','bloque_incompleto','firma_incompleta','fecha_no_detectada'} <= set(result['motivos'])
    assert any('ngeniera' in f['palabras'] for f in result['fragmentos'])


def test_nombres_propios_siglas_y_firma_corta_valida_no_se_completan():
    text='Ingeniera\nPersona Apellido\nDIRECTORA DE CHOICE HUMANITARIAN ECUADOR\nPresente.\nDe mi consideración.\nCuerpo.\nAtentamente;\nAna Paz'
    result=evaluate([{'numero':1,'texto':text}])[0]
    assert not {'bloque_incompleto','firma_incompleta'} & set(result['motivos'])
