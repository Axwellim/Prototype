from app.optical_consensus import combine_by_confidence, agreed_literal_name
from test_formal_regions import row, tsv


def test_primary_reading_is_preserved_despite_higher_alternative_confidence():
    first = row('Lic. Marfa Toledo', 20)
    second = row('Lic. Marta Toleda', 20)
    first['words'][1]['conf'] = 40
    second['words'][2]['conf'] = 20
    # El constructor TSV auxiliar fija 96: conservar las puntuaciones de cada palabra.
    def serialize(line):
        raw = tsv([line])
        rows = raw.splitlines()
        for index, word in enumerate(line['words'], 1):
            cells = rows[index].split('\t')
            cells[10] = str(word['conf'])
            rows[index] = '\t'.join(cells)
        return '\n'.join(rows) + '\n'
    primary, alternative = serialize(first), serialize(second)
    assert combine_by_confidence(primary, alternative) == 'Lic. Marfa Toledo'
    assert combine_by_confidence(alternative, primary) == 'Lic. Marta Toleda'
    assert combine_by_confidence(primary, alternative, trim_noise=True) == 'Lic. Marfa Toledo'


def test_unstructured_primary_is_preserved():
    assert combine_by_confidence('Lectura literal', '') == 'Lectura literal'
    assert combine_by_confidence('', 'Lectura alternativa') == ''


def test_literal_name_requires_agreement_and_does_not_invent_treatment():
    assert agreed_literal_name('777 Juan Pérez |', 'XXX Juan Pérez') == 'Juan Pérez'
    assert agreed_literal_name('Juan Pérez', 'Juan Peres') is None


def test_regional_disagreement_keeps_independent_text_confidence_and_coordinates(tmp_path):
    from app.optical_consensus import read_region_pair
    from app.config import Settings
    from app.schemas import OcrVariant
    settings = Settings(api_token='x' * 40)
    raw = [tsv([row('Ana Pérez', 20)]), tsv([row('Ana Peres', 20)])]
    calls = []
    def engine(path, config, **kwargs):
        calls.append((config, kwargs))
        return raw[len(calls) - 1]
    traces = []
    result = read_region_pair(tmp_path / 'region.png', settings, settings, engine,
        traces, 'firma-1-name', (-20, 10, 120, 60), (100, 100), previous='Ana Pérex')
    assert result is None
    assert len(calls) == 2 and all(call[1] == {'tsv': True, 'psm': 7} for call in calls)
    trace = traces[0]
    assert trace['caja'] == [0, .1, 1, .6]
    assert trace['texto_previo'] == 'Ana Pérex'
    assert trace['decision'] == 'conservar_previa' and trace['discrepancia']
    assert [reading['texto'] for reading in trace['lecturas']] == ['Ana Pérez', 'Ana Peres']
    assert all(reading['confianzas'] and reading['duracion_ms'] >= 0 for reading in trace['lecturas'])
    variant = OcrVariant(modo='original', texto='Ana Pérex', duracion_ms=1, lecturas_regionales=traces)
    assert variant.model_dump()['lecturas_regionales'][0]['lecturas'][1]['configuracion'] == {'psm': 7, 'dpi': 250}


def test_regional_agreement_and_legacy_variant(tmp_path):
    from app.optical_consensus import read_region_pair
    from app.config import Settings
    from app.schemas import OcrVariant
    settings = Settings(api_token='x' * 40)
    traces = []
    result = read_region_pair(tmp_path / 'region.png', settings, settings,
        lambda *args, **kwargs: 'Ing. Ana Pérez', traces, 'firma-1-name',
        (0, 0, 10, 10), (100, 100), previous='Ing. Ana Pérex')
    assert result == 'Ing. Ana Pérez'
    assert not traces[0]['discrepancia'] and traces[0]['decision'] == 'coincidencia'
    assert OcrVariant(modo='original', texto='Lectura anterior', duracion_ms=1).lecturas_regionales == []


def test_crop_coordinates_are_relative_to_prepared_page(tmp_path):
    from app.optical_consensus import read_region_pair
    from app.config import Settings
    settings = Settings(api_token='x' * 40)
    traces = []
    read_region_pair(tmp_path / 'region.png', settings, settings,
        lambda *args, **kwargs: 'Lectura', traces, 'firma-1-role',
        (10, 20, 50, 60), (100, 100), origin=(50, 100), page_size=(200, 400))
    assert traces[0]['caja'] == [.3, .3, .5, .4]
