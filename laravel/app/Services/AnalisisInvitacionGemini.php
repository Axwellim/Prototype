<?php
namespace App\Services;

use App\Jobs\AnalizarInvitacion;
use App\Models\DocumentoPrueba;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Invitaciones independientes: Gemini transcribe sus páginas y propone los metadatos,
 * incluido si la invitación es recibida o enviada. La comisión sigue la regla de
 * invitaciones; la persona confirma todo antes de archivar.
 */
class AnalisisInvitacionGemini
{
    public const METODO = 'gemini_invitacion_v1';

    public function disponible(): bool
    {
        $ajustes = app(AjustesProcesamiento::class);
        return $ajustes->iaActiva() && $ajustes->tieneClaveGemini();
    }

    /** El llamador mantiene la transacción; la tarea se envía al confirmarla. */
    public function encolar(DocumentoPrueba $documento): bool
    {
        if ($documento->tipo_registro !== 'invitacion' || $documento->estado_procesamiento !== 'completado' || ! $this->disponible()) {
            return false;
        }
        $registro = DB::table('metadatos_documentales')->where('documento_id', $documento->id)->where('componente', 'invitacion')->lockForUpdate()->first();
        if (! $registro || in_array($registro->estado, ['en_cola', 'procesando'], true)
            || DB::table('revisiones_metadatos')->where('metadato_id', $registro->id)->exists()) {
            return false;
        }
        DB::table('metadatos_documentales')->where('id', $registro->id)->update(['estado' => 'en_cola', 'updated_at' => now()]);
        AnalizarInvitacion::dispatch($documento->id);
        return true;
    }

    public function procesar(int $documentoId): void
    {
        $tomado = DB::table('metadatos_documentales')->where('documento_id', $documentoId)->where('componente', 'invitacion')
            ->where('estado', 'en_cola')->update(['estado' => 'procesando', 'updated_at' => now()]);
        if (! $tomado) return;
        $inicio = hrtime(true);
        try {
            $documento = DocumentoPrueba::findOrFail($documentoId);
            $modelo = app(AjustesProcesamiento::class)->modeloGemini();
            $lectura = app(LectorGemini::class)->leer($documento, $modelo, range(1, (int) $documento->numero_paginas));
            $paginas = $lectura['resultado']['paginas'];
            $texto = collect($paginas)->map(fn ($p) => "[Página {$p['numero']}]\n{$p['texto']}")->implode("\n\n");
            if (trim(str_replace('[ilegible]', '', collect($paginas)->pluck('texto')->implode(''))) === '') {
                throw new \RuntimeException('Gemini no encontró texto legible en la invitación. Completa los datos manualmente.');
            }
            $clasificador = app(ClasificadorLocal::class);
            $solicitud = $clasificador->solicitud($texto, 'gemini:'.$modelo);
            $respuesta = app(ClasificadorGemini::class)->consultar($solicitud);
            $valores = $clasificador->validar($respuesta, $solicitud['format']);
            $this->guardar($documentoId, $paginas, $valores, [
                'metodo' => self::METODO, 'modelo' => 'gemini:'.$modelo, 'duracion_ms' => (int) ceil((hrtime(true) - $inicio) / 1e6),
                'uso_tokens_lectura' => $lectura['uso'] ?? null, 'uso_tokens_metadatos' => $respuesta['uso_tokens'] ?? null,
                'fin_procesamiento' => now()->format('Y-m-d\TH:i:s.uP'),
            ]);
        } catch (Throwable $error) {
            $this->marcarError($documentoId, $error);
        }
    }

