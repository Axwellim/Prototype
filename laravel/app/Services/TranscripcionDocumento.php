<?php
namespace App\Services;

use App\Models\DocumentoPrueba;
use Illuminate\Support\Facades\DB;

class TranscripcionDocumento
{
    public function requiereRevisionManual(DocumentoPrueba $doc): bool
    {
        return !app(RevisionAutomaticaTranscripcion::class)->activa() && $this->requiereRevision($doc);
    }

    public function requiereRevision(DocumentoPrueba $doc): bool
    {
        if($doc->tipo_registro==='invitacion')return false;
        $archivo=DB::table('archivos_documentales')->where('documento_id',$doc->id)->first();
        if($archivo && !$archivo->texto_revision_pendiente)return false;
        return $doc->extracciones()->where('metodo_extraccion','!=','digital')->exists();
    }

    public function ultimaLectura(DocumentoPrueba $doc): ?object
    {
        return DB::table('lecturas_nube')->where('documento_id',$doc->id)->where('estado','!=','sustituido')->latest('id')->first();
    }

    public function paginas(DocumentoPrueba $doc): array
    {
        $lecturas=[];
        foreach(DB::table('lecturas_nube')->where('documento_id',$doc->id)->where('estado','completado')->latest('id')->get() as $nube) {
            $entrada=json_decode($nube->entrada,true,512,JSON_THROW_ON_ERROR);
            foreach(json_decode($nube->resultado,true,512,JSON_THROW_ON_ERROR)['paginas'] as $pagina) {
                $lecturas[$pagina['numero']]??=['pagina'=>$pagina,'nube'=>$nube,'entrada'=>$entrada];
            }
        }
        $ids=DB::table('evaluaciones_ocr')->where('documento_id',$doc->id)->whereNotNull('numero_pagina')->whereNotNull('usuario_id')->selectRaw('MAX(id) AS id')->groupBy('numero_pagina');
        $referencias=DB::table('evaluaciones_ocr')->whereIn('id',$ids)->get()->keyBy('numero_pagina');
        return $doc->extracciones()->orderBy('numero_pagina')->get()->map(function($pagina)use($lecturas,$referencias){
            $lectura=$lecturas[$pagina->numero_pagina]??null;
            $nube=$lectura['nube']??null;$entrada=$lectura['entrada']??[];$cloud=$lectura['pagina']??null;
            $r=$referencias->get($pagina->numero_pagina);
            $humano=$r && trim($r->texto_referencia??'')!=='' && (!$nube || $r->id > ($entrada['referencias'][$pagina->numero_pagina]??0));
            $resultado=['numero'=>(int)$pagina->numero_pagina,'texto'=>$humano?$r->texto_referencia:($cloud['texto']??$pagina->texto_extraido),
                'origen'=>$humano?'revision_humana':($cloud?'nube':'ocr'),'revision'=>$humano?$r->id:($cloud?$nube->id:null),
                'referencia_id'=>$r?->id,'ilegible'=>!$humano && (($cloud['ilegible']??false) || (bool)preg_match('/\[ilegible\]/iu',$cloud['texto']??''))];
            if(!$humano && !$cloud && preg_match('/Persisten (?:zonas de texto sin una lectura fiable|posibles zonas sin transcribir)/u',$pagina->observaciones??''))$resultado['cobertura_pendiente']=true;
            if(!$humano && !$cloud && str_contains($pagina->observaciones??'','Se detectó una tabla con filas y columnas'))$resultado['tabla_detectada']=true;
            if(!$humano && !$cloud && preg_match('/No se pudo confirmar ópticamente (?:la fecha|el identificador|el nombre)/u',$pagina->observaciones??''))$resultado['datos_pendientes']=true;
            if(!$humano && !$cloud && str_contains($pagina->observaciones??'','Hay discrepancias ópticas en el identificador'))$resultado['identificador_discrepante']=true;
            return $resultado;
        })->all();
    }

    public function huella(DocumentoPrueba $doc): string
    {
        return hash('sha256',json_encode([$doc->hash_sha256,$doc->numero_paginas,$this->paginas($doc)],JSON_THROW_ON_ERROR));
    }

    public function confirmada(DocumentoPrueba $doc): bool
    {
        $guardada=DB::table('documentos_prueba')->where('id',$doc->id)->value('transcripcion_confirmada_hash');
        return $guardada && hash_equals($guardada,$this->huella($doc));
    }

    public function confirmar(DocumentoPrueba $doc,?int $usuario): void
    {
        DB::table('documentos_prueba')->where('id',$doc->id)->update([
            'transcripcion_confirmada_hash'=>$this->huella($doc),'transcripcion_confirmada_por'=>$usuario,'transcripcion_confirmada_at'=>now(),
        ]);
    }
}
