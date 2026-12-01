<?php

namespace App\Http\Controllers;

use App\Models\DocumentoPrueba;
use App\Services\ColaClasificacion;
use App\Services\MetadatosDocumentales;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MetadatosDocumentoController extends Controller
{
    public function clasificar(DocumentoPrueba $documento, ColaClasificacion $cola)
    {
        abort_unless(app(\App\Services\AjustesProcesamiento::class)->iaActiva(), 409, 'Activa la extracción de metadatos en Configuración.');
        DB::transaction(function () use ($documento, $cola) {
            $actual = DocumentoPrueba::whereKey($documento->id)->lockForUpdate()->firstOrFail();
            abort_unless($actual->estado_procesamiento === 'completado' && $actual->tipo_registro !== 'invitacion', 409);
            abort_unless($cola->encolar($actual), 409, 'La clasificación ya está en cola o en curso.');
        });

        return to_route('documentos.index')->with('status', 'Clasificación encolada. Se conserva el PDF y la transcripción.');
    }

    public function analizarInvitacion(DocumentoPrueba $documento, \App\Services\AnalisisInvitacionGemini $analisis)
    {
        abort_unless($analisis->disponible(), 409, 'Configura la clave de Gemini y activa la extracción de metadatos en Configuración.');
        DB::transaction(function () use ($documento, $analisis) {
            $actual = DocumentoPrueba::whereKey($documento->id)->lockForUpdate()->firstOrFail();
            abort_unless($actual->tipo_registro === 'invitacion' && $actual->estado_procesamiento === 'completado', 409);
            abort_unless($analisis->encolar($actual), 409, 'La lectura ya está en curso o la invitación ya fue revisada.');
        });

        return to_route('documentos.revision', $documento)->with('status', 'Lectura de la invitación en cola.');
    }

    /** Reintenta la separación de los documentos independientes de una carga. */
    public function composicion(Request $request, DocumentoPrueba $documento, \App\Services\ComposicionDocumental $composicion)
    {
        $request->validate(['opcion'=>'required|in:dividir','confirmacion'=>'accepted']);
        DB::transaction(function()use($documento,$composicion){
            $doc=DocumentoPrueba::whereKey($documento->id)->lockForUpdate()->firstOrFail();
            abort_unless($composicion->pendiente($doc),409);
            $doc->forceFill(['composicion'=>array_merge($doc->composicion,['separacion_estado'=>null])])->save();
            $composicion->encolarSeparacion($doc);
        });
        return to_route('documentos.revision',$documento)->with('status','Se están preparando los documentos independientes de esta carga.');
    }

    public function descargar(Request $request, DocumentoPrueba $documento, MetadatosDocumentales $servicio)
    {
        $componente = $request->query('componente', $documento->tipo_registro === 'invitacion' ? 'invitacion' : 'documento');
        abort_unless(in_array($componente, ['documento', 'invitacion'], true), 404);
        abort_if($componente === 'invitacion' && $documento->tipo_registro !== 'invitacion' && ! $documento->invitacion_nombre, 404);
        abort_if($componente === 'documento' && $documento->tipo_registro === 'invitacion', 404);

        $datos = $servicio->exportar($documento, $componente);
        if ($request->query('vista') === 'ia') {
            abort_unless($componente === 'documento' && $datos['evaluacion']['automaticos'] !== null, 409, 'Aún no hay una predicción válida.');
            $datos = $datos['evaluacion']['automaticos'];
        }

        return response()->json($datos, 200, [
            'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'attachment; filename="'.$documento->codigo_archivo.'.metadatos.json"',
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    public function guardar(Request $request, DocumentoPrueba $documento, MetadatosDocumentales $servicio)
    {
        abort_unless($documento->estado_procesamiento === 'completado', 409);
        $data = $request->validate([
            'revision_id' => 'present|nullable|integer|min:1',
            'comision' => ['required', Rule::in(array_keys(config('clasificacion.comisiones')))],
            'tipo_movimiento' => 'required|in:Recibido,Enviado',
            'fecha_documento' => 'nullable|date_format:Y-m-d|after_or_equal:1900-01-01|before_or_equal:9999-12-31',
            'comunidad' => ['nullable', Rule::in(array_merge(array_keys(config('clasificacion.comunidades')), ['Imantag']))],
            'tipo_documental' => ['nullable',Rule::in(app(\App\Services\TiposDocumentales::class)->nombres())], 'numero_documento' => 'nullable|string|max:255',
            'asunto' => 'nullable|string|max:2000', 'resumen' => 'nullable|string|max:6000',
            'remitente' => 'nullable|string|max:1000', 'destinatario' => 'nullable|string|max:1000',
            'composicion' => 'nullable|in:oficio',
        ]);
        DB::transaction(function () use ($documento, $request, $data, $servicio) {
            abort_unless(in_array($data['comision'],$request->user()->comisionesVisibles(),true),403,'No tienes acceso a la comisión de destino.');
            $actual = DocumentoPrueba::whereKey($documento->id)->lockForUpdate()->firstOrFail();
            abort_unless($actual->estado_procesamiento === 'completado', 409);
            $composicion = app(\App\Services\ComposicionDocumental::class);
            if ($composicion->pendiente($actual)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['composicion'=>
                    'Espera a que se separen las instancias de Oficio e Invitación antes de guardar sus datos.']);
            }

            $texto=app(\App\Services\TranscripcionDocumento::class);
            if($texto->requiereRevisionManual($actual) && !$texto->confirmada($actual)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['transcripcion'=>'Revisa y confirma primero la transcripción completa antes de guardar los datos del documento.']);
            }
            $lectura=$texto->ultimaLectura($actual);
            abort_if($lectura && in_array($lectura->estado,['en_cola','procesando']),409,'Espera a que termine la nueva lectura antes de guardar.');
            $componente = $actual->tipo_registro === 'invitacion' ? 'invitacion' : 'documento';
            DB::table('metadatos_documentales')->insertOrIgnore([
                'documento_id' => $actual->id, 'componente' => $componente, 'estado' => 'pendiente_modelo',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $registro = DB::table('metadatos_documentales')->where('documento_id', $actual->id)->where('componente', $componente)->lockForUpdate()->first();
            $revisionAnterior = DB::table('revisiones_metadatos')->where('metadato_id', $registro->id)->latest('id')->first();
            $ultima = $revisionAnterior?->id;
            abort_unless((int) $ultima === (int) ($data['revision_id'] ?? 0), 409, 'Otra persona modificó los metadatos. Recarga antes de guardar.');
            $anteriores = $revisionAnterior ? json_decode($revisionAnterior->valores, true, 512, JSON_THROW_ON_ERROR)
                : ($registro->automaticos ? json_decode($registro->automaticos, true, 512, JSON_THROW_ON_ERROR) : []);
            $valores = array_merge(array_fill_keys(array_keys(config('clasificacion.campos')), null),
                array_intersect_key($anteriores, config('clasificacion.campos')),
                array_intersect_key($data, config('clasificacion.campos')));
            if ($valores['comunidad'] === 'Imantag') {
                $valores['comunidad'] = 'Casco Parroquial';
            }
            $valores['tipo_documental'] = $valores['tipo_documental'] ?: ($anteriores['tipo_documental'] ?? 'Oficio');
            $fecha = $valores['fecha_documento'] ?: $actual->fecha_carga->format('Y-m-d');
            $comunidad = config('clasificacion.comunidades')[$valores['comunidad']] ?? 'SCO';
            $comision = config('clasificacion.comisiones')[$valores['comision']];
            $codigo = $registro->codigo_sistema;
            // Identidad estable: una corrección o traslado no regenera el código existente.
            $codigo ??= $servicio->codigo($fecha, $comunidad, $comision, $valores['numero_documento']);
            $revision = DB::table('revisiones_metadatos')->insertGetId([
                'metadato_id' => $registro->id, 'usuario_id' => $request->user()->id,
                'valores' => json_encode(array_merge($valores, ['codigo_sistema' => $codigo]), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('metadatos_documentales')->where('id', $registro->id)->update(['codigo_sistema' => $codigo, 'estado' => 'revisado', 'updated_at' => now()]);
            if ($componente === 'documento') $servicio->heredarMovimientoInvitacion($actual, $valores['tipo_movimiento']);
            $archivo=app(\App\Services\ArchivoDocumental::class);
            $archivado=DB::table('archivos_documentales')->where('documento_id',$actual->id)->exists();
            $archivo->sincronizar($actual,$valores,$revision);
            $archivo->registrar($archivado?'metadatos_editados':'documento_archivado',$actual->id,$request->user()->id,
                $anteriores,array_merge($valores,['codigo_sistema'=>$codigo]));
        });

        if ($request->input('origen') === 'archivo') {
            return to_route('archivo.ver',$documento)->with('status','Cambios guardados. La carpeta virtual se actualizó y el código documental se conserva.');
        }
        return to_route('documentos.revision', $documento)->with('status', 'Metadatos guardados y documento archivado en su comisión. El resultado automático se conserva por separado.');
    }
}
