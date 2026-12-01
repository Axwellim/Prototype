"""Produce a standalone PDF containing only the requested pages. No network access."""
import json
import sys

import pymupdf


def seleccionar(source: str, pages: list[int], expected: int, max_bytes: int) -> bytes:
    if not pages or pages != sorted(set(pages)) or any(type(p) is not int or p < 1 or p > expected for p in pages):
        raise ValueError('Invalid selection')
    with pymupdf.open(source) as original, pymupdf.open() as selected:
        if original.needs_pass or original.page_count != expected:
            raise ValueError('Invalid document')
        for number in pages:
            selected.insert_pdf(original, from_page=number-1, to_page=number-1, links=False)
        selected.set_metadata({})
        result = selected.tobytes(garbage=4, deflate=True)
        if len(result) > max_bytes:
            # Solo reducir la copia seleccionada, conservando el original intacto.
            with pymupdf.open() as compact:
                for page in selected:
                    scale = min(200 / 72, 2600 / max(page.rect.width, page.rect.height))
                    pix = page.get_pixmap(matrix=pymupdf.Matrix(scale, scale), alpha=False, colorspace=pymupdf.csRGB)
                    image = pix.tobytes('jpeg', jpg_quality=88)
                    target = compact.new_page(width=page.rect.width, height=page.rect.height)
                    target.insert_image(target.rect, stream=image)
                compact.set_metadata({})
                result = compact.tobytes(garbage=4, deflate=True)
            if len(result) > max_bytes:
                raise ValueError('Selection too large')
        return result


if __name__ == '__main__':
    try:
        request = json.load(sys.stdin)
        result = seleccionar(request['source'], request['pages'], request['expected'], request['max_bytes'])
        sys.stdout.buffer.write(result)
    except Exception:
        # Document paths and contents are never included in diagnostic output.
        sys.stderr.write('No se pudieron preparar las paginas seleccionadas.\n')
        sys.exit(1)
