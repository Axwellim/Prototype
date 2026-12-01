<?php

namespace App\Jobs;

use App\Exceptions\ProcesamientoFallido;
use App\Models\DocumentoPrueba;
use App\Services\ProcesadorDocumental;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class ProcesarDocumento implements ShouldQueue
{
    use Queueable;

    public int $tries = 50;

    public int $maxExceptions = 1;

    public int $timeout;
    public ?int $httpTimeout = null;

    public bool $failOnTimeout = true;

    public function __construct(public int $documentoId, public string $solicitudUuid)
    {
        $limites = app(\App\Services\LimitesOcr::class)->valores();
        $this->timeout = $limites['job_timeout'];
        $this->httpTimeout = $limites['http_timeout'];
        $this->onConnection('documentos')->onQueue((string) config('queue.connections.documentos.queue', 'ocr'))->beforeCommit();
    }

    public function handle(ProcesadorDocumental $processor): void
    {
        $documento = DocumentoPrueba::find($this->documentoId);
        if (! $documento || $documento->solicitud_uuid !== $this->solicitudUuid
            || in_array($documento->estado_procesamiento, ['completado', 'error'], true)) {
            return;
        }
        $pgsql = DB::getDriverName() === 'pgsql';
        $lock = $pgsql ? null : Cache::store('database')->lock('documentos:ocr', $this->timeout + 60);
        $locked = $pgsql ? (bool) DB::selectOne('SELECT pg_try_advisory_lock(758199) AS acquired')->acquired : $lock->get();
        if (! $locked) {
            $this->release(15);

            return;
        }
        $pdfPath = null;
        $invitationPath = null;
        $published = false;
        try {
            $documento->refresh();
            if ($documento->solicitud_uuid !== $this->solicitudUuid || in_array($documento->estado_procesamiento, ['completado', 'error'], true)) {
                return;
            }
            if ($documento->estado_procesamiento === 'procesando') {
                if ($documento->procesamiento_inicio?->gt(now()->subSeconds($this->timeout + 30))) {
                    $this->release(15);

                    return;
                }
                throw new ProcesamientoFallido('El trabajador anterior se interrumpió. Puedes reintentar el documento.');
            }
            $changed = $this->actual()->where('estado_procesamiento', 'pendiente')->update([
                'estado_procesamiento' => 'procesando', 'procesamiento_inicio' => now(), 'procesamiento_fin' => null,
                'intentos' => DB::raw('intentos + 1'), 'error_procesamiento' => null,
            ]);
            if (! $changed) {
                return;
            }
            $result = $processor->procesar($documento->fresh(), $this->httpTimeout ?? min((int) config('documentos.http_timeout'), max(1, $this->timeout - 16)));
            if (! isset($result['_pdf']) || ! is_string($result['_pdf'])) {
                throw new ProcesamientoFallido('Falta el PDF del documento digitalizado.');
            }
            $pdfPath = 'normalizados/'.$documento->uuid.'/'.Str::uuid().'.pdf';
            if (! Storage::disk('documentos')->put($pdfPath, $result['_pdf'])) {
                throw new ProcesamientoFallido('No se pudo guardar el PDF digitalizado.');
            }
            if (isset($result['_invitacion'])) {
                $invitationPath = 'invitaciones/'.$documento->uuid.'/'.Str::uuid().'.pdf';
                if (! Storage::disk('documentos')->put($invitationPath, $result['_invitacion'])) {
                    throw new ProcesamientoFallido('No se pudo guardar la invitación.');
                }
            }
            $published = DB::transaction(function () use ($result, $pdfPath, $invitationPath) {
                $current = $this->actual()->lockForUpdate()->first();
                if (! $current || $current->estado_procesamiento !== 'procesando') {
                    return false;
                }
                if (isset($result['componentes_paginas'])) {
                    $components = $current->componentes;
                    $index = 0;
                    foreach ($components as &$component) {
                        if ($component['tipo'] === 'documento') {
                            $component['paginas'] = $result['componentes_paginas'][$index++];
                        }
                    }
                    unset($component);
                    $current->componentes = $components;
                }
                foreach ($result['paginas'] as $page) {
                    if ($page['metodo'] === 'sin_transcripcion') {
                        continue;
                    }
                    $current->extracciones()->updateOrCreate(['numero_pagina' => $page['numero']], [
                        'metodo_extraccion' => $page['metodo'], 'texto_extraido' => $page['texto'],
                        'duracion_ms' => $page['duracion_ms'], 'observaciones' => implode("\n", $page['observaciones']),
                        'texto_digital' => $page['texto_digital'] ?? null, 'variantes_ocr' => $page['variantes_ocr'],
                    ]);
                }
                $current->update(['estado_procesamiento' => 'completado', 'numero_paginas' => $result['numero_paginas'],
                    'ruta_invitacion' => $invitationPath,
                    'hash_invitacion' => $invitationPath ? hash('sha256', $result['_invitacion']) : null,
                    'tamano_invitacion' => $invitationPath ? strlen($result['_invitacion']) : null,
                    'paginas_invitacion' => $result['invitacion_paginas'] ?? null,
                    'ruta_pdf' => $pdfPath, 'hash_pdf' => hash('sha256', $result['_pdf']), 'tamano_pdf' => strlen($result['_pdf']),
                    'politica_digitalizacion' => $current->tipo_registro === 'invitacion' ? 'sin-transcripcion-v1' : (!($current->ocr_habilitado??true) ? 'extraccion-digital-v1' : ($current->modo_ocr === 'automatico' ? 'automatico-cierre-v4' : 'manual-v1')),
                    'duracion_total_ms' => $result['duracion_total_ms'], 'metodos_extraccion' => implode(' + ', array_unique(array_column($result['paginas'], 'metodo'))),
                    'procesamiento_fin' => now(), 'error_procesamiento' => null]);

                // Las lecturas de Gemini anteriores se hicieron sobre el texto previo: al publicar
                // una lectura nueva quedan sustituidas, para no mostrar el texto antiguo y para
                // que la revisión automática evalúe la lectura nueva (igual que al renovar la captura).
                DB::table('lecturas_nube')->where('documento_id', $current->id)->where('estado', '!=', 'sustituido')
                    ->update(['estado' => 'sustituido', 'updated_at' => now()]);
                // Sin indicación del usuario se detecta el tipo de cada página. Un documento que es
                // solo invitación pasa al flujo de invitaciones; una mezcla se separa automáticamente
                // en instancias vinculadas. Una instancia ya separada conserva su tipo.
                $paginasTexto = collect($result['paginas'])->where('metodo', '!=', 'sin_transcripcion')
                    ->mapWithKeys(fn ($pagina) => [$pagina['numero'] => $pagina['texto']])->all();
                $composicion = app(\App\Services\ComposicionDocumental::class);
                $deteccion = app(\App\Services\DeteccionInvitacion::class);
                $forzado = $composicion->tipoForzado($current);
                $analisis = $current->tipo_registro === 'documento' && ! $forzado && ! $current->invitacion_nombre
                    ? $composicion->actualizar($current, $paginasTexto) : [];
                $soloInvitacion = ! ($analisis['mixto'] ?? false) && ($analisis['segmentos'][0]['tipo'] ?? null) === 'invitacion';
                if($composicion->encolarSeparacion($current)) {
                    return true;
                } elseif ($current->tipo_registro === 'invitacion'
                    || ($forzado === 'invitacion' && $deteccion->convertir($current, $current->composicion['movimiento'] ?? null, 'separacion'))
                    || ($soloInvitacion && $deteccion->convertir($current, null, 'ocr'))
                    || (! $forzado && ! ($analisis['mixto'] ?? false) && $deteccion->convertirSiCorresponde($current, implode("\n", $paginasTexto)))) {
                    app(\App\Services\AnalisisInvitacionGemini::class)->encolar($current);
                } elseif (!app(\App\Services\RevisionAutomaticaTranscripcion::class)->procesar($current)) {
                    app(\App\Services\ColaClasificacion::class)->encolar($current);
                }
                DB::afterCommit(fn()=>app(\App\Services\BusquedaSemantica::class)->encolar($current->id));

                return true;
            });
            Log::info('Documento procesado.', ['documento_id' => $this->documentoId, 'solicitud' => $this->solicitudUuid]);
        } catch (Throwable $error) {
            $message = $error instanceof ProcesamientoFallido ? $error->getMessage() : 'No se pudo guardar el resultado del procesamiento. Revisa el servicio y reintenta.';
            $this->actual()->whereIn('estado_procesamiento', ['pendiente', 'procesando'])->update([
                'estado_procesamiento' => 'error', 'error_procesamiento' => $message, 'procesamiento_fin' => now(),
            ]);
            Log::error('Falló el procesamiento documental.', ['documento_id' => $this->documentoId, 'solicitud' => $this->solicitudUuid, 'motivo' => $message, 'tipo' => get_class($error)]);
            throw new ProcesamientoFallido($message);
        } finally {
            if ($invitationPath && ! $published) {
                try {
                    Storage::disk('documentos')->delete($invitationPath);
                } catch (Throwable $cleanupError) {
                    report($cleanupError);
                }
            }
            if ($pdfPath && ! $published) {
                try {
                    Storage::disk('documentos')->delete($pdfPath);
                } catch (Throwable $cleanupError) {
                    report($cleanupError);
                }
            }
            if ($pgsql) {
                DB::select('SELECT pg_advisory_unlock(758199)');
            } else {
                $lock->release();
            }
        }
    }

    private function actual()
    {
        return DocumentoPrueba::whereKey($this->documentoId)->where('solicitud_uuid', $this->solicitudUuid);
    }

    public function failed(?Throwable $error): void
    {
        $this->actual()->whereIn('estado_procesamiento', ['pendiente', 'procesando'])->update([
            'estado_procesamiento' => 'error', 'error_procesamiento' => 'El trabajador se interrumpió o agotó sus intentos. Puedes reintentar.', 'procesamiento_fin' => now(),
        ]);
    }
}