    private function guardar(int $documentoId, array $paginas, array $valores, array $diagnostico): void
    {
        DB::transaction(function () use ($documentoId, $paginas, $valores, $diagnostico) {
            $documento = DocumentoPrueba::whereKey($documentoId)->lockForUpdate()->firstOrFail();
            $registro = DB::table('metadatos_documentales')->where('documento_id', $documentoId)->where('componente', 'invitacion')->lockForUpdate()->first();
            if ($registro->estado !== 'procesando') return;
            $documento->forceFill(['metodos_extraccion'=>'nube',
                'duracion_total_ms'=>(int)$diagnostico['duracion_ms'],
                'politica_digitalizacion'=>'invitacion-gemini-v1'])->save();
            foreach ($paginas as $pagina) {
                $documento->extracciones()->updateOrCreate(['numero_pagina' => $pagina['numero']], [
                    'metodo_extraccion' => 'nube', 'texto_extraido' => $pagina['texto'], 'duracion_ms' => 0,
                    'observaciones' => $pagina['ilegible'] ? 'Gemini indicó partes ilegibles en esta página.' : null,
                ]);
            }
            $reglas = json_decode($registro->automaticos ?? '{}', true, 512, JSON_THROW_ON_ERROR);
            // Regla de invitaciones: comisión fija. El movimiento elegido al cargar prevalece;
            // si la invitación se cargó sola sin elegirlo, se usa el que detecta Gemini.
            $valores['comision'] = $reglas['comision'] ?? 'Político Institucional';
            if ($reglas['tipo_movimiento'] ?? null) {
                $valores['tipo_movimiento'] = $reglas['tipo_movimiento'];
            } else {
                $diagnostico['movimiento_origen'] = $valores['tipo_movimiento'] ? 'gemini' : 'pendiente';
            }
            $valores['tipo_documental'] = app(TiposDocumentales::class)->invitacion();
            $valores = array_map(fn ($v) => is_string($v) ? html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8') : $v, $valores);
            // Muchas invitaciones solo indican la fecha del evento: se usa si no hay fecha de emisión.
            $textoInvitacion = collect($paginas)->pluck('texto')->implode("\n");
            if (! $valores['fecha_documento'] && ($fecha = $this->fechaEnTexto($textoInvitacion))) {
                $valores['fecha_documento'] = $fecha;
                $diagnostico['fecha_origen'] = 'primera_fecha_del_texto';
            } elseif (! $valores['fecha_documento'] && ($fecha = $this->fechaSinAnio($textoInvitacion, $documento->fecha_carga))) {
                // «Jueves 15 de octubre»: el día de la semana fija el año sin suponerlo.
                $valores['fecha_documento'] = $fecha;
                $diagnostico['fecha_origen'] = 'dia_de_la_semana_sin_anio';
            }
            $revisado = DB::table('revisiones_metadatos')->where('metadato_id', $registro->id)->exists();
            $codigo = $registro->codigo_sistema;
            if (! $revisado) {
                $fecha = $valores['fecha_documento'] ?: $documento->fecha_carga->format('Y-m-d');
                $codigo = app(MetadatosDocumentales::class)->actualizarCodigo($codigo, $fecha, 'INV', 'PIN', $valores['numero_documento']);
            }
            $anterior = json_decode($registro->diagnostico ?? '{}', true) ?: [];
            DB::table('metadatos_documentales')->where('id', $registro->id)->update([
                'automaticos' => json_encode($valores, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'estado' => $revisado ? 'revisado' : (in_array(null, $valores, true) ? 'requiere_revision' : 'completado'),
                'codigo_sistema' => $codigo,
                'diagnostico' => json_encode(array_merge($anterior, $diagnostico, ['error' => null]), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        });
    }

    /** Primera fecha completa escrita en español (p. ej. «04 de abril de 2024»), en formato Y-m-d. */
    public function fechaEnTexto(string $texto): ?string
    {
        $meses = ['enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4, 'mayo' => 5, 'junio' => 6, 'julio' => 7,
            'agosto' => 8, 'septiembre' => 9, 'setiembre' => 9, 'octubre' => 10, 'noviembre' => 11, 'diciembre' => 12];
        if (! preg_match('/\b(\d{1,2})\s+de\s+('.implode('|', array_keys($meses)).')\s+(?:de|del)\s+(\d{4})\b/iu', $texto, $m)) return null;
        $mes = $meses[mb_strtolower($m[2])];
        return checkdate($mes, (int) $m[1], (int) $m[3]) ? sprintf('%04d-%02d-%02d', $m[3], $mes, $m[1]) : null;
    }

    /**
     * Fecha de evento sin año con su día de la semana («Jueves 15 de octubre»), en Y-m-d.
     * Se prueba el año de la carga, el anterior y el siguiente; solo se acepta si en uno
     * y solo uno de ellos esa fecha cae en el día indicado. Sin día de la semana, o con
     * más de una coincidencia, no se supone el año y se devuelve null.
     */
    public function fechaSinAnio(string $texto, \DateTimeInterface $referencia): ?string
    {
        $meses = ['enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4, 'mayo' => 5, 'junio' => 6, 'julio' => 7,
            'agosto' => 8, 'septiembre' => 9, 'setiembre' => 9, 'octubre' => 10, 'noviembre' => 11, 'diciembre' => 12];
        $dias = ['lunes' => 1, 'martes' => 2, 'miercoles' => 3, 'jueves' => 4, 'viernes' => 5, 'sabado' => 6, 'domingo' => 7];
        $normalizado = \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($texto));
        if (! preg_match('/\b('.implode('|', array_keys($dias)).')\s*,?\s+(\d{1,2})\s+de\s+('.implode('|', array_keys($meses)).')\b(?!\s+(?:de|del)\s+\d{4})/u', $normalizado, $m)) return null;
        $dia = (int) $m[2];
        $mes = $meses[$m[3]];
        $anio = (int) $referencia->format('Y');
        $coincidencias = [];
        foreach ([$anio - 1, $anio, $anio + 1] as $candidato) {
            if (checkdate($mes, $dia, $candidato) && (int) (new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $candidato, $mes, $dia)))->format('N') === $dias[$m[1]]) {
                $coincidencias[] = sprintf('%04d-%02d-%02d', $candidato, $mes, $dia);
            }
        }

        return count($coincidencias) === 1 ? $coincidencias[0] : null;
    }

    public function marcarError(int $documentoId, ?Throwable $error): void
    {
        $mensaje = $error instanceof \RuntimeException || $error instanceof \App\Exceptions\LecturaNoDisponible
            ? $error->getMessage() : 'No se pudo completar la lectura de la invitación con Gemini.';
        $registro = DB::table('metadatos_documentales')->where('documento_id', $documentoId)->where('componente', 'invitacion')->first();
        if (! $registro || ! in_array($registro->estado, ['en_cola', 'procesando'], true)) return;
        $diagnostico = json_decode($registro->diagnostico ?? '{}', true) ?: [];
        DB::table('metadatos_documentales')->where('id', $registro->id)->whereIn('estado', ['en_cola', 'procesando'])->update([
            'estado' => 'error', 'updated_at' => now(),
            'diagnostico' => json_encode(array_merge($diagnostico, ['error' => mb_substr($mensaje, 0, 1000)]), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);
    }
}
