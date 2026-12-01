<?php
namespace App\Jobs;

use App\Models\DocumentoPrueba;
use App\Services\ComparacionLectura;
use App\Services\ProcesadorDocumental;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class CompararLectura implements ShouldQueue
{
    use Queueable;
    public int $tries=1;
    public int $timeout;
    public int $httpTimeout;
    public function __construct(public int $comparacionId)
    {
        $limites=app(\App\Services\LimitesOcr::class)->valores();
        $this->timeout=$limites['job_timeout'];
        $this->httpTimeout=min($limites['http_timeout'],max(1,$this->timeout-46));
        $this->onConnection('documentos')->onQueue(config('busqueda.queue','busqueda'))->afterCommit();
    }

    public function handle(ProcesadorDocumental $procesador,ComparacionLectura $comparador): void
    {
        if(!DB::table('comparaciones_lectura')->where('id',$this->comparacionId)->where('estado','en_cola')->update(['estado'=>'procesando','updated_at'=>now()]))return;
        try {
            $run=DB::table('comparaciones_lectura')->find($this->comparacionId);
            $doc=DocumentoPrueba::findOrFail($run->documento_id);
            if($doc->estado_procesamiento!=='completado' || !hash_equals($run->hash_original,$doc->hash_sha256))throw new RuntimeException('La fuente cambió; guarda un ejemplo actualizado antes de comparar.');
            $entrada=json_decode($run->entrada,true,512,JSON_THROW_ON_ERROR);
            // El OCR recibe únicamente el original. El texto revisado se usa después, para medir.
            $lectura=$procesador->procesar($doc,$this->httpTimeout);
            if($lectura['numero_paginas']!==(int)$entrada['paginas'])throw new RuntimeException('La nueva lectura no conserva el número de páginas.');
            $texto=collect($lectura['paginas'])->sortBy('numero')->pluck('texto')->implode("\n");
            $resultado=$comparador->metricas($entrada['referencia'],$entrada['antes'],$texto);
            $resultado['texto_nuevo']=$texto;$resultado['consultas_nube']=0;
            DB::transaction(function()use($run,$resultado){
                if(DB::table('comparaciones_lectura')->where('id',$run->id)->value('estado')!=='procesando')return;
                $doc=DocumentoPrueba::whereKey($run->documento_id)->lockForUpdate()->firstOrFail();
                $vigente=DB::table('referencias_documentales as r')->join('versiones_referencia as v',fn($j)=>$j->on('v.referencia_id','=','r.id')->on('v.version','=','r.version'))
                    ->where('r.documento_id',$doc->id)->where('r.activa',true)->where('v.id',$run->version_referencia_id)->exists();
                if(!$vigente || !hash_equals($run->hash_original,$doc->hash_sha256))throw new RuntimeException('El ejemplo cambió durante la comparación; vuelve a comparar.');
                DB::table('comparaciones_lectura')->where('id',$run->id)->update(['estado'=>'completado','resultado'=>json_encode($resultado,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'updated_at'=>now()]);
            });
        } catch(Throwable $error) {
            report($error);$this->failed($error);
        }
    }

    public function failed(?Throwable $error): void
    {
        DB::table('comparaciones_lectura')->where('id',$this->comparacionId)->whereIn('estado',['en_cola','procesando'])->update([
            'estado'=>'error','error'=>'No se pudo completar la comparación local. Comprueba que el original y el ejemplo sigan disponibles e inténtalo de nuevo.','updated_at'=>now()]);
    }
}
