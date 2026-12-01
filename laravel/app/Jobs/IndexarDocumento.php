<?php
namespace App\Jobs;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
class IndexarDocumento implements ShouldQueue
{
    use Queueable;
    public int $tries=1;
    public int $timeout=600;
    public function __construct(public int $documentoId,public string $solicitud){$this->onConnection('documentos')->onQueue(config('busqueda.queue'));}
    public function handle(): void
    {
        try{app(\App\Services\BusquedaSemantica::class)->indexar($this->documentoId,$this->solicitud);}
        catch(\Throwable $e){$this->failed($e);}
    }
    public function failed(?\Throwable $error): void {
        $mensaje=$error instanceof \App\Exceptions\BusquedaNoDisponible?$error->getMessage():'No se pudo preparar este documento. Reintenta la preparación del índice.';
        DB::table('indices_busqueda')->where('documento_id',$this->documentoId)->where('solicitud',$this->solicitud)->update(['estado'=>'error','error'=>mb_substr($mensaje,0,500),'updated_at'=>now()]);
    }
}
