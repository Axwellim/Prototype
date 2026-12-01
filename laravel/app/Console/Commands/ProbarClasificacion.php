<?php

namespace App\Console\Commands;

use App\Services\ClasificadorLocal;
use Illuminate\Console\Command;

class ProbarClasificacion extends Command
{
    protected $signature = 'clasificacion:probar {archivo : Transcripción UTF-8} {--salida= : Archivo JSON de diagnóstico}';

    protected $description = 'Prueba el modelo local sin modificar documentos ni referencias';

    public function handle(ClasificadorLocal $modelo): int
    {
        $path = realpath($this->argument('archivo'));
        if (! $path || ! is_file($path)) {
            $this->error('No se encontró la transcripción.');

            return self::FAILURE;
        }
        $inicio = microtime(true);
        $solicitud = $modelo->solicitud(file_get_contents($path), config('clasificacion.modelo'));
        $respuesta = $modelo->consultar($solicitud);
        $error = null;
        try {
            $valores = $modelo->validar($respuesta, $solicitud['format']);
        } catch (\Throwable $exception) {
            $valores = null;
            $error = $exception->getMessage();
        }
        $json = json_encode(['metadatos' => $valores, 'modelo' => $solicitud['model'], 'version_prompt' => ClasificadorLocal::VERSION,
            'duracion_ms' => (int) round((microtime(true) - $inicio) * 1000), 'error' => $error, 'solicitud' => $solicitud, 'respuesta' => $respuesta], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if ($this->option('salida')) {
            if (file_put_contents($this->option('salida'), $json) === false) {
                return self::FAILURE;
            }
            $this->info('Resultado guardado en '.$this->option('salida'));
        } else {
            $this->line($json);
        }

        if ($error !== null) {
            $this->error($error);

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
