<?php
namespace App\Jobs;

use App\Models\DocumentoPrueba;
use App\Services\ComposicionDocumental;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SepararDocumentoCompuesto implements ShouldQueue
{
    use Queueable;
    public int $tries=1;
    public int $timeout=180;
    public function __construct(public int $documentoId) { $this->onConnection('documentos')->onQueue('clasificacion')->afterCommit(); }
    public function handle(ComposicionDocumental $servicio): void {
        $doc=DocumentoPrueba::find($this->documentoId);
        if($doc)$servicio->separarAutomaticamente($doc);
    }
    public function failed(?\Throwable $error): void {
        $doc=DocumentoPrueba::find($this->documentoId);
        if(!$doc || !empty($doc->composicion['instancias']))return;
        $doc->forceFill(['composicion'=>array_merge($doc->composicion??[],['separacion_estado'=>'error'])])->save();
    }
}
