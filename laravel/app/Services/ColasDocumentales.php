<?php

namespace App\Services;

use App\Jobs\ClasificarDocumento;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ColasDocumentales
{
    public function prioridades(): array
    {
        $colas = [config('clasificacion.queue'), config('queue.connections.documentos.queue', 'ocr'), config('busqueda.queue')];
        foreach ($colas as $cola) {
            if (! is_string($cola) || ! preg_match('/^[A-Za-z0-9_-]{1,100}$/D', $cola)) {
                throw new RuntimeException('Configura nombres de cola documental válidos.');
            }
        }
        if (count(array_unique($colas))!==count($colas)) {
            throw new RuntimeException('La cola de clasificación debe ser distinta de la cola OCR.');
        }
        return $colas;
    }

    public function actualizarPendientes(): int
    {
        [$clasificacion, $ocr] = $this->prioridades();
        $total = 0;
        // Compatibilidad con tareas encoladas antes de separar prioridades.
        // No deserializar comandos ni modificar reservas, intentos o fechas.
        DB::table('jobs')->where('queue', $ocr)->whereNull('reserved_at')
            ->select(['id', 'payload'])->chunkById(100, function ($jobs) use ($clasificacion, $ocr, &$total) {
                foreach ($jobs as $job) {
                    $payload = json_decode($job->payload, true);
                    if (($payload['displayName'] ?? null) !== ClasificarDocumento::class) continue;
                    $total += DB::table('jobs')->where('id', $job->id)->where('queue', $ocr)
                        ->whereNull('reserved_at')->update(['queue' => $clasificacion]);
                }
            });
        return $total;
    }
}
