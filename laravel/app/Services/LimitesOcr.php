<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class LimitesOcr
{
    public function valores(): array
    {
        $base = [
            'max_upload_kb' => (int) config('documentos.max_upload_kb'),
            'http_timeout' => (int) config('documentos.http_timeout'),
            'job_timeout' => (int) config('documentos.job_timeout'),
        ];
        $json = DB::table('ajustes_procesamiento')->where('clave', 'limites_ocr')->value('valor');
        $guardado = $json ? json_decode($json, true) : null;
        if (!is_array($guardado)) return $base;
        foreach ($base as $campo => $valor) {
            if (!isset($guardado[$campo]) || !is_int($guardado[$campo]) || $guardado[$campo] < 1) return $base;
        }
        if ($guardado['max_upload_kb'] > config('documentos.upload_ceiling_kb')
            || $guardado['http_timeout'] + 15 >= $guardado['job_timeout']
            || $guardado['job_timeout'] + 60 >= config('queue.connections.documentos.retry_after')) return $base;
        return array_intersect_key($guardado, $base);
    }

    public function cargar(): void
    {
        foreach ($this->valores() as $campo => $valor) config(['documentos.'.$campo => $valor]);
    }

    public function version(): string
    {
        return hash('sha256', (string) DB::table('ajustes_procesamiento')->where('clave', 'limites_ocr')->value('valor'));
    }
}
