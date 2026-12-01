from PIL import Image
from app.config import load_settings
from app.structured_letter import recover_structured_letter
from app.structured_letter import refine_repeated_glyphs
from test_signatures import line
from test_layout import HEADER


def config():
    return load_settings().model_copy(update={'api_token':'x'*40,'refinement_tessdata_dir':''})


def table(rows):
    result=HEADER
    for index,row in enumerate(rows):
        for number,word in enumerate(row['words']):
            result+=f'5\t1\t1\t1\t{index+1}\t{number+1}\t{word["x"]}\t{word["y"]}\t{word["w"]}\t{word["h"]}\t{word["conf"]}\t{word["text"]}\n'
    return result


def sample():
    return [line('OFICIO N”* ABC-1-2024',300,200),line('Ciudad, 02 de abril del 2024',300,250),
            line('Ing. Ernesto Araque',100,350),line('De mi consideración:',100,500),
            line('Antecedente:',100,650),line('Existe disponibilidad presupuestaria para un proyecto por 2700.00 dólares.',100,750)]


def test_unrelated_layout_does_not_trigger_regional_ocr(tmp_path):
    def unexpected(*a,**k):raise AssertionError('No ejecutar OCR sin apartados identificados')
    assert recover_structured_letter(Image.new('RGB',(1200,1600),'white'),[line('Un texto común.',100,200)],tmp_path,config(),unexpected) is None


def test_high_confidence_recipient_is_kept_when_regional_reading_degrades_it(tmp_path):
    previous=sample()
    local=[line(row['text'].replace('Ernesto','Emesto'),row['x']-80,row['y']-188) for row in previous]
    result=recover_structured_letter(Image.new('RGB',(1200,1600),'white'),previous,tmp_path,config(),lambda *a,**k:table(local))
    assert result and 'Ing. Ernesto Araque' in result and 'Emesto' not in result
    assert '2700.00' in result


def test_budget_or_identifier_lost_in_new_reading_rejects_it(tmp_path):
    previous=sample()
    local=[line(row['text'].replace('2700.00','270.00'),row['x'],row['y']) for row in previous]
    assert recover_structured_letter(Image.new('RGB',(1200,1600),'white'),previous,tmp_path,config(),lambda *a,**k:table(local)) is None
    local=[line(row['text'].replace('ABC-1-2024','ABC-2-2024'),row['x'],row['y']) for row in previous]
    assert recover_structured_letter(Image.new('RGB',(1200,1600),'white'),previous,tmp_path,config(),lambda *a,**k:table(local)) is None
    previous=[line(row['text'].replace('2700.00','100.00'),row['x'],row['y']) for row in previous]
    local=[line(row['text'].replace('100.00','10.00'),row['x'],row['y']) for row in previous]
    assert recover_structured_letter(Image.new('RGB',(1200,1600),'white'),previous,tmp_path,config(),lambda *a,**k:table(local)) is None


def test_no_content_recovered_keeps_previous_reading(tmp_path):
    assert recover_structured_letter(Image.new('RGB',(1200,1600),'white'),sample(),tmp_path,config(),lambda *a,**k:HEADER) is None


def test_repeated_term_repairs_only_after_optical_confirmation(tmp_path):
    rows=[line('Gobierno',100,100),line('gobiemo',100,150,confidence=85)]
    result=refine_repeated_glyphs(Image.new('RGB',(1200,1600),'white'),rows,tmp_path,config(),lambda *a,**k:'gobierno')
    assert result[-1]['text']=='gobierno'
    rows=[line('Gobierno',100,100),line('gobiemo',100,150,confidence=85)]
    result=refine_repeated_glyphs(Image.new('RGB',(1200,1600),'white'),rows,tmp_path,config(),lambda *a,**k:'gobiemo')
    assert result[-1]['text']=='gobiemo'


def test_repeated_term_does_not_rewrite_names_or_guess_unseen_words(tmp_path):
    rows=[line('Gobierno',100,100),line('Gobiemo',100,150,confidence=85),line('terrnino',100,200,confidence=85)]
    def unexpected(*a,**k):raise AssertionError('No usar diccionarios ni reescribir nombres')
    assert refine_repeated_glyphs(Image.new('RGB',(1200,1600),'white'),rows,tmp_path,config(),unexpected)==rows
