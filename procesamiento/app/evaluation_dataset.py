"""Evaluación local de transcripciones, con procedencia y particiones explícitas."""
import hashlib
import pymupdf
from datetime import datetime
from pathlib import Path
from typing import Literal

from pydantic import BaseModel, ConfigDict, Field, model_validator

from .quality import QualityInput, evaluate


class EvidenceFile(BaseModel):
    model_config = ConfigDict(extra='forbid')
    ruta: str = Field(min_length=1, max_length=500)
    sha256: str = Field(pattern=r'^[a-f0-9]{64}$')


class Hypothesis(BaseModel):
    model_config = ConfigDict(extra='forbid')
    archivo: EvidenceFile | None = None
    error: str | None = Field(default=None, min_length=1, max_length=500)

    @model_validator(mode='after')
    def one_outcome(self):
        if (self.archivo is None) == (self.error is None):
            raise ValueError('Indica una transcripción o un error, sin mezclar ambos.')
        return self


class EvaluationCase(BaseModel):
    model_config = ConfigDict(extra='forbid')
    documento: str = Field(min_length=1, max_length=100)
    grupo: str = Field(min_length=1, max_length=100)
    pagina: int = Field(ge=1, le=1000)
    particion: Literal['referencia', 'ajuste', 'prueba']
    usado_en_ajustes: bool
    naturaleza: Literal['institucional', 'sintetica']
    alcance: Literal['pagina_completa', 'contenido_principal']
    original: EvidenceFile
    referencia: EvidenceFile
    revisada_por: str = Field(min_length=1, max_length=200)
    revisada_at: datetime
    hipotesis: dict[str, Hypothesis] = Field(min_length=1, max_length=3)

    @model_validator(mode='after')
    def reviewed(self):
        if not self.revisada_por.strip() or not self.documento.strip() or not self.grupo.strip():
            raise ValueError('Identificación y responsable no pueden estar vacíos.')
        if self.revisada_at.tzinfo is None:
            raise ValueError('La fecha de revisión necesita zona horaria.')
        if self.particion == 'prueba' and self.usado_en_ajustes:
            raise ValueError('Un documento usado para ajustar no pertenece a prueba independiente.')
        if any(not key.strip() or len(key)>100 for key in self.hipotesis):
            raise ValueError('Identificador de resultado inválido.')
        return self


class EvaluationManifest(BaseModel):
    model_config = ConfigDict(extra='forbid')
    contrato: Literal['evaluacion-ocr-v1'] = 'evaluacion-ocr-v1'
    casos: list[EvaluationCase] = Field(default_factory=list, max_length=1000)

    @model_validator(mode='after')
    def partitions(self):
        seen, pages, groups, documents, hashes = set(), set(), {}, {}, {}
        for case in self.casos:
            key = (case.documento, case.pagina)
            if key in seen:
                raise ValueError('Página repetida en el conjunto.')
            seen.add(key)
            page_identity=(case.original.sha256,case.pagina)
            if page_identity in pages:
                raise ValueError('Una misma página original no puede contarse dos veces.')
            pages.add(page_identity)
            for mapping, identity in [(groups,case.grupo),(documents,case.documento),(hashes,case.original.sha256)]:
                previous = mapping.setdefault(identity, case.particion)
                if previous != case.particion:
                    raise ValueError('Un documento, duplicado o grupo no puede cruzar particiones.')
            if case.particion == 'prueba' and any(other.grupo == case.grupo and other.usado_en_ajustes for other in self.casos):
                raise ValueError('El grupo de prueba contiene antecedentes de ajuste.')
        return self


def checked_file(root: Path, evidence: EvidenceFile, *, text=False):
    relative = Path(evidence.ruta)
    if relative.is_absolute():
        raise ValueError('Las rutas deben ser relativas al manifiesto.')
    path = (root / relative).resolve()
    if not path.is_relative_to(root.resolve()) or not path.is_file():
        raise ValueError('Archivo ausente o fuera del conjunto.')
    if path.stat().st_size > (40000 if text else 40*1024*1024):
        raise ValueError('Archivo demasiado grande para el protocolo.')
    raw = path.read_bytes()
    if hashlib.sha256(raw).hexdigest() != evidence.sha256:
        raise ValueError('Cambió un archivo respecto de la huella registrada.')
    if not text:
        return raw
    value = raw.decode('utf-8-sig')
    if len(value)>10000:
        raise ValueError('La evaluación no trunca textos: máximo 10.000 caracteres por página.')
    return value


