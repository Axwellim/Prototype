from app.ocr_noise import exclude_ocr_noise
from test_signatures import line


def test_noise_prefix_is_generic_and_preserves_recipient():
    for noise in ['a e A\n\nns','p r A\n\nzz','x y P\n\nrr']:
        assert exclude_ocr_noise(noise+'\n\nIngeniero\nNombre Apellido\n')=='Ingeniero\nNombre Apellido\n'


def test_interior_graphical_fragment_requires_low_confidence_and_isolation():
    text='Texto válido.\n\nzz\n\nContinúa el documento.\n'
    assert 'zz' not in exclude_ocr_noise(text,[line('zz',50,200,confidence=20)])
    assert exclude_ocr_noise(text)==text
    assert exclude_ocr_noise(text,[line('zz',50,200,confidence=95)])==text
    inline='Texto válido\nzz\nque continúa.'
    assert exclude_ocr_noise(inline,[line('zz',50,200,confidence=20)])==inline


def test_preserves_acronyms_names_numbers_contacts_and_list_markers():
    for value in ['GAD','SRA','ICCA','IV','Sr.','CI.','2700.00','0990667817','a)','b)','•','Ng','Quito','Ana','persona@gmail.com','https://example.org']:
        text='Texto anterior.\n\n'+value+'\n\nTexto posterior.'
        assert exclude_ocr_noise(text,[line(value,50,200,confidence=10)])==text


def test_does_not_treat_unfamiliar_words_or_prose_as_graphical_noise():
    for text in ['a e A\nns\nTexto con significado desconocido.', 'Kichwa\nPiñán\nVinueza', 'Solicitamos su presencia en la reunión.']:
        assert exclude_ocr_noise(text)==text
