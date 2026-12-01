from PIL import Image, ImageDraw

from app.list_marks import restore_checkmarks
from app.paragraphs import reflow_paragraphs


def fixture(shape='check', count=2):
    image = Image.new('RGB', (400, 220), 'white')
    draw = ImageDraw.Draw(image)
    lines = []
    for index in range(count):
        y = 20+index*80
        points = [(20,y+12),(27,y+22),(45,y)] if shape == 'check' else [(20,y),(32,y+12),(45,y),(32,y+12),(32,y+24)]
        draw.line(points, fill='black', width=3)
        label = 'Y Elemento: descripción'
        lines.append(dict(text=label, x=19, y=y, words=[
            dict(text='Y',x=19,y=y,w=28,h=26),
            dict(text='Elemento:',x=80,y=y,w=90,h=26),
            dict(text='descripción',x=180,y=y,w=100,h=26)]))
    return image, lines, '\n'.join(line['text'] for line in lines)


def test_optical_checkmarks_in_aligned_list():
    image, lines, text = fixture()
    assert restore_checkmarks(text, lines, image).count('✓') == 2


def test_real_letter_y_and_single_mark_are_preserved():
    for shape, count in [('letter',2),('check',1)]:
        image, lines, text = fixture(shape,count)
        assert restore_checkmarks(text,lines,image) == text


def test_visto_leido_con_signo_pegado_y_confirmado_por_vistos_ya_reconocidos():
    # Caso real: «Y” Volquetas:» y «Y. Motoniveladora:» en una lista donde Tesseract
    # sí leyó «✓» en las demás viñetas.
    image, lines, _ = fixture('check', 2)
    for line, mark in zip(lines, ('Y”', 'Y.')):
        line['words'][0]['text'] = mark
        line['text'] = mark + ' Elemento: descripción'
    reconocido = dict(text='✓ Otro: elemento', x=19, y=190, words=[dict(text='✓', x=19, y=190, w=20, h=26),
                      dict(text='Otro:', x=80, y=190, w=50, h=26), dict(text='elemento', x=140, y=190, w=80, h=26)])
    text = '\n'.join(line['text'] for line in lines) + '\n✓ Otro: elemento'
    result = restore_checkmarks(text, lines + [reconocido], image)
    assert result.splitlines() == ['✓ Elemento: descripción', '✓ Elemento: descripción', '✓ Otro: elemento']
    # Una sola fila con visto también se confirma si la lista ya tiene vistos reconocidos.
    image, lines, text = fixture('check', 1)
    assert restore_checkmarks(text, lines + [reconocido], image).startswith('✓ Elemento')


def test_letra_y_real_no_se_convierte_aunque_haya_vistos_en_la_lista():
    image, lines, text = fixture('letter', 2)
    reconocido = dict(text='✓ Otro: elemento', x=19, y=190, words=[dict(text='✓', x=19, y=190, w=20, h=26),
                      dict(text='Otro:', x=80, y=190, w=50, h=26), dict(text='elemento', x=140, y=190, w=80, h=26)])
    assert restore_checkmarks(text, lines + [reconocido], image) == text


def test_checkmarked_items_keep_separate_paragraphs():
    text = 'De mi consideración:\nDetalle:\n✓ Primer elemento: uno.\n✓ Segundo elemento: dos.\nAtentamente'
    result = reflow_paragraphs(text)
    assert '\n✓ Segundo' in result
