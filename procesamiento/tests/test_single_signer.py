from PIL import Image
from app.config import load_settings
from app.single_signer import read_single_signer
from test_signatures import line


def sample():
    rows = [line('Cuerpo del oficio.', 100, 700), line('y Atentamente,', 400, 900),
            line('pr Ing. Ana Pérez', 400, 1100), line('PRESIDENTA DEL GAD', 400, 1130),
            line('y PARROQUIAL DE LOCALIDAD', 400, 1160), line('Cel: 0991234567', 400, 1200),
            line('personaOcorreo.com', 400, 1240, confidence=30),
            line('Administración 2023 - 2027 www.local.test', 10, 1480)]
    rows[1]['words'][0]['conf'] = 20
    rows[2]['words'][0]['conf'] = 20
    rows[4]['words'][0]['conf'] = 20
    return rows


def config():
    return load_settings().model_copy(update={'api_token': 'x' * 40, 'refinement_tessdata_dir': ''})


def test_single_signer_separates_noise_and_footer_and_reads_email(tmp_path):
    calls = []
    def recognize(path, settings, **kwargs):
        calls.append(path.name)
        return 'Ing. Ana Pérez' if 'nombre' in path.name else 'persona(Qcorreo.com'
    result = read_single_signer(Image.new('RGB', (1200,1600), 'white'), sample(), tmp_path, config(), recognize)
    assert 'Atentamente,\nIng. Ana Pérez\nPRESIDENTA DEL GAD PARROQUIAL DE LOCALIDAD\nCel: 0991234567\npersona@correo.com' in result
    assert 'Administración' not in result
    assert result.startswith('Cuerpo del oficio.')
    assert len(calls) == 2


def test_annex_and_multiple_signers_prevent_exclusion(tmp_path):
    def unexpected(*args, **kwargs):
        raise AssertionError('No releer estructuras ambiguas')
    image = Image.new('RGB', (1200,1600), 'white')
    for extra in [line('Anexo con información adicional importante.', 100, 1350), line('Anexo: agenda', 100, 1350), line('Sr. Luis Ruiz', 700, 1110)]:
        assert read_single_signer(image, sample() + [extra], tmp_path, config(), unexpected) is None


def test_valid_prose_sharing_closing_row_is_preserved(tmp_path):
    rows = sample()
    rows[1] = line('Gracias por asistir Atentamente,', 100, 900)
    assert read_single_signer(Image.new('RGB', (1200,1600), 'white'), rows, tmp_path, config(),
                              lambda *a, **k: (_ for _ in ()).throw(AssertionError('Prosa válida'))) is None


def test_failed_local_reading_preserves_name_and_unresolved_email(tmp_path):
    result = read_single_signer(Image.new('RGB', (1200,1600), 'white'), sample(), tmp_path,
                                config(), lambda *args, **kwargs: 'texto ilegible')
    assert 'Ing. Ana Pérez' in result
    assert 'personaOcorreo.com' in result


def test_clean_single_signer_needs_no_additional_ocr(tmp_path):
    rows = sample()[:-1]
    rows[1] = line('Atentamente,', 400, 900)
    rows[2] = line('Ing. Ana Pérez', 400, 1100)
    assert read_single_signer(Image.new('RGB', (1200,1600), 'white'), rows, tmp_path, config(),
                              lambda *a, **k: (_ for _ in ()).throw(AssertionError('Lectura innecesaria'))) is None
