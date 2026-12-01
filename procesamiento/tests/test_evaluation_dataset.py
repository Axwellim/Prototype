import hashlib
import json
import subprocess
import sys
from pathlib import Path

from PIL import Image
import pytest
from pydantic import ValidationError

from app.evaluation_dataset import EvaluationManifest, evaluate_manifest, validate_evidence


def file(root,name,value):
    raw=value.encode('utf-8') if isinstance(value,str) else value
    (root/name).write_bytes(raw)
    return {'ruta':name,'sha256':hashlib.sha256(raw).hexdigest()}


def sample(root,number=1,reference='a',text=''):
    original=root/f'original-{number}.png'
    Image.new('RGB',(20,20),(number,number,number)).save(original)
    return {'documento':f'doc-{number}','grupo':f'grupo-{number}','pagina':1,
        'particion':'prueba','usado_en_ajustes':False,'naturaleza':'sintetica','alcance':'pagina_completa',
        'original':{'ruta':original.name,'sha256':hashlib.sha256(original.read_bytes()).hexdigest()},
        'referencia':file(root,f'referencia-{number}.txt',reference),
        'revisada_por':'Revisor sintético de prueba','revisada_at':'2026-11-07T10:00:00-05:00',
        'hipotesis':{'tesseract':{'archivo':file(root,f'texto-{number}.txt',text)},
                    'preprocesado':{'archivo':file(root,f'preprocesado-{number}.txt',reference)}}}


def manifest(*cases):return EvaluationManifest.model_validate({'casos':cases})


def test_micro_counts_are_weighted_by_reference_units(tmp_path):
    first=sample(tmp_path);second=sample(tmp_path,2,'bbbb bbbb','bbbb bbbb')
    result=evaluate_manifest(manifest(first,second),tmp_path)
    assert result['agregados']['tesseract']['cer']['tasa']==.1
    assert result['agregados']['tesseract']['wer']['tasa']==pytest.approx(1/3)
    assert result['agregados']['preprocesado']['cer']['tasa']==0
    assert result['contiene_muestras_sinteticas'] is True
    assert result['paginas_comparables']==2


def test_partial_failure_is_explicit_and_uses_same_cohort(tmp_path):
    first=sample(tmp_path);second=sample(tmp_path,2,'bbbb bbbb','bbbb bbbb')
    second['hipotesis']['preprocesado']={'error':'Tiempo excedido'}
    result=evaluate_manifest(manifest(first,second),tmp_path)
    assert result['paginas_declaradas']==2 and result['paginas_excluidas_del_agregado']==1
    assert result['fallos_por_resultado']=={'preprocesado':1,'tesseract':0}
    assert result['agregados']['tesseract']['cer']['unidades_referencia']==1
    assert result['agregados']['preprocesado']['cer']['unidades_referencia']==1
    assert result['paginas'][1]['incluida_en_agregado'] is False


@pytest.mark.parametrize('identity',['grupo','documento','original'])
def test_partitions_do_not_share_document_group_or_duplicate(tmp_path,identity):
    first=sample(tmp_path);second=sample(tmp_path,2)
    first['particion']='ajuste';first['usado_en_ajustes']=True
    second[identity]=first[identity]
    with pytest.raises(ValidationError):manifest(first,second)


def test_adjusted_test_case_is_rejected(tmp_path):
    case=sample(tmp_path);case['usado_en_ajustes']=True
    with pytest.raises(ValidationError):manifest(case)


def test_identical_page_cannot_inflate_results(tmp_path):
    first=sample(tmp_path);second=sample(tmp_path,2);second['original']=first['original']
    with pytest.raises(ValidationError):manifest(first,second)


def test_hash_change_rejects_obsolete_reference(tmp_path):
    case=sample(tmp_path);value=manifest(case)
    (tmp_path/case['referencia']['ruta']).write_text('cambiada',encoding='utf-8')
    with pytest.raises(ValueError,match='huella'):evaluate_manifest(value,tmp_path)


def test_files_cannot_escape_dataset_root(tmp_path):
    case=sample(tmp_path);case['referencia']['ruta']='../fuera.txt'
    with pytest.raises(ValueError,match='fuera'):validate_evidence(manifest(case),tmp_path)


def test_empty_dataset_never_produces_metrics(tmp_path):
    assert validate_evidence(EvaluationManifest(),tmp_path)==[]
    with pytest.raises(ValueError,match='No hay páginas'):evaluate_manifest(EvaluationManifest(),tmp_path)


def test_reference_and_hypotheses_are_not_truncated(tmp_path):
    case=sample(tmp_path,reference='a'*10001)
    with pytest.raises(ValueError,match='no trunca'):evaluate_manifest(manifest(case),tmp_path)


def test_missing_page_is_rejected(tmp_path):
    case=sample(tmp_path);case['pagina']=2
    with pytest.raises(ValueError,match='inexistente'):evaluate_manifest(manifest(case),tmp_path)


def test_utf8_bom_is_encoding_not_a_recognition_error(tmp_path):
    case=sample(tmp_path,reference='Señora María',text='Señora María')
    case['referencia']=file(tmp_path,'referencia-bom.txt',b'\xef\xbb\xbf'+'Señora María'.encode('utf-8'))
    result=evaluate_manifest(manifest(case),tmp_path)
    assert result['agregados']['tesseract']['cer']['tasa']==0


def test_all_engine_failures_produce_null_rates_not_zero(tmp_path):
    case=sample(tmp_path);case['hipotesis']={name:{'error':'No disponible'} for name in ['tesseract','preprocesado']}
    result=evaluate_manifest(manifest(case),tmp_path)
    assert result['paginas_comparables']==0
    assert result['agregados']['tesseract']['cer']['tasa'] is None


def test_cli_keeps_evidence_and_never_overwrites_report(tmp_path):
    case=sample(tmp_path);path=tmp_path/'manifest.json';path.write_text(manifest(case).model_dump_json(),encoding='utf-8')
    report=tmp_path/'report.json'
    script=Path(__file__).resolve().parents[1]/'evaluar_conjunto.py'
    command=[sys.executable,str(script),'evaluar',str(path),'--salida',str(report)]
    run=subprocess.run(command,capture_output=True,timeout=20)
    assert run.returncode==0,run.stderr
    before=report.read_bytes()
    assert subprocess.run(command,capture_output=True,timeout=20).returncode==2
    assert report.read_bytes()==before
    assert json.loads(before)['manifiesto_sha256']==hashlib.sha256(path.read_bytes()).hexdigest()
