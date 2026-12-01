<?php
namespace App\Services;

use App\Models\DocumentoPrueba;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

class ComparacionLectura
{
    public function encolar(DocumentoPrueba $doc, int $usuario): int
    {
        return DB::transaction(function()use($doc,$usuario){
            $actual=DocumentoPrueba::whereKey($doc->id)->lockForUpdate()->firstOrFail();
            $fuente=app(ReferenciasDocumentales::class)->preparar($actual);
            $referencia=DB::table('referencias_documentales')->where('documento_id',$actual->id)->where('activa',true)->first();
            $version=$referencia?DB::table('versiones_referencia')->where('referencia_id',$referencia->id)->where('version',$referencia->version)->first():null;
            abort_unless($version && !$fuente['problemas'] && hash_equals($version->huella,$fuente['huella']) && hash_equals($referencia->hash_original,$actual->hash_sha256),422,'Guarda primero un ejemplo revisado y actualizado.');
            $pendiente=DB::table('comparaciones_lectura')->where('documento_id',$actual->id)->whereIn('estado',['en_cola','procesando'])->first();
            if($pendiente)return $pendiente->id;
            $antes=$actual->extracciones()->orderBy('numero_pagina')->pluck('texto_extraido')->implode("\n");
            $id=DB::table('comparaciones_lectura')->insertGetId(['documento_id'=>$actual->id,'usuario_id'=>$usuario,'version_referencia_id'=>$version->id,
                'hash_original'=>$actual->hash_sha256,'estado'=>'en_cola','entrada'=>json_encode(['antes'=>$antes,'referencia'=>$version->texto,'paginas'=>$actual->numero_paginas],JSON_THROW_ON_ERROR),
                'created_at'=>now(),'updated_at'=>now()]);
            \Illuminate\Support\Facades\Bus::dispatch(new \App\Jobs\CompararLectura($id));
            return $id;
        });
    }

    public function metricas(string $referencia,string $antes,string $despues): array
    {
        $process=new Process([config('documentos.python'),base_path('../procesamiento/comparar_lecturas.py')]);
        $process->setInput(json_encode(compact('referencia','antes','despues'),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        $process->setTimeout(30);$process->mustRun();
        return json_decode($process->getOutput(),true,32,JSON_THROW_ON_ERROR);
    }
}
