<?php

namespace App\Http\Controllers;

use App\Http\Requests\SubirDocumentoRequest;
use App\Models\DocumentoPrueba;
use App\Services\CargaCompuesta;
use App\Services\ColaDocumental;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class DocumentoController extends Controller
{
    public function index()
    {
        $recaptura=null;
        if(request()->filled('nueva_captura')) {
            $recaptura=request()->user()->limitarDocumentos(DocumentoPrueba::where('uuid',request('nueva_captura'))->where('estado_procesamiento','ilegible'))->firstOrFail();
        }
        $documentos = request()->user()->limitarDocumentos(DocumentoPrueba::with('metadatosIdentidad')->whereNull('historial_oculto_at'))->latest('fecha_carga')->paginate(15);
        $estados = $documentos->getCollection()->mapWithKeys(fn ($documento) => [$documento->uuid => $this->estadoPublico($documento)]);

        return response()->view('documentos.index', compact('documentos', 'estados','recaptura'))->header('Cache-Control','private, no-store');
    }

    public function store(SubirDocumentoRequest $request)
    {
        return $this->guardarCarga($request);
    }

    public function recapturar(SubirDocumentoRequest $request, DocumentoPrueba $documento)
    {
        abort_unless($documento->estado_procesamiento==='ilegible',409,'Esta carga ya no requiere una nueva captura.');
        return $this->guardarCarga($request,$documento);
    }

    private function guardarCarga(SubirDocumentoRequest $request, ?DocumentoPrueba $recaptura=null)
    {
        $uuid = (string) Str::uuid();
        $disk = Storage::disk('documentos');
        $path = null;
        try {
            $attributes = app(CargaCompuesta::class)->guardar($request, $uuid);
            $path = $attributes['ruta_privada'];
            $documento = DB::transaction(function () use ($uuid, $attributes, $request, $recaptura) {
                $documento = $recaptura ? app(\App\Services\RenovarCaptura::class)->aplicar($recaptura,$attributes,$request->user()->id) : DocumentoPrueba::create(array_merge($attributes, [
                    'uuid' => $uuid, 'estado_procesamiento' => 'pendiente',
                    'fecha_carga' => now(), 'modo_ocr' => 'automatico',
                ]));
                if(!$recaptura) {
                    $documento->forceFill(['creado_por'=>$request->user()->id])->save();
                    app(\App\Services\MetadatosDocumentales::class)->inicializar($documento, $request->input('invitacion_movimiento'));
                }
                app(ColaDocumental::class)->encolar($documento);

                return $documento;
            });
        } catch (Throwable $error) {
            // Solo se limpia el archivo nuevo si falló su registro; nunca archivos existentes.
            try {
                if ($path) {
                    $disk->delete($path);
                }
            } catch (Throwable $cleanupError) {
                report($cleanupError);
            }
            Log::error('No se pudo almacenar un documento.', ['uuid' => $uuid, 'exception' => $error]);
            if($error instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) throw $error;

            return $request->expectsJson()
                ? response()->json(['message' => 'No se pudo guardar el documento. Intenta nuevamente.'], 503)
                : back()->withErrors(['archivo' => 'No se pudo guardar el documento. Intenta nuevamente.']);
        }
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Documento recibido. Puedes seguir su avance en la lista.', 'uuid' => $documento->uuid, 'estado' => 'pendiente', 'seguimiento_url' => route('documentos.index')], 201);
        }

        return to_route('documentos.index')->with('status', 'Documento recibido. Puedes seguir su lectura y revisión en la lista.');
    }

    public function reintentar(DocumentoPrueba $documento, ColaDocumental $cola)
    {
        if(!app(\App\Services\AjustesProcesamiento::class)->ocrActivo() && ($documento->tipo_archivo!=='pdf' && ($documento->tipo_archivo!=='zip' || collect($documento->componentes??[])->contains(fn($parte)=>!str_ends_with($parte['archivo'],'.pdf'))))) {
            return back()->withErrors(['archivo'=>'Este documento contiene imágenes. Activa el OCR antes de reintentar su lectura.']);
        }
        if (! $cola->reintentar($documento)) {
            return back()->withErrors(['archivo' => 'Este documento ya está en cola, se está procesando o está completado.']);
        }

        return to_route('documentos.index')->with('status', 'Documento en espera. Puedes seguir su avance en la lista.');
    }

    public function estados(Request $request)
    {
        $data = $request->validate(['uuids' => 'required|array|min:1|max:15', 'uuids.*' => 'required|uuid']);
        $items = $request->user()->limitarDocumentos(DocumentoPrueba::with('metadatosIdentidad')->whereIn('uuid', $data['uuids']))->get()->map(fn ($documento) => $this->estadoPublico($documento));

        return response()->json(['documentos' => $items])->header('Cache-Control', 'no-store');
    }

    public function retirarIlegible(Request $request, DocumentoPrueba $documento)
    {
        $request->validate(['confirmacion'=>'accepted']);
        DB::transaction(function()use($request,$documento){
            $doc=DocumentoPrueba::whereKey($documento->id)->lockForUpdate()->firstOrFail();
            abort_unless($doc->estado_procesamiento==='ilegible',409,'Solo puedes retirar por esta opción una captura ilegible.');
            foreach(['lecturas_nube','ejecuciones_clasificacion'] as $tabla) abort_if(DB::table($tabla)->where('documento_id',$doc->id)->whereIn('estado',['en_cola','procesando'])->exists(),409,'Espera a que termine la revisión en curso.');
            DB::table('documentos_prueba')->where('id',$doc->id)->update(['estado_procesamiento'=>'cancelado','solicitud_uuid'=>null,'historial_oculto_at'=>now()]);
            app(\App\Services\ArchivoDocumental::class)->registrar('captura_retirada',$doc->id,$request->user()->id,null,['motivo'=>'Carga ilegible retirada de la cola; archivo conservado.']);
        });
        return to_route('documentos.index')->with('status','La carga ilegible se retiró de la cola. Su archivo se conserva.');
    }

    public function destroy(Request $request, DocumentoPrueba $documento)
    {
        $request->validate(['confirmacion' => 'accepted']);
        DB::transaction(function () use ($documento, $request) {
            $current = DocumentoPrueba::whereKey($documento->id)->lockForUpdate()->firstOrFail();
            abort_unless(DocumentoPrueba::retirablesDelHistorial()->whereKey($current->id)->exists(), 409, 'Solo puedes quitar del historial documentos archivados y sin revisiones pendientes.');
            DB::table('documentos_prueba')->where('id',$current->id)->update(['historial_oculto_at'=>now()]);
            app(\App\Services\ArchivoDocumental::class)->registrar('historial_limpiado',$current->id,$request->user()->id);
        });
        Log::info('Documento retirado del historial.', ['documento_id' => $documento->id, 'usuario_id' => $request->user()->id]);

        return to_route('documentos.index')->with('status', 'Registro retirado del historial. El documento se conserva.');
    }

    public function destroyMany(Request $request)
    {
        $datos = $request->validate([
            'confirmacion' => 'accepted',
            'alcance' => 'required|in:seleccionados,todos',
            'documentos' => 'required_if:alcance,seleccionados|array|min:1|max:1000',
            'documentos.*' => 'required|uuid|distinct',
        ]);
        [$eliminados, $ocupados] = DB::transaction(function () use ($datos) {
            $consulta = auth()->user()->limitarDocumentos(DocumentoPrueba::whereNull('historial_oculto_at'));
            if ($datos['alcance'] === 'seleccionados') {
                $consulta->whereIn('uuid', $datos['documentos']);
            }
            // Mismo bloqueo que usa el trabajador al comenzar/publicar el OCR.
            $documentos = $consulta->orderBy('id')->lockForUpdate()->get(['id', 'estado_procesamiento']);
            $permitidos = DocumentoPrueba::retirablesDelHistorial()->whereKey($documentos->modelKeys())->pluck('id')->all();
            $disponibles = $documentos->whereIn('id', $permitidos);
            $cantidad = DocumentoPrueba::whereKey($disponibles->modelKeys())->update(['historial_oculto_at'=>now()]);
            foreach($disponibles as $item) {
                app(\App\Services\ArchivoDocumental::class)->registrar('historial_limpiado',$item->id,auth()->id());
            }

            return [$cantidad, $documentos->count() - $disponibles->count()];
        });
        Log::info('Documentos retirados del historial.', [
            'usuario_id' => $request->user()->id, 'alcance' => $datos['alcance'],
            'cantidad' => $eliminados, 'sin_archivar_o_con_proceso_pendiente' => $ocupados,
        ]);
        $mensaje = $eliminados.' documento(s) archivados retirados del historial. Los documentos se conservan en Gestión documental.';
        if ($ocupados) {
            $mensaje .= ' '.$ocupados.' documento(s) permanecen en el historial porque aún no están archivados o tienen procesamiento o revisión pendiente.';
        }

        return to_route('documentos.index')->with('status', $mensaje);
    }

    private function estadoPublico(DocumentoPrueba $documento): array
    {
        $archivado = DB::table('archivos_documentales')->where('documento_id', $documento->id)->where('texto_revision_pendiente', false)->exists();
        $clasificacion = DB::table('metadatos_documentales')->where('documento_id', $documento->id)->where('componente', 'documento')->value('estado');
        $registroInvitacion = $documento->tipo_registro === 'invitacion'
            ? DB::table('metadatos_documentales')->where('documento_id', $documento->id)->where('componente', 'invitacion')->first(['estado','diagnostico']) : null;
        $analisisInvitacion = $registroInvitacion?->estado;
        $sinTranscripcion = $documento->tipo_registro === 'invitacion'
            && !$documento->extracciones()->whereRaw("TRIM(texto_extraido) <> ''")->exists();
        $metodo = $documento->metodos_extraccion;
        $duracion = $documento->duracion_total_ms;
        if ($documento->tipo_registro === 'invitacion' && !$sinTranscripcion) {
            $diagnosticoInvitacion = json_decode($registroInvitacion?->diagnostico ?? '{}', true) ?: [];
            if ($documento->extracciones()->where('metodo_extraccion','nube')->exists()) {
                $metodo = 'nube';
                $duracion = $diagnosticoInvitacion['duracion_ms'] ?? $duracion;
            }
        }
        $lecturaActiva=DB::table('lecturas_nube')->where('documento_id',$documento->id)->whereIn('estado',['en_cola','procesando'])->exists();
        $separando=app(\App\Services\ComposicionDocumental::class)->pendiente($documento);
        $clasificacionActiva=in_array($clasificacion,['en_cola','procesando'],true) || in_array($analisisInvitacion,['en_cola','procesando'],true)
            || DB::table('ejecuciones_clasificacion')->where('documento_id',$documento->id)->whereIn('estado',['en_cola','procesando'])->exists();
        $listo = $documento->estado_procesamiento === 'completado'
            && !$separando && !$lecturaActiva && !$clasificacionActiva
            && ($documento->tipo_registro === 'invitacion' || in_array($clasificacion, ['completado', 'requiere_revision', 'revisado', 'ia_desactivada'], true));
        $estadoGeneral = $documento->estado_procesamiento;
        if ($estadoGeneral === 'completado' && ! $listo) {
            $estadoGeneral = !$lecturaActiva && !$clasificacionActiva && in_array($clasificacion, ['error', 'fallido'], true) ? 'error' : 'procesando';
        }
        $errorClasificacion = $documento->estado_procesamiento === 'completado' && $estadoGeneral === 'error' && $documento->tipo_registro !== 'invitacion';
        $detalleError = $errorClasificacion ? DB::table('ejecuciones_clasificacion')->where('documento_id', $documento->id)->orderByDesc('created_at')->orderByDesc('id')->value('error') : $documento->error_procesamiento;
        $etiqueta=match(true){
            $separando=>($documento->composicion['separacion_estado']??null)==='error'?'Error al separar instancias':'Separando oficio e invitación',
            $documento->estado_procesamiento==='ilegible'=>'Ilegible: nueva captura',
            $documento->estado_procesamiento!=='completado'=>ucfirst($estadoGeneral),
            $lecturaActiva=>'Revisando transcripción',
            $clasificacionActiva=>'Preparando datos',
            $errorClasificacion=>'Error en clasificación',
            $listo && $clasificacion==='ia_desactivada'=>'Solo transcripción',
            $listo && !$archivado && app(\App\Services\ComposicionDocumental::class)->pendiente($documento)=>'Listo · oficio e invitación',
            $listo=>$archivado?'Archivado':'Listo',
            default=>'Preparando datos',
        };
        return ['codigo_visible'=>$documento->codigo_visible,'puede_quitar_historial'=>DocumentoPrueba::retirablesDelHistorial()->whereKey($documento->id)->exists(),'requiere_nueva_captura'=>$documento->estado_procesamiento==='ilegible','archivado' => $archivado, 'listo_revision' => $listo, 'estado_general' => $estadoGeneral,
            'estado_etiqueta' => $etiqueta,
            'puede_reintentar_clasificacion' => ($errorClasificacion || $clasificacion === 'ia_desactivada') && app(\App\Services\AjustesProcesamiento::class)->iaActiva(),
            'accion_clasificacion' => $clasificacion === 'ia_desactivada' ? 'Extraer metadatos' : 'Reintentar clasificación',
            'clasificacion' => $clasificacion, 'sin_transcripcion' => $sinTranscripcion, 'uuid' => $documento->uuid, 'estado' => $documento->estado_procesamiento,
            'pdf_disponible' => $documento->estado_procesamiento === 'completado' && $documento->ruta_pdf !== null,
            'numero_paginas' => $documento->numero_paginas, 'metodos' => $documento->metodos_extraccion,
            'duracion_ms' => $sinTranscripcion && !$duracion ? null : $duracion, 'error' => $detalleError,
            'metodo_etiqueta' => \App\Support\TextoInterfaz::metodo($metodo),
            'error_publico' => \App\Support\TextoInterfaz::mensaje($detalleError),
            'puede_encolar' => $documento->estado_procesamiento === 'error' || ($documento->estado_procesamiento === 'pendiente' && $documento->solicitud_uuid === null)];
    }
}
