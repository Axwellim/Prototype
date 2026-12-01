from app.stationery import exclude_conagopare_header


def test_logo_noise_is_removed_and_date_code_body_and_signer_are_preserved():
    body='Quito, D.M., 01 de mayo de 2024\nOficio No. 249-24-PC-P-CONAGOPARE\nTexto del CONAGOPARE.\nIng. Persona\nPRESIDENTE NACIONAL\nCONAGOPARE\n'
    for prefix in ['conagopare\n%\nNacional\n\n','y Conagopare <<\n','A A\n\nconagopare\n\n','conagopare\n”\nNacional\n<\nZa\n\n']:
        assert exclude_conagopare_header(prefix+body)==body
    assert exclude_conagopare_header(body)==body


def test_body_mentions_uppercase_signature_and_short_recipient_titles_are_preserved():
    for text in ['Ing. Persona\nPRESIDENTE NACIONAL\nCONAGOPARE\n',
                 'Texto introductorio\nconagopare\nNacional\n',
                 'La entidad conagopare participa.\n']:
        assert exclude_conagopare_header(text)==text
    assert exclude_conagopare_header('conagopare\n%\nNacional\nDr.\nPersona Apellido')=='Dr.\nPersona Apellido'
    assert exclude_conagopare_header('conagopare\nNacional\n2024\nTexto')=='2024\nTexto'
