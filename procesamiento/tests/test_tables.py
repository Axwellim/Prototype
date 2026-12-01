from PIL import Image,ImageDraw
from app.tables import detect_tables


def grid(columns=True,rows=True):
    im=Image.new('RGB',(1000,1400),'white');draw=ImageDraw.Draw(im)
    if columns:
        for x in (150,250,650,850):draw.line((x,250,x,850),fill='black',width=3)
    if rows:
        for y in range(250,851,50):draw.line((150,y,850,y),fill='black',width=3)
    return im


def test_detecta_tabla_sin_necesitar_texto_ocr():
    tables=detect_tables(grid())
    assert len(tables)==1 and tables[0]['columnas']==3 and tables[0]['filas']>=10


def test_no_confunde_lineas_de_papel_con_tabla():
    assert not detect_tables(grid(columns=False))
    assert not detect_tables(grid(rows=False))


def test_una_caja_no_es_tabla():
    image=Image.new('RGB',(1000,1400),'white');ImageDraw.Draw(image).rectangle((150,250,850,850),outline='black',width=3)
    assert not detect_tables(image)
