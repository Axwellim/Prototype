from unittest.mock import patch

import numpy as np
from PIL import Image, ImageDraw, ImageFilter

from app.capture_quality import CaptureThresholds, capture_warnings
from app.config import Settings
from app.ocr import recognize


def page():
    image = Image.new('RGB', (1000, 1200), 'white')
    draw = ImageDraw.Draw(image)
    # Trazos de tamaño controlado, independientes de fuentes instaladas.
    for y in range(100, 1000, 50):
        for x in range(100, 850, 30):
            draw.rectangle((x, y, x + 3, y + 15), fill='black')
            draw.rectangle((x, y + 12, x + 12, y + 15), fill='black')
    return image


def test_sharp_page_and_uniform_blank_have_no_capture_warnings():
    assert capture_warnings(page()) == []
    assert capture_warnings(Image.new('RGB', (1000, 1200), 'white')) == []


def test_blurred_page_warns_without_modifying_input():
    image = page().filter(ImageFilter.GaussianBlur(3))
    before = image.tobytes()
    assert any('desenfoque' in note for note in capture_warnings(image))
    assert image.tobytes() == before


def test_dark_image_and_uneven_lighting_have_specific_warnings():
    dark = Image.new('RGB', (1000, 1200), (40, 40, 40))
    assert any('oscura' in note for note in capture_warnings(dark))
    shadow = np.tile(np.linspace(60, 250, 1000, dtype=np.uint8), (1200, 1))
    notes = capture_warnings(Image.fromarray(shadow))
    assert any('sombras' in note for note in notes)
    assert not any('desenfoque' in note for note in notes)


def test_small_image_and_disabled_blur_threshold_are_safe():
    assert capture_warnings(Image.new('RGB', (1, 1), 'white')) == []
    assert not any('desenfoque' in note for note in capture_warnings(
        page().filter(ImageFilter.GaussianBlur(3)), CaptureThresholds(blur_variance=0)))


def test_warning_reaches_page_without_rewriting_text_or_original(tmp_path):
    from app.extraction import extract_document
    settings = Settings(api_token='x' * 40, ocr_mode='original', correct_orientation=False, input_mime='image/png')
    source = tmp_path / 'original.png'
    Image.new('RGB', (200, 200), (40, 40, 40)).save(source)
    before = source.read_bytes()
    with patch('app.ocr.tesseract', return_value='Lectura literal del documento') as engine:
        result = extract_document(source, settings)
    assert engine.call_count == 1
    assert result.paginas[0].texto == 'Lectura literal del documento'
    assert any('oscura' in note for note in result.paginas[0].observaciones)
    assert source.read_bytes() == before


def test_orientation_retry_preserves_capture_warning_once():
    image = Image.new('RGB', (200, 200), (40, 40, 40))
    settings = Settings(api_token='x' * 40, ocr_mode='original')
    with patch('app.ocr.tesseract', return_value='Lectura literal'), patch(
            'app.ocr.correct_page_orientation', return_value=(image, 90, ['Orientación corregida'])):
        variants, notes = recognize(image, settings)
    assert variants[0].rotacion_aplicada == 90
    assert variants[0].texto == 'Lectura literal'
    assert sum('oscura' in note for note in notes) == 1
    assert 'Orientación corregida' in notes


def document_photo(points, background='#444444'):
    image = Image.new('RGB', (1000, 1000), background)
    ImageDraw.Draw(image).polygon(points, fill='white')
    return image


def test_trapezoid_warns_without_cropping_or_changing_pixels():
    image = document_photo([(240, 100), (740, 160), (900, 880), (80, 880)])
    before = image.tobytes()
    assert any('perspectiva' in note for note in capture_warnings(image))
    assert image.size == (1000, 1000) and image.tobytes() == before


def test_rectangle_and_rotated_rectangle_do_not_imply_perspective():
    images = [document_photo([(180, 120), (820, 120), (820, 880), (180, 880)]),
              document_photo([(250, 100), (850, 250), (700, 850), (100, 700)])]
    assert all(not any('perspectiva' in note for note in capture_warnings(image)) for image in images)


def test_frames_graphics_and_partial_edges_are_not_treated_as_document():
    frame = Image.new('RGB', (1000, 1000), 'white')
    draw = ImageDraw.Draw(frame)
    draw.polygon([(240, 100), (740, 160), (900, 880), (80, 880)], outline='black', width=8)
    small = document_photo([(400, 300), (550, 330), (600, 600), (350, 600)])
    partial = document_photo([(0, 100), (740, 160), (900, 880), (0, 880)])
    blank = Image.new('RGB', (1000, 1000), 'white')
    assert all(not any('perspectiva' in note for note in capture_warnings(image))
               for image in [frame, small, partial, blank])


def test_multiple_large_documents_are_ambiguous():
    from app.capture_quality import document_outline
    image = Image.new('RGB', (1000, 1000), '#444444')
    draw = ImageDraw.Draw(image)
    draw.polygon([(40, 70), (460, 100), (450, 910), (40, 930)], fill='white')
    draw.polygon([(540, 100), (960, 70), (960, 930), (550, 910)], fill='white')
    assert document_outline(np.asarray(image.convert('L')), CaptureThresholds()) is None
    assert not any('perspectiva' in note for note in capture_warnings(image))


def test_perspective_warning_reaches_page_and_keeps_original(tmp_path):
    from app.extraction import extract_document
    source = tmp_path / 'perspectiva.png'
    document_photo([(240, 100), (740, 160), (900, 880), (80, 880)]).save(source)
    before = source.read_bytes()
    settings = Settings(api_token='x' * 40, input_mime='image/png',
                        ocr_mode='original', correct_orientation=False)
    with patch('app.ocr.tesseract', return_value='Transcripción literal'):
        result = extract_document(source, settings)
    assert result.paginas[0].texto == 'Transcripción literal'
    assert any('perspectiva' in note for note in result.paginas[0].observaciones)
    assert source.read_bytes() == before
