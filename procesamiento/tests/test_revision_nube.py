import sys
from pathlib import Path

import pymupdf
import pytest

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from seleccionar_paginas import seleccionar


def test_compacta_solo_paginas_elegidas_y_conserva_original(tmp_path):
    source = tmp_path / 'original.pdf'
    with pymupdf.open() as doc:
        for color in ((255, 0, 0), (0, 255, 0), (0, 0, 255)):
            pix = pymupdf.Pixmap(pymupdf.csRGB, (0, 0, 1200, 1600), False)
            pix.clear_with(0)
            pix.set_rect(pix.irect, color)
            page = doc.new_page()
            page.insert_image(page.rect, pixmap=pix)
        doc.save(source, deflate=False)
    original = source.read_bytes()
    result = seleccionar(str(source), [1, 3], 3, 200000)
    assert len(result) <= 200000 < len(original)
    assert source.read_bytes() == original
    with pymupdf.open(stream=result, filetype='pdf') as selected:
        assert len(selected) == 2
        first = selected[0].get_pixmap().pixel(50, 50)
        last = selected[1].get_pixmap().pixel(50, 50)
        assert first[0] > 240 and first[1] < 10
        assert last[2] > 240 and last[1] < 10
    with pytest.raises(ValueError, match='Selection too large'):
        seleccionar(str(source), [1], 3, 10)


def test_pdf_pequeno_conserva_texto_y_numeracion_de_seleccion(tmp_path):
    source = tmp_path / 'texto.pdf'
    with pymupdf.open() as doc:
        for number in range(1, 4):
            page = doc.new_page()
            page.insert_text((40, 60), f'Pagina original {number}')
        doc.save(source)
    result = seleccionar(str(source), [2], 3, 100000)
    with pymupdf.open(stream=result, filetype='pdf') as selected:
        assert len(selected) == 1
        assert 'Pagina original 2' in selected[0].get_text()
        assert 'original 1' not in selected[0].get_text()
