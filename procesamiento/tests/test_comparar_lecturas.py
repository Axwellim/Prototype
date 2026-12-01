import importlib.util
from pathlib import Path

spec = importlib.util.spec_from_file_location('comparar_lecturas', Path(__file__).parents[1] / 'comparar_lecturas.py')
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


def test_omite_cambia_y_agrega_sin_ocultar_las_diferencias():
    assert module.compare('uno dos tres', 'uno tres')['omitidas'] == 1
    assert module.compare('uno dos tres', 'uno cuatro tres')['cambiadas'] == 1
    assert module.compare('uno dos tres', 'uno dos cuatro tres')['agregadas'] == 1
    assert module.compare('uno dos tres', '')['omitidas'] == 3


def test_formato_no_penaliza_pero_tildes_y_numeros_si():
    assert module.compare('OFICIO: año 2026.', 'Oficio\n año 2026')['errores'] == 0
    assert module.compare('OFICIO: año 2026.', 'Oficio ano 2025')['errores'] == 2
    assert module.compare('ingeniera', 'ngeniera')['diferencias'] == [
        {'tipo': 'replace', 'esperado': 'ingeniera', 'obtenido': 'ngeniera'}]
