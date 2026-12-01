from unittest.mock import Mock

from PIL import Image

from app.config import Settings
from app.formal_regions import recover_formal_regions, clean_role_line
from app.layout import render_lines
from app.paragraphs import format_ocr_letter


def row(text, y, x=100, h=20):
    words = [{'text': word, 'x': x + index * 65, 'y': y, 'w': 60, 'h': h, 'conf': 96}
             for index, word in enumerate(text.split())]
    return {'text': text, 'x': x, 'y': y, 'w': len(words) * 65, 'h': h, 'group': (1, 1), 'words': words}


def fixture():
    return [row('LOGOTIPO ruido', 20), row('Ciudad Nueva, 3 de junio de 2027', 150),
            row('ASUNTO: Revisión de proyectos', 200), row('De mi consideración:', 280),
            *[row('Texto impreso que ya estaba correctamente reconocido.', 330 + i * 35) for i in range(9)],
            row('Firmado electrónicamente por:', 900), row('Econ. Nombre Diferente', 1000),
            row('Prefecta Provincial', 1040), row('Gobierno Autónomo Local', 1080), row('ruido gráfico', 1240)]


def tsv(lines):
    header = 'level\tpage_num\tblock_num\tpar_num\tline_num\tword_num\tleft\ttop\twidth\theight\tconf\ttext\n'
    return header + ''.join(f"5\t1\t1\t1\t{i}\t{j}\t{word['x']}\t{word['y']}\t{word['w']}\t{word['h']}\t96\t{word['text']}\n"
                            for i, line in enumerate(lines, 1) for j, word in enumerate(line['words'], 1))


def test_recovers_only_missing_gap_and_separates_graphics_without_using_reference(tmp_path):
    lines = fixture()
    original = render_lines(lines)
    engine = Mock(return_value=tsv([row('Continuación visible recuperada.', 20, x=10),
                                  row('Gracias por su asistencia.', 90, x=10), row('Atentamente,', 160, x=10)]))
    revised, operations, exclusions = recover_formal_regions(Image.new('RGB', (1100, 1400), 'white'), lines,
                                                            tmp_path, Settings(api_token='x' * 40), engine)
    text = render_lines(revised)
    assert 'Continuación visible recuperada.' in text
    assert 'Gracias por su asistencia.' in text
    assert 'Atentamente,' in text
    assert 'Nombre Diferente' in text
    assert 'LOGOTIPO' not in text and 'ruido gráfico' not in text and 'Firmado electrónicamente' not in text
    assert text.count('Texto impreso que ya estaba correctamente reconocido.') == 9
    assert render_lines(lines) == original
    assert operations and len(exclusions) == 2
    engine.assert_called_once()


def test_unknown_layout_or_readable_annex_is_not_cropped(tmp_path):
    engine = Mock(side_effect=AssertionError('No debe releer'))
    for lines in [fixture()[2:], fixture() + [row('ANEXO: Información importante que debe conservarse', 1300)]]:
        revised, operations, exclusions = recover_formal_regions(Image.new('RGB', (1100, 1400), 'white'), lines,
                                                                tmp_path, Settings(api_token='x' * 40), engine)
        assert revised == lines and not operations and not exclusions


def test_no_additional_ocr_when_there_are_no_missing_bands(tmp_path):
    lines = fixture()
    lines.extend(row('Texto legible ya reconocido en su zona.', y) for y in range(645, 896, 35))
    engine = Mock(side_effect=AssertionError('Una página completa no necesita relectura'))
    _, operations, _ = recover_formal_regions(Image.new('RGB', (1100, 1400), 'white'), lines,
                                               tmp_path, Settings(api_token='x' * 40), engine)
    assert operations
    engine.assert_not_called()


def test_tiny_noise_next_to_role_is_removed_but_real_initials_stay():
    line = row('Prefecta Provincial', 100)
    line['words'].insert(0, {'text': 'X', 'x': 20, 'y': 130, 'w': 3, 'h': 2, 'conf': 20})
    line['text'] = 'X ' + line['text']
    assert clean_role_line(line)['text'] == 'Prefecta Provincial'
    normal = row('Directora A. Pérez', 100)
    assert clean_role_line(normal) == normal


def test_subject_before_recipient_does_not_absorb_name_or_role():
    text = ('Ciudad, fecha\nASUNTO: Invitación a una reunión\nde coordinación.\n\n'
            'Ing. Nombre Apellido\nPresidenta\nGobierno Autónomo Local\nPresente.-\n'
            'De mi consideración:\nTexto principal.\n')
    result = format_ocr_letter(text)
    assert 'ASUNTO: Invitación a una reunión de coordinación.\n\nIng. Nombre Apellido\nPresidenta\nGobierno Autónomo Local' in result
    assert text.split() == result.split()
