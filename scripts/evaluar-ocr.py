"""Evaluación local contra referencias; las referencias nunca entran en recognize()."""
import argparse
import json
import re
import sys
import tempfile
from pathlib import Path

from PIL import Image, ImageOps
from rapidfuzz.distance import Levenshtein

sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'procesamiento'))
from app.config import load_settings
from app.ocr import recognize


def tokens(text):
    return re.findall(r'\w+',text.casefold())


def metrics(reference,text):
    expected,actual=tokens(reference),tokens(text)
    changes=Levenshtein.editops(expected,actual)
    return {'palabras_referencia':len(expected),'errores':len(changes),
        'omisiones':sum(change.tag=='delete' for change in changes),
        'sustituciones':sum(change.tag=='replace' for change in changes),
        'inserciones':sum(change.tag=='insert' for change in changes),
        'wer_porcentaje':round(100*len(changes)/max(1,len(expected)),2)}


def main():
    parser=argparse.ArgumentParser();parser.add_argument('--manifest',required=True);parser.add_argument('--output',required=True)
    parser.add_argument('--fail-on-regression',action='store_true')
    args=parser.parse_args();cases=json.loads(Path(args.manifest).read_text(encoding='utf-8'));reports=[]
    settings=load_settings().model_copy(update={'ocr_mode':'automatico','input_mime':'image/jpeg'})
    for case in cases:
        pages=[];notes=[];operations=[];outputs=[]
        # OCR solo recibe imágenes originales, configuración y una carpeta temporal.
        with tempfile.TemporaryDirectory(prefix='evaluacion-ocr-') as temp:
            for path in case['imagenes']:
                with Image.open(path) as source:
                    variants,observations=recognize(ImageOps.exif_transpose(source).convert('RGBA'),settings,Path(temp))
                pages.append(variants[0].texto);notes.extend(observations);operations.extend(variants[0].operaciones)
                outputs.append({'numero':len(pages),'texto':variants[0].texto,'observaciones':observations,'variantes_ocr':[variant.model_dump() for variant in variants]})
        reference=Path(case['referencia']).read_text(encoding='utf-8')
        baseline=Path(case['antes']).read_text(encoding='utf-8')
        entry={'caso':case['id'],'antes':metrics(reference,baseline),'despues':metrics(reference,'\n'.join(pages)),
            'notas':notes,'operaciones':operations,'consultas_nube':0}
        reports.append(entry)
        destination=Path(args.output);destination.parent.mkdir(parents=True,exist_ok=True)
        destination.write_text(json.dumps(reports,ensure_ascii=False,indent=2),encoding='utf-8')
        destination.with_name(f"texto-{case['id']}.json").write_text(json.dumps(pages,ensure_ascii=False),encoding='utf-8')
        destination.with_name(f"salida-{case['id']}.json").write_text(json.dumps(outputs,ensure_ascii=False),encoding='utf-8')
        print(json.dumps(entry,ensure_ascii=True),flush=True)
    if args.fail_on_regression and any(item['despues']['errores']>item['antes']['errores'] for item in reports):
        raise SystemExit(1)


if __name__=='__main__':main()
