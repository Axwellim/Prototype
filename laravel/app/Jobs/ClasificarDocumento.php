<?php

namespace App\Jobs;

use App\Models\DocumentoPrueba;
use App\Services\ClasificadorLocal;
use App\Services\MetadatosDocumentales;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class ClasificarDocumento implements ShouldQueue
{
    use Queueable;

    // Cada liberación continúa una etapa; no representa un nuevo análisis completo.
    public int $tries = 12;

    public int $timeout;

    public bool $failOnTimeout = false;
    public bool $soloMovimiento = false;
    public bool $soloComunidad = false;

    public function __construct(public int $documentoId, public string $ejecucionId, bool $soloMovimiento = false, bool $soloComunidad = false)
    {
        $this->soloMovimiento = $soloMovimiento;
        $this->soloComunidad = $soloComunidad;
        $this->timeout = max((int) config('documentos.job_timeout'), (int) config('clasificacion.timeout') + 30);
        $this->onConnection('documentos')->onQueue(config('clasificacion.queue', 'clasificacion'))->beforeCommit();
    }

    public function handle(ClasificadorLocal $modelo): void
    {
        $documento = DocumentoPrueba::find($this->documentoId);
        if($documento?->estado_procesamiento==='ilegible')return;
        if (! $documento || $documento->tipo_registro === 'invitacion') {
            $this->failed(null);

            return;
        }
        $run = DB::table('ejecuciones_clasificacion')->where('id', $this->ejecucionId)->first();
        if ($run && in_array($run->estado, ['en_cola', 'procesando'], true)
            && ! app(\App\Services\AjustesProcesamiento::class)->iaActiva()) {
            DB::table('ejecuciones_clasificacion')->where('id', $run->id)->update(['estado' => 'omitido_debug', 'updated_at' => now()]);
            app(\App\Services\AjustesProcesamiento::class)->omitir($documento->id);
            return;
        }
        if ($run && $run->estado === 'procesando') {
            if ($this->job !== null && $this->attempts() > 1) {
                // Tras una interrupción del trabajador, la reserva de la cola caduca.
                // La etapa incompleta se repite y las anteriores se conservan.
                DB::table('ejecuciones_clasificacion')->where('id', $run->id)->update(['estado' => 'en_cola', 'updated_at' => now()]);
            } else {
                $this->failed(new \RuntimeException('La ejecución anterior se interrumpió. Reintenta la clasificación sin repetir el OCR.'));
                return;
            }
        }
        if (! $run || ! DB::table('ejecuciones_clasificacion')->where('id', $this->ejecucionId)->where('estado', 'en_cola')->update(['estado' => 'procesando', 'updated_at' => now()])) {
            return;
        }
        $this->estado('procesando');
        $inicio = hrtime(true);
        $checkpoint = json_decode($run->respuesta ?? '{}', true);
        $fechaInicio = ($checkpoint['continuacion'] ?? false) ? ($checkpoint['inicio_procesamiento'] ?? now()->format('Y-m-d\TH:i:s.uP')) : now()->format('Y-m-d\TH:i:s.uP');
        try {
            if ($run->version_prompt !== ClasificadorLocal::VERSION) {
                throw new \RuntimeException('La versión de instrucciones cambió. Solicita una nueva clasificación.');
            }
            $transcripcion=app(\App\Services\TranscripcionDocumento::class);
            $huellaTexto=$transcripcion->huella($documento);
            $texto = collect($transcripcion->paginas($documento))->map(fn ($pagina) => "[Página {$pagina['numero']}]\n{$pagina['texto']}")->implode("\n\n");
            $solicitud = $modelo->solicitud($texto, $run->modelo);
            $esNube = str_starts_with($run->modelo, 'gemini:');
            if ($esNube) {
                $solicitud = app(\App\Services\ClasificadorGemini::class)->prepararSolicitud($solicitud);
            }
            $previos = null;
            if ($this->soloMovimiento || $this->soloComunidad) {
                $registroPrevio = DB::table('metadatos_documentales')->where('documento_id', $documento->id)->where('componente', 'documento')->first();
                if (! $registroPrevio?->automaticos) throw new \RuntimeException('No hay una predicción previa para la revisión parcial.');
                $previos = json_decode($registroPrevio->automaticos, true, 512, JSON_THROW_ON_ERROR);
                $solicitud['revision_parcial'] = ['campo' => $this->soloComunidad ? 'comunidad' : 'tipo_movimiento', 'metadatos_origen' => $previos, 'diagnostico_origen' => json_decode($registroPrevio->diagnostico ?? 'null', true)];
            }
            if ($esNube) $solicitud = app(\App\Services\ClasificadorGemini::class)->prepararSolicitud($solicitud);
            DB::table('ejecuciones_clasificacion')->where('id', $run->id)->update(['solicitud' => json_encode($solicitud, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
            $etapasPrevias = [];
            if (! $this->soloMovimiento && ! $this->soloComunidad) {
                $guardada = json_decode($run->respuesta ?? '{}', true);
                $anterior = ($guardada['continuacion'] ?? false) ? $run
                    : DB::table('ejecuciones_clasificacion')->where('documento_id', $documento->id)->whereIn('estado', ['error', 'completado'])->whereNotNull('respuesta')->orderByDesc('created_at')->orderByDesc('id')->first();
                $respuestaAnterior = json_decode($anterior?->respuesta ?? '{}', true);
                if ($anterior?->version_prompt !== ClasificadorLocal::VERSION) $respuestaAnterior = [];
                $faseFallida = $respuestaAnterior['fallo']['fase'] ?? null;
                foreach (($faseFallida || ($respuestaAnterior['continuacion'] ?? false) || $anterior?->estado === 'completado') ? ($respuestaAnterior['etapas'] ?? []) : [] as $etapa) {
                    if (($etapa['fase'] ?? null) === $faseFallida) break;
                    $etapa['ejecucion_origen'] = $anterior->id;
                    $etapasPrevias[] = $etapa;
                }
            }
            $respuesta = $esNube
                ? app(\App\Services\ClasificadorGemini::class)->consultar($solicitud, $previos)
                : $modelo->consultar($solicitud, $previos, $etapasPrevias, $this->job !== null);
            $respuesta['inicio_procesamiento'] = $fechaInicio;
            $guardada = json_decode($run->respuesta ?? '{}', true);
            $duracionPrevia = ($guardada['continuacion'] ?? false) ? (int) ($run->duracion_ms ?? 0) : 0;
            if ($guardada['continuacion'] ?? false) {
                $respuesta['tiempos_ia']['consultas'] = array_merge($guardada['tiempos_ia']['consultas'] ?? [], $respuesta['tiempos_ia']['consultas'] ?? []);
                $respuesta['tiempos_ia']['consultas_ms'] = array_sum(array_column($respuesta['tiempos_ia']['consultas'], 'duracion_ms'));
                $respuesta['tiempos_ia']['procesamiento_ms'] += (int) ($guardada['tiempos_ia']['procesamiento_ms'] ?? 0);
            }
            if(DB::table('ejecuciones_clasificacion')->where('id',$run->id)->value('estado')!=='procesando')return;
            if(!hash_equals($huellaTexto,$transcripcion->huella($documento)))throw new \RuntimeException('El texto cambió durante la clasificación. Solicita un nuevo análisis.');
            DB::table('ejecuciones_clasificacion')->where('id', $run->id)->update(['respuesta' => json_encode($respuesta, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
            if ($respuesta['continuacion'] ?? false) {
                DB::table('ejecuciones_clasificacion')->where('id', $run->id)->update([
                    'estado' => 'en_cola', 'duracion_ms' => $duracionPrevia + (int) ceil((hrtime(true) - $inicio) / 1e6), 'updated_at' => now(),
                ]);
                $this->estado('en_cola');
                $this->release(1);
                return;
            }
            $valores = $modelo->validar($respuesta, $solicitud['format']);
            DB::transaction(function () use ($valores, $run, $documento, $inicio, $fechaInicio, $respuesta, $solicitud, $texto, $duracionPrevia,$huellaTexto,$transcripcion) {
                $actual = DocumentoPrueba::whereKey($documento->id)->lockForUpdate()->first();
                if (! $actual) {
                    throw new \RuntimeException('El documento ya no está disponible.');
                }
                if($actual->estado_procesamiento==='ilegible')return;
                if(!hash_equals($huellaTexto,$transcripcion->huella($actual)))throw new \RuntimeException('El texto cambió durante la clasificación. Solicita un nuevo análisis.');
                $registro = DB::table('metadatos_documentales')->where('documento_id', $actual->id)->where('componente', 'documento')->lockForUpdate()->first();
                $revisado = DB::table('revisiones_metadatos')->where('metadato_id', $registro->id)->exists();
                $codigo = $registro->codigo_sistema;
                if (! $revisado && $valores['comision']) {
                    $fecha = $valores['fecha_documento'] ?: $actual->fecha_carga->format('Y-m-d');
                    $comunidad = config('clasificacion.comunidades')[$valores['comunidad']] ?? 'SCO';
                    $comision = config('clasificacion.comisiones')[$valores['comision']];
                    $servicio = app(MetadatosDocumentales::class);
                    $codigo = $servicio->actualizarCodigo($codigo, $fecha, $comunidad, $comision, $valores['numero_documento']);
                } elseif (! $revisado) {
                    $codigo = null;
                }
                DB::table('metadatos_documentales')->where('id', $registro->id)->update([
                    'automaticos' => json_encode($valores, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'estado' => $revisado ? 'revisado' : (in_array(null, $valores, true) ? 'requiere_revision' : 'completado'),
                    'codigo_sistema' => $codigo,
                    'updated_at' => now(),
                ]);
                // Medir después de asignar los metadatos: incluye consultas,
                // preparación, validación, composición del JSON y su escritura.
                $duracion = $duracionPrevia + (int) ceil((hrtime(true) - $inicio) / 1e6);
                DB::table('metadatos_documentales')->where('id', $registro->id)->update([
                    'diagnostico' => json_encode(['ejecucion_id' => $run->id, 'modelo' => $run->modelo, 'version_prompt' => $run->version_prompt,
                        'duracion_ms' => $duracion, 'duracion_total_ms' => $duracion,
                        'inicio_procesamiento' => $fechaInicio, 'fin_procesamiento' => now()->format('Y-m-d\TH:i:s.uP'),
                        'tiempos_ia' => $respuesta['tiempos_ia'] ?? null,
                        'alcance' => $this->soloComunidad ? 'solo_comunidad' : ($this->soloMovimiento ? 'solo_movimiento' : 'completo'),
                        'hash_texto' => hash('sha256', $texto), 'hash_prompt' => hash('sha256', $solicitud['messages'][0]['content']), 'options' => $solicitud['options']], JSON_THROW_ON_ERROR),
                ]);
                if (! $revisado) app(MetadatosDocumentales::class)->heredarMovimientoInvitacion($actual, $valores['tipo_movimiento'] ?? null);
                DB::table('ejecuciones_clasificacion')->where('id', $run->id)->update(['estado' => 'completado', 'metadatos' => json_encode($valores, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'duracion_ms' => $duracion, 'updated_at' => now()]);
                // Segunda revisión: con la transcripción ya mejorada y el asunto que propuso la IA,
                // un documento que resultó ser una invitación pasa al flujo de invitaciones.
                // La composición por página se recalcula con el texto mejorado; si mezcla tipos,
                // se preparan instancias vinculadas en lugar de convertir la carga completa.
                $composicion = app(\App\Services\ComposicionDocumental::class);
                if (! $revisado && ! $this->soloMovimiento && ! $this->soloComunidad && ! $composicion->tipoForzado($actual)
                    && empty($actual->composicion['decision'])) {
                    $analisis = $composicion->actualizar($actual);
                    if($composicion->encolarSeparacion($actual))return;
                    if (! ($analisis['mixto'] ?? false)
                        && app(\App\Services\DeteccionInvitacion::class)->convertirSiCorresponde($actual, $texto."\n".($valores['asunto'] ?? ''), $valores['tipo_movimiento'] ?? null, 'clasificacion')) {
                        app(\App\Services\AnalisisInvitacionGemini::class)->encolar($actual);
                    }
                }
            });
        } catch (Throwable $error) {
            DB::table('ejecuciones_clasificacion')->where('id', $run->id)->update(['duracion_ms' => ($duracionPrevia ?? 0) + (int) ceil((hrtime(true) - $inicio) / 1e6)]);
            $this->failed($error);
        }
    }

    private function estado(string $estado): void
    {
        DB::table('metadatos_documentales')->where('documento_id', $this->documentoId)->where('componente', 'documento')->update(['estado' => $estado, 'updated_at' => now()]);
    }

    public function failed(?Throwable $error): void
    {
        $changed = DB::table('ejecuciones_clasificacion')->where('id', $this->ejecucionId)->whereIn('estado', ['en_cola', 'procesando'])->update([
            'estado' => 'error', 'error' => mb_substr($error?->getMessage() ?? 'La clasificación se interrumpió. Puedes volver a intentarla sin repetir el OCR.', 0, 2000), 'updated_at' => now(),
        ]);
        if ($changed) {
            $this->estado('error');
        }
    }
}
