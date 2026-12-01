from PIL import Image
from app.clause_document import read_clause_document, render_clause_lines, split_signer_columns, auxiliary_footer
from test_signatures import line
from test_layout import HEADER
from app.config import load_settings
from app.clause_document import preserve_contact_reading


def test_reflow_keeps_sections_lists_and_contact_details():
    rows = [line('1. CLÁUSULA PRIMERA: OBJETO',100,200),
            line('Se acuerda prestar apoyo',100,240), line('para la producción local.',100,270),
            line('- Primer recurso para',100,330), line('la comunidad.',100,360),
            line('- Segundo recurso.',100,390), line('2. CLÁUSULA SEGUNDA: CONTACTOS',100,450),
            line('Email: persona(Oexample.org',100,490), line('Teléfono: 0123456789',100,520)]
    result=render_clause_lines(rows)
    assert 'Se acuerda prestar apoyo para la producción local.' in result
    assert '- Primer recurso para la comunidad.\n- Segundo recurso.' in result
    assert 'Email: persona@example.org\nTeléfono: 0123456789' in result
    assert '\n\n2. CLÁUSULA SEGUNDA: CONTACTOS\n\n' in result


def test_footer_is_not_confused_with_body_email_or_phone():
    assert auxiliary_footer(line('Administración 2023 - 2027',10,1450),1600)
    assert auxiliary_footer(line('correoOyahoo.es Gad Parroquial 2570130-2570105 mnr.local.com/',10,1450),1600)
    assert not auxiliary_footer(line('Email: gobiernoparroquial@example.com',100,1450),1600)
    assert not auxiliary_footer(line('Teléfono: 062570130',100,1450),1600)
    assert not auxiliary_footer(line('Administración 2023 - 2027',10,450),1600)
    assert auxiliary_footer(line('2023 - 2027 Imantag Gad Parroquial 250130-250105',10,1450),1600)


def test_signers_are_read_by_column_and_unknown_layout_stays_intact():
    rows = [line('10. CLÁUSULA DÉCIMA: ACEPTACIÓN',100,200)]
    for left,right,y in [('Por la primera institución','Por la segunda institución',800),
                         ('Ing. Ana Pérez','Dra. Rosa Gómez',840),('Presidenta del GAD','Directora representante',880)]:
        a,b=line(left,100,y),line(right,800,y)
        rows.append(dict(a,text=left+' '+right,words=a['words']+b['words']))
    result,changed=split_signer_columns(rows,1400)
    assert changed
    assert result[-2]['text']=='Por la primera institución\nIng. Ana Pérez\nPresidenta del GAD'
    assert result[-1]['text']=='Por la segunda institución\nDra. Rosa Gómez\nDirectora representante'
    assert split_signer_columns(rows[:1],1400)==(rows[:1],False)


def test_unrecognized_or_incomplete_regional_read_preserves_full_reading(tmp_path):
    image=Image.new('RGB',(1200,1600),'white')
    settings=load_settings().model_copy(update={'api_token':'x'*40})
    def unexpected(*a,**k): raise AssertionError('No releer páginas ajenas a cláusulas')
    assert read_clause_document(image,[line('Carta normal',100,300)],tmp_path,settings,unexpected) is None
    rows=[line('1. CLÁUSULA PRIMERA: OBJETO',100,300),line('Contenido de la cláusula.',100,350)]
    assert read_clause_document(image,rows,tmp_path,settings,lambda *a,**k:HEADER) is None


def test_title_reflows_without_changing_words_or_merging_clause():
    rows=[line('CONVENIO DE COOPERACIÓN',100,200),line('PARA LA PRODUCCIÓN LOCAL',100,230),
          line('1. CLÁUSULA PRIMERA: OBJETO',100,300)]
    result=render_clause_lines(rows)
    assert result=='CONVENIO DE COOPERACIÓN PARA LA PRODUCCIÓN LOCAL\n\n1. CLÁUSULA PRIMERA: OBJETO\n'


def test_email_previous_optical_reading_is_preserved_only_on_same_row():
    previous=[line('Email persona(Oexample.org',100,1000)]
    new=[line('Email personaOexample.org',100,1002)]
    assert preserve_contact_reading(new,previous)[0]['text']=='Email persona@example.org'
    other=[line('Email otraOexample.org',100,1002)]
    assert preserve_contact_reading(other,previous)==other
    far=[line('Email personaOexample.org',100,1200)]
    assert preserve_contact_reading(far,previous)==far


def test_acceptance_prose_is_not_treated_as_contact_label():
    rows=[line('10. CLÁUSULA DÉCIMA: ACEPTACIÓN',100,200),
          line('Para constancia firman las partes',100,240),line('en dos ejemplares de igual tenor.',100,270)]
    assert 'Para constancia firman las partes en dos ejemplares de igual tenor.' in render_clause_lines(rows)


def test_paragraph_before_first_clause_is_included_in_crop(tmp_path):
    rows=[line('Continuación importante del acuerdo comercial entre varias instituciones.',100,220),
          line('3. CLÁUSULA TERCERA: OBJETO',100,400)]
    settings=load_settings().model_copy(update={'api_token':'x'*40})
    def recognize(path,*a,**k):
        with Image.open(path) as cropped:
            assert cropped.height >= 1600-220
        return HEADER
    assert read_clause_document(Image.new('RGB',(1200,1600),'white'),rows,tmp_path,settings,recognize) is None
