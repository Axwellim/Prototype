"""Preparar, validar o evaluar un conjunto privado de referencias OCR."""
import argparse
import json
from pathlib import Path
import sys

from app.evaluation_dataset import EvaluationManifest, evaluate_manifest, validate_evidence


def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('accion', choices=['iniciar','validar','evaluar'])
    parser.add_argument('manifiesto',type=Path)
    parser.add_argument('--particion',choices=['referencia','ajuste','prueba'],default='prueba')
    parser.add_argument('--salida',type=Path)
    args=parser.parse_args()
    try:
        path=args.manifiesto.resolve()
        if args.accion=='iniciar':
            path.parent.mkdir(parents=True,exist_ok=True)
            with path.open('x',encoding='utf-8') as target:target.write(EvaluationManifest().model_dump_json(indent=2))
            print('Manifiesto vacío creado. Todavía no hay referencias ni resultados de evaluación.')
            return 0
        if path.stat().st_size>4*1024*1024:raise ValueError('El manifiesto supera el límite.')
        manifest=EvaluationManifest.model_validate_json(path.read_text(encoding='utf-8'))
        if args.accion=='validar':
            validate_evidence(manifest,path.parent)
            print(json.dumps({'casos_verificados':len(manifest.casos),'conjunto_vacio':not manifest.casos}))
            return 0
        if not args.salida:raise ValueError('Indica --salida para conservar el informe.')
        output=args.salida.resolve()
        if output.exists():raise ValueError('La salida ya existe; no se sobrescriben informes.')
        result=evaluate_manifest(manifest,path.parent,args.particion)
        import hashlib
        result['manifiesto_sha256']=hashlib.sha256(path.read_bytes()).hexdigest()
        output.parent.mkdir(parents=True,exist_ok=True)
        with output.open('x',encoding='utf-8') as target:json.dump(result,target,ensure_ascii=False,indent=2,allow_nan=False)
        print(json.dumps({key:result[key] for key in ['paginas_declaradas','paginas_comparables','paginas_excluidas_del_agregado','contiene_muestras_sinteticas']}))
        return 0
    except (ValueError,OSError) as error:
        print(str(error),file=sys.stderr)
        return 2


if __name__=='__main__':raise SystemExit(main())
