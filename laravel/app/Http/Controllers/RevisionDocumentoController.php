<?php

namespace App\Http\Controllers;

use App\Models\DocumentoPrueba;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class RevisionDocumentoController extends Controller
{
    public function show(Request $request, DocumentoPrueba $documento)
    {
        if(!empty($documento->composicion['sustituido_por_organizacion'])) {
            $actual=DocumentoPrueba::whereIn('uuid',$documento->composicion['sustituido_por_organizacion'])->where('estado_procesamiento','completado')->first();
            if($actual)return to_route('documentos.revision',$actual);
        }
        $composicion=app(\App\Services\ComposicionDocumental::class);
        if($composicion->pendiente($documento)) {
            if(($documento->composicion['separacion_estado']??null)!=='error') {
                DB::transaction(function()use($documento,$composicion){
                    $actual=DocumentoPrueba::whereKey($documento->id)->lockForUpdate()->firstOrFail();
                    $composicion->encolarSeparacion($actual);
                });
            }
            return response()->view('documentos.separando',compact('documento'))->header('Cache-Control','private, no-store');
        }
        if($documento->estado_procesamiento==='ilegible')return response()->view('documentos.nueva-captura',compact('documento'))->header('Cache-Control','private, no-store');
        $automatica=app(\App\Services\RevisionAutomaticaTranscripcion::class)->activa();
        if($automatica && $documento->estado_procesamiento==='completado') {
            DB::transaction(function()use($documento){
                $doc=DocumentoPrueba::whereKey($documento->id)->lockForUpdate()->firstOrFail();
                $pendiente=app(\App\Services\RevisionAutomaticaTranscripcion::class)->procesar($doc);
                $lectura=app(\App\Services\TranscripcionDocumento::class)->ultimaLectura($doc);
                if(!$pendiente && !in_array($lectura?->estado,['en_cola','procesando']) && DB::table('metadatos_documentales')
                    ->where('documento_id',$doc->id)->where('componente','documento')->where('estado','pendiente_modelo')->exists()) {
                    app(\App\Services\ColaClasificacion::class)->encolar($doc);
                }
            });
            $lectura=app(\App\Services\TranscripcionDocumento::class)->ultimaLectura($documento);
            if(in_array($lectura?->estado,['en_cola','procesando'])) {
                return response()->view('documentos.sin-resultados',['documento'=>$documento,'lecturaAutomaticaPendiente'=>true])->header('Cache-Control','private, no-store');
            }
        }
        $clasificando = DB::table('metadatos_documentales')->where('documento_id', $documento->id)->where('componente', 'documento')->whereIn('estado', ['en_cola', 'procesando'])->exists();
        $textoPorRevisar=$documento->estado_procesamiento==='completado' && app(\App\Services\TranscripcionDocumento::class)->requiereRevisionManual($documento) && !app(\App\Services\TranscripcionDocumento::class)->confirmada($documento);
        $lecturaConfirmada=app(\App\Services\TranscripcionDocumento::class)->requiereRevision($documento) && !$textoPorRevisar;
        if ($documento->estado_procesamiento !== 'completado' || (($request->boolean('esperar') || $lecturaConfirmada) && $clasificando && !$textoPorRevisar)) {
            return response()->view('documentos.sin-resultados', compact('documento', 'clasificando'))->header('Cache-Control', 'private, no-store');
        }
        if ($documento->tipo_registro === 'invitacion') {
            return response()->view('documentos.invitacion', compact('documento'))->header('Cache-Control', 'private, no-store');
        }
        $origenes = $this->origenes($documento);
        $numero = filter_var($request->query('pagina', 1), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
        abort_if($numero === false || $numero > $documento->numero_paginas, 404);
        $origen = collect($origenes)->first(fn ($item) => $numero >= $item['inicio'] && $numero <= $item['fin']);
        $pagina = $documento->extracciones()->where('numero_pagina', $numero)->firstOrFail();
        $referencia = $documento->evaluaciones()->where('numero_pagina', $numero)->with('usuario')->latest('id')->first();
        $metricas = $referencia?->usuario_id && $referencia?->metricas && $referencia?->hash_extraccion === CalidadDocumentoController::huella($pagina) ? $referencia->metricas : null;
        $historial = $documento->evaluaciones()->where('numero_pagina', $numero)->with('usuario')->latest('id')->paginate(5, ['*'], 'historial')->withQueryString();
        $transcripcion=app(\App\Services\TranscripcionDocumento::class);
        $textos=$transcripcion->paginas($documento);
        $revisionObligatoria=$transcripcion->requiereRevisionManual($documento);
        $transcripcionConfirmada=$transcripcion->confirmada($documento);
        $revisionAutomatica=$transcripcionConfirmada && DB::table('actividades_documentales')->where('documento_id',$documento->id)
            ->where('accion','transcripcion_aprobada_automaticamente')->exists() && $documento->transcripcion_confirmada_por===null;
        $huellaTranscripcion=$transcripcion->huella($documento);
        $lecturaNube=$transcripcion->ultimaLectura($documento);
        $datosPendientes=collect($textos)->where('datos_pendientes',true)->pluck('numero')->all();
        $contactosPendientes=$documento->extracciones()->whereIn('numero_pagina',collect($textos)->where('origen','ocr')->pluck('numero'))
            ->where('observaciones','like','%No se pudo confirmar ópticamente un correo%')->pluck('numero_pagina')->all();
        $reviewConfig = ['textos' => $textos,'conjunto' => $documento->tipo_archivo === 'zip', 'reviewUrl' => route('documentos.revision', $documento), 'origenes' => $origenes, 'originalUrl' => route($documento->tipo_archivo === 'zip' ? 'documentos.pdf' : 'documentos.original', $documento), 'tipo' => $documento->tipo_archivo === 'zip' ? 'pdf' : $documento->tipo_archivo, 'pagina' => $numero, 'uuid' => $documento->uuid, 'pdfjsUrl' => asset('vendor/pdfjs/build/pdf.mjs'), 'workerUrl' => asset('vendor/pdfjs/build/pdf.worker.mjs'), 'fontUrl' => asset('vendor/pdfjs/standard_fonts').'/', 'cmapUrl' => asset('vendor/pdfjs/cmaps').'/', 'wasmUrl' => asset('vendor/pdfjs/wasm').'/', 'variantes' => $pagina->variantes_ocr ?? [], 'baseline' => ['texto' => $referencia?->texto_referencia ?? '', 'observaciones' => $referencia?->observaciones ?? '']];

        $reviewConfig['revisionTranscripcion']=$revisionObligatoria;
        $reviewConfig['revisarTextoAlCambiar']=$documento->extracciones()->where('metodo_extraccion','!=','digital')->exists();
        return response()->view('documentos.revision', compact('documento', 'pagina', 'numero', 'referencia', 'historial', 'reviewConfig', 'metricas', 'origen', 'textos','revisionObligatoria','transcripcionConfirmada','huellaTranscripcion','lecturaNube','revisionAutomatica','automatica','contactosPendientes','datosPendientes'))
            ->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff');
    }

    public function original(DocumentoPrueba $documento)
    {
        abort_unless(in_array($documento->estado_procesamiento,['completado','ilegible'],true), 409, 'El documento aún no está disponible para revisión.');
        $relative = 'originales/'.($documento->fuente_uuid??$documento->uuid).'.'.$documento->tipo_archivo;
        abort_unless(Str::isUuid($documento->fuente_uuid??$documento->uuid) && in_array($documento->tipo_archivo, ['pdf', 'png', 'jpg', 'zip'], true) && $documento->ruta_privada === $relative, 404);
        $disk = Storage::disk('documentos');
        $path = realpath($disk->path($relative));
        $root = realpath($disk->path(''));
        abort_unless($path && $root && str_starts_with($path, rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR) && is_file($path), 404);
        abort_unless(filesize($path) === $documento->tamano_bytes && hash_equals($documento->hash_sha256, hash_file('sha256', $path)), 409, 'El original no coincide con el archivo registrado.');
        $mime = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'zip' => 'application/zip'][$documento->tipo_archivo];

        return response()->file($path, ['Content-Type' => $mime, 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "sandbox; default-src 'none'", 'X-Frame-Options' => 'SAMEORIGIN']);
    }

    public function texto(DocumentoPrueba $documento)
    {
        abort_unless($documento->estado_procesamiento === 'completado', 409, 'La extracción todavía no está completada.');
        abort_if($documento->tipo_registro === 'invitacion', 409, 'Esta invitación se guardó sin transcripción.');
        $paginas = $documento->extracciones()->orderBy('numero_pagina')->get();
        $actuales=collect(app(\App\Services\TranscripcionDocumento::class)->paginas($documento))->keyBy('numero');
        foreach($paginas as $pagina)$pagina->texto_extraido=$actuales[$pagina->numero_pagina]['texto'];

        return response()->view('documentos.texto', compact('documento', 'paginas'))->header('Cache-Control', 'private, no-store');
    }

    public function pdf(DocumentoPrueba $documento, bool $invitacion = false)
    {
        $relative = $invitacion ? $documento->ruta_invitacion : $documento->ruta_pdf;
        abort_unless($documento->estado_procesamiento === 'completado' && $relative, 404);
        $prefix = $invitacion ? 'invitaciones' : 'normalizados';
        $filename = basename($relative, '.pdf');
        abort_unless(Str::isUuid($documento->uuid) && Str::isUuid($filename)
            && $relative === $prefix.'/'.$documento->uuid.'/'.$filename.'.pdf', 404);
        $disk = Storage::disk('documentos');
        $path = realpath($disk->path($relative));
        $root = realpath($disk->path(''));
        abort_unless($path && $root && str_starts_with($path, rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR) && is_file($path), 404);
        abort_unless(filesize($path) === (int) ($invitacion ? $documento->tamano_invitacion : $documento->tamano_pdf) && hash_equals(($invitacion ? $documento->hash_invitacion : $documento->hash_pdf) ?? '', hash_file('sha256', $path)), 409, 'El PDF no coincide con el resultado registrado.');

        return response()->file($path, ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'inline; filename="'.$documento->codigo_archivo.'.pdf"',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "sandbox; default-src 'none'", 'X-Frame-Options' => 'SAMEORIGIN']);
    }

    public function invitacion(DocumentoPrueba $documento)
    {
        return $this->pdf($documento, true);
    }

    public function guardar(Request $request, DocumentoPrueba $documento)
    {
        $data = $request->validate([
            'numero_pagina' => 'required|integer|min:1|max:1000',
            'texto_referencia' => 'required|string|max:'.config('documentos.max_reference_chars'),
            'observaciones' => 'nullable|string|max:10000', 'revision' => 'present|nullable|integer|min:1',
        ], [
            'texto_referencia.required' => 'Introduce una transcripción de referencia no vacía.',
            'texto_referencia.max' => 'La transcripción supera el límite de caracteres permitido.',
            'observaciones.max' => 'Las observaciones superan el máximo de 10 000 caracteres.',
            'revision.present' => 'Falta la versión de referencia. Recarga la página.',
        ]);

        return DB::transaction(function () use ($request, $documento, $data) {
            $current = DocumentoPrueba::whereKey($documento->id)->lockForUpdate()->firstOrFail();
            if ($current->estado_procesamiento !== 'completado') {
                return $this->conflicto($request, 'La extracción debe estar completada antes de guardar una referencia.');
            }
            abort_unless($current->extracciones()->where('numero_pagina', $data['numero_pagina'])->exists(), 404);
            $latest = $current->evaluaciones()->where('numero_pagina', $data['numero_pagina'])->latest('id')->first();
            $revision = isset($data['revision']) ? (int) $data['revision'] : null;
            if ($revision !== $latest?->id) {
                return $this->conflicto($request, 'Otra persona guardó una versión de esta página. Conserva tu borrador y recarga para comparar antes de guardar.');
            }
            $notes = $data['observaciones'] ?? null;
            if ($latest && $latest->texto_referencia === $data['texto_referencia'] && $latest->observaciones === $notes) {
                $saved = $latest;
            } else {
                $saved = $current->evaluaciones()->create(['numero_pagina' => $data['numero_pagina'],
                    'texto_referencia' => $data['texto_referencia'], 'observaciones' => $notes, 'usuario_id' => $request->user()->id]);
                DB::table('archivos_documentales')->where('documento_id',$current->id)->update(['texto_revision_pendiente'=>true,'updated_at'=>now()]);
                if(!DB::table('archivos_documentales')->where('documento_id',$current->id)->exists()) {
                    DB::afterCommit(fn()=>app(\App\Services\BusquedaSemantica::class)->encolar($current->id));
                }
                app(\App\Services\ArchivoDocumental::class)->registrar('transcripcion_corregida',$current->id,$request->user()->id,
                    ['revision'=>$latest?->id],['revision'=>$saved->id,'pagina'=>$data['numero_pagina'],'metadatos_requieren_revision'=>true]);
            }
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Texto corregido guardado.', 'revision' => $saved->id, 'guardado_en' => $saved->created_at->timezone(config('app.timezone'))->format('d/m/Y H:i'), 'autor' => $saved->usuario?->name ?? 'Operador no disponible'])->header('Cache-Control', 'no-store');
            }

            return to_route('documentos.revision', ['documento' => $documento, 'pagina' => $data['numero_pagina']])->with('status', 'Texto corregido guardado.');
        });
    }

    private function conflicto(Request $request, string $message)
    {
        return $request->expectsJson() ? response()->json(['message' => $message], 409)
            : back()->withInput()->withErrors(['texto_referencia' => $message]);
    }

    private function origenes(DocumentoPrueba $documento): array
    {
        $components = array_values(array_filter($documento->componentes ?? [], fn ($part) => $part['tipo'] === 'documento'));
        if (! $components) {
            return [];
        }
        $singlePages = count($components) === $documento->numero_paginas;
        $ranges = [];
        $start = 1;
        foreach ($components as $part) {
            $count = $part['paginas'] ?? ($singlePages ? 1 : null);
            if (! is_int($count) || $count < 1) {
                return [];
            }
            $ranges[] = ['archivo' => $part['archivo'], 'nombre' => $documento->codigo_visible, 'inicio' => $start, 'fin' => $start + $count - 1];
            $start += $count;
        }

        return $start - 1 === $documento->numero_paginas ? $ranges : [];
    }
}
