<?php
namespace App\Jobs;

use App\Services\AnalisisInvitacionGemini;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class AnalizarInvitacion implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 420;
    public bool $failOnTimeout = true;

    public function __construct(public int $documentoId)
    {
        $this->onConnection('documentos')->onQueue(config('clasificacion.queue', 'clasificacion'))->afterCommit();
    }

    public function handle(AnalisisInvitacionGemini $analisis): void
    {
        $analisis->procesar($this->documentoId);
    }

    public function failed(?Throwable $error): void
    {
        app(AnalisisInvitacionGemini::class)->marcarError($this->documentoId, null);
    }
}