def validate_evidence(manifest: EvaluationManifest, root: Path):
    validated, page_counts = [], {}
    for case in manifest.casos:
        raw=checked_file(root,case.original)
        if case.original.sha256 not in page_counts:
            if not raw.startswith((b'%PDF-',b'\x89PNG\r\n\x1a\n',b'\xff\xd8\xff')):
                raise ValueError('El original debe ser PDF, PNG o JPEG.')
            try:
                with pymupdf.open(stream=raw) as document:
                    if document.needs_pass or document.is_repaired or not 1 <= document.page_count <= 1000:
                        raise ValueError('El original no permite comprobar sus páginas.')
                    page_counts[case.original.sha256]=document.page_count
            except pymupdf.FileDataError as error:
                raise ValueError('No se pudo comprobar el original.') from error
        if case.pagina>page_counts[case.original.sha256]:
            raise ValueError('La referencia apunta a una página inexistente.')
        reference = checked_file(root,case.referencia,text=True)
        if not reference.strip():
            raise ValueError('La referencia humana no puede estar vacía.')
        hypotheses = {key:checked_file(root,value.archivo,text=True)
                      for key,value in case.hipotesis.items() if value.archivo is not None}
        validated.append((case,reference,hypotheses))
    return validated


def evaluate_manifest(manifest: EvaluationManifest, root: Path, partition='prueba'):
    cases = [(c,r,h) for c,r,h in validate_evidence(manifest,root) if c.particion == partition]
    if not cases:
        raise ValueError('No hay páginas en la partición solicitada; no se generan métricas.')
    names = set(cases[0][0].hipotesis)
    if any(set(case.hipotesis) != names for case,_,_ in cases):
        raise ValueError('Todos los casos deben declarar los mismos resultados, incluidos sus fallos.')
    complete = [];details=[];failures={name:0 for name in sorted(names)}
    for case,reference,hypotheses in cases:
        errors = {key:value.error for key,value in case.hipotesis.items() if value.error is not None}
        for name in errors:failures[name]+=1
        item={'documento':case.documento,'grupo':case.grupo,'pagina':case.pagina,'alcance':case.alcance,
              'naturaleza':case.naturaleza,'original_sha256':case.original.sha256,
              'referencia_sha256':case.referencia.sha256,'revisada_por':case.revisada_por,
              'revisada_at':case.revisada_at.isoformat(),'errores':errors,
              'hipotesis_sha256':{key:value.archivo.sha256 for key,value in case.hipotesis.items() if value.archivo is not None},
              'incluida_en_agregado':not errors,'metricas':None}
        if hypotheses:
            item['metricas']=evaluate(QualityInput(referencia=reference,variantes=hypotheses))
        details.append(item)
        if not errors:complete.append(item)
    totals={}
    for name in sorted(names):
        totals[name]={}
        for metric in ('cer','wer'):
            counts={key:sum(item['metricas']['variantes'][name][metric][key] for item in complete)
                    for key in ('sustituciones','eliminaciones','inserciones','unidades_referencia')}
            denominator=counts['unidades_referencia']
            totals[name][metric]={**counts,'tasa':sum(counts[key] for key in ('sustituciones','eliminaciones','inserciones'))/denominator if denominator else None}
    return {'contrato':'informe-evaluacion-ocr-v1','particion':partition,'politica':'nfc-espacios-v1',
        'paginas_declaradas':len(cases),'paginas_comparables':len(complete),
        'paginas_excluidas_del_agregado':len(cases)-len(complete),'fallos_por_resultado':failures,
        'contiene_muestras_sinteticas':any(c.naturaleza=='sintetica' for c,_,_ in cases),
        'agregacion':'micro sobre las mismas páginas con todos los resultados disponibles',
        'agregados':totals,'paginas':details}
