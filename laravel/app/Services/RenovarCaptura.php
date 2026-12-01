<?php
namespace App\Services;

use App\Models\DocumentoPrueba;
use Illuminate\Support\Facades\DB;

class RenovarCaptura
{
    public function aplicar(DocumentoPrueba $doc, array $atributos, int $usuario): DocumentoPrueba
    {
        $actual=DocumentoPrueba::whereKey($doc->id)->lockForUpdate()->firstOrFail();
        abort_unless($actual->estado_procesamiento==='ilegible',409,'Solo se puede sustituir una captura marcada como ilegible.');
        abort_if(DB::table('archivos_documentales')->where('documento_id',$actual->id)->exists(),409,'El documento ya está archivado.');
        foreach(['lecturas_nube','ejecuciones_clasificacion'] as $tabla) {
            abort_if(DB::table($tabla)->where('documento_id',$actual->id)->whereIn('estado',['en_cola','procesando'])->exists(),409,'Espera a que termine la revisión en curso.');
        }
        abort_unless($atributos['tipo_registro']==='documento',422,'Carga el documento completo para sustituir la captura.');
        $antes=['documento'=>$actual->getRawOriginal(),'extracciones'=>$actual->extracciones()->get()->toArray(),
            'evaluaciones'=>$actual->evaluaciones()->get()->toArray(),
            'metadatos'=>DB::table('metadatos_documentales')->where('documento_id',$actual->id)->get()->toArray()];
        DB::table('lecturas_nube')->where('documento_id',$actual->id)->update(['estado'=>'sustituido','updated_at'=>now()]);
        $actual->evaluaciones()->update(['numero_pagina'=>null]);
        $actual->extracciones()->delete();
        DB::table('metadatos_documentales')->where('documento_id',$actual->id)->update(['estado'=>'pendiente_modelo','automaticos'=>null,'diagnostico'=>null,'updated_at'=>now()]);
        $actual->fill($atributos);
        $actual->forceFill(['fuente_uuid'=>pathinfo($atributos['ruta_privada'],PATHINFO_FILENAME)]);
        $actual->forceFill(['ruta_pdf'=>null,'hash_pdf'=>null,'tamano_pdf'=>null,'ruta_invitacion'=>null,'hash_invitacion'=>null,'tamano_invitacion'=>null,'paginas_invitacion'=>null,
            'politica_digitalizacion'=>null,'duracion_total_ms'=>null,'metodos_extraccion'=>null,'intentos'=>0,'historial_oculto_at'=>null,
            'transcripcion_confirmada_hash'=>null,'transcripcion_confirmada_por'=>null,'transcripcion_confirmada_at'=>null])->save();
        app(ArchivoDocumental::class)->registrar('captura_sustituida',$actual->id,$usuario,$antes,['ruta_privada'=>$actual->ruta_privada,'hash_sha256'=>$actual->hash_sha256]);
        return $actual;
    }
}
