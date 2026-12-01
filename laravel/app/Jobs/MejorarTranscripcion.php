<?php
namespace App\Jobs;

use App\Models\DocumentoPrueba;
use App\Services\LectorGemini;
use App\Services\TranscripcionDocumento;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class MejorarTranscripcion implements ShouldQueue
{
    use Queueable;
    public int $tries=1;
    public int $timeout=240;
    public function __construct(public int $lecturaId,public bool $revalidarGuardada=false)
    {
        $this->onConnection('documentos')->onQueue(config('queue.connections.documentos.queue','ocr'));
    }
    public function handle(LectorGemini $lector,TranscripcionDocumento $texto): void
    {
        if(!DB::table('lecturas_nube')->where('id',$this->lecturaId)->where('estado',$this->revalidarGuardada?'descartado':'en_cola')->update(['estado'=>'procesando','updated_at'=>now()]))return;
        $run=DB::table('lecturas_nube')->find($this->lecturaId);
        try{
            $doc=DocumentoPrueba::findOrFail($run->documento_id);
            $entrada=json_decode($run->entrada,true,512,JSON_THROW_ON_ERROR);
            $automatica=(bool)($entrada['automatica']??false);
            if ($automatica && !app(\App\Services\RevisionAutomaticaTranscripcion::class)->activa()) {
                throw new \App\Exceptions\LecturaNoDisponible('La revisión automática fue desactivada. Revisa el texto junto al original para continuar.');
            }
            if($doc->estado_procesamiento!=='completado' || !$texto->requiereRevision($doc) || !hash_equals($run->huella_origen,$texto->huella($doc)))throw new \App\Exceptions\LecturaNoDisponible('El documento cambió. Revisa la lectura actual antes de solicitar otra mejora.');
            if($this->revalidarGuardada) {
                if(!$automatica || !$run->resultado)throw new \App\Exceptions\LecturaNoDisponible('No hay una lectura automática guardada para comprobar.');
                $respuesta=['resultado'=>json_decode($run->resultado,true,512,JSON_THROW_ON_ERROR),'uso'=>json_decode($run->uso??'null',true,512,JSON_THROW_ON_ERROR)];
            } else {
                // Las tareas anteriores sin selección también se limitan a páginas sospechosas.
                if(!array_key_exists('paginas',$entrada)) {
                    $entrada['paginas']=app(\App\Services\RevisionAutomaticaTranscripcion::class)->evaluar($texto->paginas($doc))['paginas']?:[1];
                    $run->entrada=json_encode($entrada,JSON_THROW_ON_ERROR);
                    DB::table('lecturas_nube')->where('id',$run->id)->update(['entrada'=>$run->entrada]);
                }
                $seleccion=$entrada['paginas'];
                $plan=null;
                if($automatica){
                    $plan=$entrada['plan']??app(\App\Services\RevisionAutomaticaTranscripcion::class)->evaluar($texto->paginas($doc))['plan'];
                    $seleccion=array_merge($plan['visuales'],$plan['texto']);sort($seleccion);
                    if(!$seleccion)throw new \App\Exceptions\LecturaNoDisponible('El control local no encontró errores que justifiquen una consulta a Gemini. Se conserva Tesseract.');
                    $entrada['plan']=$plan;$entrada['paginas']=$seleccion;
                    $run->entrada=json_encode($entrada,JSON_THROW_ON_ERROR);
                    DB::table('lecturas_nube')->where('id',$run->id)->update(['entrada'=>$run->entrada]);
                }
                $respuesta=$lector->leer($doc,$run->modelo,$seleccion,$plan);
            }
            DB::transaction(function()use($run,$texto,$respuesta){
                $doc=DocumentoPrueba::whereKey($run->documento_id)->lockForUpdate()->firstOrFail();
                $actual=DB::table('lecturas_nube')->where('id',$run->id)->lockForUpdate()->first();
                if($actual->estado!=='procesando')return;
                if($doc->estado_procesamiento!=='completado' || !$texto->requiereRevision($doc) || !hash_equals($run->huella_origen,$texto->huella($doc)))throw new \App\Exceptions\LecturaNoDisponible('El texto cambió durante la nueva lectura. Se conserva la versión actual.');
                $entrada=json_decode($run->entrada,true,512,JSON_THROW_ON_ERROR);
                $automatica=(bool)($entrada['automatica']??false);
                $revision=app(\App\Services\RevisionAutomaticaTranscripcion::class);
                if ($automatica) {
                    $evaluacion=$revision->evaluarNueva($respuesta['resultado']['paginas'],$texto->paginas($doc));
                    if (!$revision->activa() || (!$evaluacion['apta'] && !$evaluacion['utilizable'])) {
                        $respuesta['resultado']['evaluacion_final']=$evaluacion;
                        DB::table('lecturas_nube')->where('id',$run->id)->update(['estado'=>'descartado',
                            'resultado'=>json_encode($respuesta['resultado'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),
                            'uso'=>json_encode($respuesta['uso'],JSON_THROW_ON_ERROR),
                            'error'=>'La nueva lectura no superó las comprobaciones automáticas. Se conserva el texto anterior y puedes continuar con los datos del documento.',
                            'updated_at'=>now()]);
                        app(\App\Services\ArchivoDocumental::class)->registrar('lectura_automatica_descartada',$doc->id,null,null,$evaluacion);
                        if($revision->activa() && app(\App\Services\CalidadCaptura::class)->bloquear($doc,$entrada['evaluacion']??$revision->evaluar($texto->paginas($doc)),$evaluacion)){
                            DB::table('lecturas_nube')->where('id',$run->id)->update(['error'=>\App\Services\CalidadCaptura::MENSAJE,'updated_at'=>now()]);
                            return;
                        }
                        if($revision->activa())app(\App\Services\ColaClasificacion::class)->encolar($doc);
                        return;
                    }
                    if(!$evaluacion['apta']) {
                        $respuesta['resultado']['advertencias']=$evaluacion['motivos'];
                        app(\App\Services\ArchivoDocumental::class)->registrar('lectura_nube_con_observaciones',$doc->id,null,null,$evaluacion);
                    }
                }
                DB::table('lecturas_nube')->where('id',$run->id)->update(['estado'=>'completado','resultado'=>json_encode($respuesta['resultado'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),
                    'uso'=>json_encode($respuesta['uso'],JSON_THROW_ON_ERROR),'error'=>null,'updated_at'=>now()]);
                DB::table('documentos_prueba')->where('id',$doc->id)->update(['transcripcion_confirmada_hash'=>null,'transcripcion_confirmada_at'=>null,'transcripcion_confirmada_por'=>null]);
                DB::table('ejecuciones_clasificacion')->where('documento_id',$doc->id)->whereIn('estado',['en_cola','procesando'])->update(['estado'=>'texto_cambiado','updated_at'=>now()]);
                DB::table('metadatos_documentales')->where('documento_id',$doc->id)->where('componente','documento')->update(['automaticos'=>null,'diagnostico'=>null,'estado'=>'pendiente_modelo','updated_at'=>now()]);
                DB::table('indices_busqueda')->where('documento_id',$doc->id)->update(['estado'=>'pendiente','updated_at'=>now()]);
                app(\App\Services\ArchivoDocumental::class)->registrar('lectura_nube_completada',$doc->id,$run->usuario_id,null,[
                    'paginas'=>array_column($respuesta['resultado']['paginas'],'numero'),
                    'paginas_visuales'=>$respuesta['resultado']['paginas_visuales']??array_column($respuesta['resultado']['paginas'],'numero'),
                    'paginas_texto'=>$respuesta['resultado']['paginas_texto']??[],
                    'correcciones_textuales'=>count($respuesta['resultado']['correcciones']??[]),
                ]);
                if ($automatica) {
                    if($evaluacion['apta'])$revision->aprobar($doc,$evaluacion);
                    app(\App\Services\ColaClasificacion::class)->encolar($doc);
                }
                DB::afterCommit(fn()=>app(\App\Services\BusquedaSemantica::class)->encolar($doc->id));
            });
        }catch(\Throwable $e){$this->failed($e);}
    }
    public function failed(?\Throwable $error): void
    {
        $mensaje=$error instanceof \App\Exceptions\LecturaNoDisponible
            ? $error->getMessage():'No se pudo completar la nueva lectura. Se conserva el texto anterior. Intenta de nuevo más tarde.';
        $cambios=['estado'=>'error','error'=>mb_substr($mensaje,0,1000),'updated_at'=>now()];
        if($error instanceof \App\Exceptions\RespuestaLecturaInvalida){
            $cambios['resultado']=json_encode(['respuesta_rechazada'=>$error->respuesta,'diagnostico'=>$error->diagnostico],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            $cambios['uso']=json_encode($error->uso,JSON_THROW_ON_ERROR);
        }
        DB::table('lecturas_nube')->where('id',$this->lecturaId)->whereIn('estado',['en_cola','procesando'])->update($cambios);
        $run=DB::table('lecturas_nube')->find($this->lecturaId);
        if(($run && (json_decode($run->entrada,true)['automatica']??false)) && app(\App\Services\RevisionAutomaticaTranscripcion::class)->activa()) {
            DB::transaction(function()use($run){
                $doc=DocumentoPrueba::whereKey($run->documento_id)->lockForUpdate()->first();
                if($doc)app(\App\Services\ColaClasificacion::class)->encolar($doc);
            });
        }
    }
}
