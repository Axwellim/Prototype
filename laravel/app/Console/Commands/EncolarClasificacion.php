<?php

namespace App\Console\Commands;

use App\Models\DocumentoPrueba;
use App\Services\ColaClasificacion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class EncolarClasificacion extends Command
{
    protected $signature = 'clasificacion:encolar {documento : UUID del documento procesado} {--solo-movimiento : Revisa con IA el movimiento y conserva los otros metadatos automáticos} {--solo-comunidad : Revisa con IA la comunidad y conserva los demás metadatos automáticos}';

    protected $description = 'Solicita otra clasificación sin repetir OCR ni borrar el historial';

    public function handle(ColaClasificacion $cola): int
    {
        if ($this->option('solo-movimiento') && $this->option('solo-comunidad')) {
            $this->error('Selecciona un único campo para la revisión parcial.');
            return self::FAILURE;
        }
        $encolado = DB::transaction(function () use ($cola) {
            $documento = DocumentoPrueba::where('uuid', $this->argument('documento'))->lockForUpdate()->first();

            return $documento ? $cola->encolar($documento, (bool) $this->option('solo-movimiento'), (bool) $this->option('solo-comunidad')) : false;
        });
        if (! $encolado) {
            $this->error('El documento no existe, no está completado, es una invitación o ya tiene una clasificación activa.');

            return self::FAILURE;
        }
        $this->info('Clasificación encolada. El trabajador debe estar reiniciado para cargar la nueva versión.');

        return self::SUCCESS;
    }
}
