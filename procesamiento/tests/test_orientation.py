from unittest.mock import patch

import pymupdf
import pytest
from PIL import Image

from app.config import load_settings
from app.extraction import extract_document
from app.normalization import normalize_pdf
from app.ocr import recognize, correct_page_orientation, sideways_word_geometry


def test_vertical_word_boxes_trigger_check_even_with_high_confidence():
    from test_layout import HEADER
    vertical = HEADER + ''.join(f'5\t1\t1\t1\t1\t{i+1}\t{100+i*30}\t100\t15\t90\t96\tpalabra\n' for i in range(8))
    horizontal = vertical.replace('\t15\t90\t', '\t90\t15\t')
    assert sideways_word_geometry(vertical)
    assert not sideways_word_geometry(horizontal)
    assert not sideways_word_geometry(HEADER)


def test_inconclusive_first_probe_uses_bounded_second_probe(tmp_path):
    from test_layout import HEADER
    def raw(conf,count):
        return HEADER+''.join(f'5\t1\t1\t1\t1\t{i+1}\t10\t10\t60\t15\t{conf}\tpalabra\n' for i in range(count))
    calls=[]
    def engine(path,settings,**kwargs):
        if kwargs.get('osd'):
            return 'Rotate: 0\nOrientation confidence: 0'
        calls.append(path.name)
        if path.name=='orientacion-refinada-270.png':
            return raw(95,20)
        return raw(55,12)
    settings=load_settings().model_copy(update={'api_token':'x'*40})
    source=tmp_path/'source.png'
    image=Image.new('RGB',(600,800),'white');image.save(source)
    with patch('app.ocr.tesseract',side_effect=engine):
        corrected,rotation,notes=correct_page_orientation(image,source,settings)
    assert rotation==270 and corrected.size==(800,600)
    assert len(calls)==8 and any('Segunda prueba' in note for note in notes)


def test_automatic_sideways_page_preserves_sentence_order(tmp_path):
    settings = load_settings().model_copy(update={'api_token': 'x' * 40, 'ocr_mode': 'automatico'})
    original = text_image().rotate(-90, expand=True)
    before = original.tobytes()
    variants, _ = recognize(original, settings, tmp_path)
    assert 'Oficio 001-2026-GADPRI' in variants[0].texto
    assert 'Invitación a reunión institucional' in variants[0].texto
    assert variants[0].rotacion_aplicada == 270
    assert original.tobytes() == before
from test_ocr import text_image, image_bytes


@pytest.mark.parametrize('turn', [0, 90, 180, 270])
def test_real_fallback_reads_all_quarter_turns_without_forcing_portrait(turn, tmp_path):
    settings = load_settings().model_copy(update={'api_token': 'x' * 40, 'ocr_mode': 'original', 'osd_min_confidence': 999})
    original = text_image().rotate(turn, expand=True)
    before = original.tobytes()
    source = tmp_path / 'source.png'
    original.save(source)
    corrected, rotation, notes = correct_page_orientation(original, source, settings)
    variants, _ = recognize(corrected, settings.model_copy(update={'correct_orientation': False}), tmp_path)
    assert 'IMANTAG' in variants[0].texto.upper()
    assert 'institucional' in variants[0].texto.lower()
    assert rotation == turn
    assert original.tobytes() == before
    assert any('comparativa' in note for note in notes)


def test_mixed_pdf_corrects_each_page_and_keeps_original(tmp_path):
    source, target = tmp_path / 'mixed.pdf', tmp_path / 'normalized.pdf'
    turns = [0, 90, 180, 270]
    with pymupdf.open() as document:
        for turn in turns:
            image = text_image().rotate(turn, expand=True)
            page = document.new_page(width=image.width * .3, height=image.height * .3)
            page.insert_image(page.rect, stream=image_bytes(image))
        document.save(source, deflate=True)
    before = source.read_bytes()
    settings = load_settings().model_copy(update={'api_token': 'x' * 40, 'input_mime': 'application/pdf', 'ocr_mode': 'original', 'render_dpi': 200})
    result = extract_document(source, settings)
    assert len(result.paginas) == 4
    for page, turn in zip(result.paginas, turns):
        assert 'IMANTAG' in page.texto.upper()
        assert page.variantes_ocr[0].rotacion_aplicada in (0, turn)
    normalize_pdf(source, target, settings, 4, result.paginas)
    assert source.read_bytes() == before
    with pymupdf.open(target) as document:
        assert [page.rotation for page in document] == [page.variantes_ocr[0].rotacion_aplicada for page in result.paginas]
        assert all(page.get_images() for page in document)


def test_blank_or_inconclusive_page_is_not_rotated(tmp_path):
    settings = load_settings().model_copy(update={'api_token': 'x' * 40, 'ocr_mode': 'original'})
    with patch('app.ocr.tesseract', return_value=''):
        variants, notes = recognize(Image.new('RGB', (700, 1000), 'white'), settings, tmp_path)
    assert variants[0].rotacion_aplicada == 0
    assert any('no concluyente' in note for note in notes)


def test_legible_ocr_does_not_call_orientation_detection(tmp_path):
    settings = load_settings().model_copy(update={'api_token': 'x' * 40, 'ocr_mode': 'automatico'})
    with patch('app.ocr.correct_page_orientation', side_effect=AssertionError('No debe comprobar giros')):
        variants, _ = recognize(text_image(), settings, tmp_path)
    assert 'IMANTAG' in variants[0].texto.upper()
    assert variants[0].rotacion_aplicada == 0
