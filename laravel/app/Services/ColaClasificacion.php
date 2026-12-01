<?php

namespace App\Services;

use App\Jobs\ClasificarDocumento;
use App\Models\DocumentoPrueba;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ColaClasificacion
{
    // El llamador mantiene bloqueado el documento dentro de una transacción.
    public function encolar(DocumentoPrueba $documento, bool $soloMovimiento = false, bool $soloComunidad = false): bool
    {
        if ($documento->tipo_registro === 'invitacion' || $documento->estado_procesamiento !== 'completado') {
            return false;
        }
        if (DB::table('ejecuciones_clasificacion')->where('documento_id', $documento->id)->whereIn('estado', ['en_cola', 'procesando'])->exists()) {
            return false;
        }
        if (! app(AjustesProcesamiento::class)->iaActiva()) {
            app(AjustesProcesamiento::class)->omitir($documento->id);
            return false;
        }
        $id = (string) Str::orderedUuid();
        DB::table('metadatos_documentales')->insertOrIgnore([
            'documento_id' => $documento->id, 'componente' => 'documento', 'estado' => 'en_cola', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('metadatos_documentales')->where('documento_id', $documento->id)->where('componente', 'documento')->update(['estado' => 'en_cola', 'updated_at' => now()]);
        DB::table('ejecuciones_clasificacion')->insert([
            'id' => $id, 'documento_id' => $documento->id, 'estado' => 'en_cola', 'modelo' => app(AjustesProcesamiento::class)->modeloIa(),
            'version_prompt' => ClasificadorLocal::VERSION, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Bus::dispatch(new ClasificarDocumento($documento->id, $id, $soloMovimiento, $soloComunidad));

        return true;
    }
}
