<?php

namespace App\Services;

use App\Models\DocumentoPrueba;
use Illuminate\Support\Facades\DB;

class MetadatosDocumentales
{
    // Se ejecuta dentro de la transacción de carga. Las invitaciones adjuntas
    // tienen identidad y movimiento independientes del documento principal.
    public function inicializar(DocumentoPrueba $documento, ?string $movimiento): void
    {
        if ($documento->tipo_registro !== 'invitacion') {
            DB::table('metadatos_documentales')->insert([
                'documento_id' => $documento->id, 'componente' => 'documento',
                'estado' => 'pendiente_modelo', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        if ($documento->tipo_registro === 'invitacion' || $documento->invitacion_nombre) {
            $valores = array_fill_keys(array_keys(config('clasificacion.campos')), null);
            $valores = array_merge($valores, ['comision' => 'Político Institucional',
                'tipo_movimiento' => $movimiento ?: null, 'fecha_documento' => null,
                'tipo_documental' => $documento->tipo_registro === 'invitacion' ? app(TiposDocumentales::class)->invitacion() : 'Oficio']);
            DB::table('metadatos_documentales')->insert([
                'documento_id' => $documento->id, 'componente' => 'invitacion', 'estado' => 'regla_fija',
                'codigo_sistema' => $this->codigo($documento->fecha_carga->format('Y-m-d'), 'INV', 'PIN'),
                'automaticos' => json_encode($valores, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'diagnostico' => json_encode(['metodo' => 'regla_fija_v1', 'movimiento_origen' => $movimiento ? 'usuario' : 'pendiente', 'fecha_codigo_origen' => 'fecha_carga', 'segmento_comunidad' => 'INV']),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /**
     * Una invitación adjunta sin movimiento toma el del documento al que acompaña:
     * un oficio enviado con su invitación la envía, y uno recibido la recibe.
     */
    public function heredarMovimientoInvitacion(DocumentoPrueba $documento, ?string $movimiento): void
    {
        if (! in_array($movimiento, ['Recibido', 'Enviado'], true) || $documento->tipo_registro === 'invitacion') return;
        $registro = DB::table('metadatos_documentales')->where('documento_id', $documento->id)->where('componente', 'invitacion')->first();
        if (! $registro || DB::table('revisiones_metadatos')->where('metadato_id', $registro->id)->exists()) return;
        $valores = json_decode($registro->automaticos ?? '{}', true, 512, JSON_THROW_ON_ERROR);
        $diagnostico = json_decode($registro->diagnostico ?? '{}', true) ?: [];
        if (($valores['tipo_movimiento'] ?? null) && ($diagnostico['movimiento_origen'] ?? null) !== 'documento') return;
        $valores['tipo_movimiento'] = $movimiento;
        $diagnostico['movimiento_origen'] = 'documento';
        DB::table('metadatos_documentales')->where('id', $registro->id)->update([
            'automaticos' => json_encode($valores, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'diagnostico' => json_encode($diagnostico, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'updated_at' => now(),
        ]);
    }

    public function prefijoCodigo(string $fecha, string $comunidad, string $comision, ?string $numeroDocumento = null): string
    {
        $numero = preg_replace('/^(?:N[ÚU]MERO|NRO|NO|N)[.º°:\s]+/iu', '', trim($numeroDocumento ?? ''));
        $numero = trim(preg_replace('/[^A-Z0-9]+/', '-', \Illuminate\Support\Str::upper(\Illuminate\Support\Str::ascii($numero))), '-');

        return 'GADIM-'.substr($fecha, 0, 4).'-'.str_replace('-', '', substr($fecha, 5)).'-'.$comunidad.'-'.$comision.'-'.($numero !== '' ? $numero.'-' : '');
    }

    public function codigo(string $fecha, string $comunidad, string $comision, ?string $numeroDocumento = null): string
    {
        $anio = (int) substr($fecha, 0, 4);
        DB::table('secuencias_documentales')->insertOrIgnore(['anio' => $anio, 'ultimo' => 0]);
        $contador = DB::table('secuencias_documentales')->where('anio', $anio)->lockForUpdate()->first();
        $siguiente = $contador->ultimo + 1;
        DB::table('secuencias_documentales')->where('anio', $anio)->update(['ultimo' => $siguiente]);

        return $this->prefijoCodigo($fecha, $comunidad, $comision, $numeroDocumento).sprintf('%04d', $siguiente);
    }

    public function actualizarCodigo(?string $existente, string $fecha, string $comunidad, string $comision, ?string $numeroDocumento): string
    {
        $prefijo = $this->prefijoCodigo($fecha, $comunidad, $comision, $numeroDocumento);
        if ($existente && preg_match('/^'.preg_quote($prefijo, '/').'\d{4,}$/D', $existente)) return $existente;
        $anterior = $this->prefijoCodigo($fecha, $comunidad, $comision);
        if ($existente && preg_match('/^'.preg_quote($anterior, '/').'(\d{4,})$/D', $existente, $coincidencia)) {
            return $prefijo.$coincidencia[1];
        }

        return $this->codigo($fecha, $comunidad, $comision, $numeroDocumento);
    }

    public function exportar(DocumentoPrueba $documento, string $componente = 'documento'): array
    {
        $registro = DB::table('metadatos_documentales')->where('documento_id', $documento->id)->where('componente', $componente)->first();
        $revision = $registro ? DB::table('revisiones_metadatos')->where('metadato_id', $registro->id)->latest('id')->first() : null;
        $automaticos = $registro?->automaticos ? json_decode($registro->automaticos, true, 512, JSON_THROW_ON_ERROR) : null;
        $corregidos = $revision ? json_decode($revision->valores, true, 512, JSON_THROW_ON_ERROR) : null;
        $valores = array_merge(array_fill_keys(array_keys(config('clasificacion.campos')), null), $corregidos ?? $automaticos ?? []);
        $esInvitacion = $componente === 'invitacion';
        $fecha = $valores['fecha_documento'] ?: $documento->fecha_carga->format('Y-m-d');
        $ejecuciones = $esInvitacion ? [] : DB::table('ejecuciones_clasificacion')->where('documento_id', $documento->id)->orderByDesc('created_at')->orderByDesc('id')->get()->map(function ($run) {
            $solicitud = $run->solicitud ? json_decode($run->solicitud, true) : null;

            return ['id' => $run->id, 'estado' => $run->estado, 'modelo' => $run->modelo, 'version_prompt' => $run->version_prompt,
                'duracion_ms' => $run->duracion_ms, 'fecha' => $run->created_at, 'error' => $run->error,
                'options' => $solicitud['options'] ?? null, 'prompt' => $solicitud['messages'][0]['content'] ?? null,
                'hash_entrada' => $solicitud ? hash('sha256', $solicitud['messages'][1]['content']) : null,
                'respuesta_original' => $run->respuesta ? json_decode($run->respuesta, true) : null,
                'metadatos' => $run->metadatos ? json_decode($run->metadatos, true) : null];
        })->all();

        return array_merge($valores, [
            // Conservar la elección revisada, con Oficio como valor predeterminado.
            'tipo_documental' => $valores['tipo_documental'] ?: 'Oficio',
            'codigo_sistema' => $registro?->codigo_sistema,
            'fecha_documento' => $fecha,
            'fecha_registro' => $documento->fecha_carga->format('Y-m-d'),
            'hora_registro' => $documento->fecha_carga->format('H:i:s'),
            'formato_archivo' => $esInvitacion ? strtolower(pathinfo($documento->invitacion_nombre ?: $documento->nombre_original, PATHINFO_EXTENSION)) : $documento->tipo_archivo,
            'numero_paginas' => $esInvitacion && $documento->tipo_registro !== 'invitacion' ? $documento->paginas_invitacion : $documento->numero_paginas,
            'estado_procesamiento' => $documento->estado_procesamiento,
            'evaluacion' => [
                'version_esquema' => 1, 'uuid' => $documento->uuid, 'componente' => $componente,
                'estado_clasificacion' => $registro?->estado ?? 'sin_clasificar',
                'automaticos' => $automaticos, 'correccion_humana' => $corregidos,
                'revision_id' => $revision?->id, 'usuario_revision_id' => $revision?->usuario_id,
                'diagnostico' => $registro?->diagnostico ? json_decode($registro->diagnostico, true) : null,
                'ejecuciones' => $ejecuciones,
                'fecha_utilizada_origen' => $valores['fecha_documento'] ? 'documento' : 'fecha_carga',
                'comunidad_codigo' => $esInvitacion ? 'INV' : (config('clasificacion.comunidades')[$valores['comunidad']] ?? 'SCO'),
            ],
        ]);
    }
}
