<?php
namespace App\Http\Controllers;

use App\Jobs\MejorarTranscripcion;
use App\Models\DocumentoPrueba;
use App\Services\AjustesProcesamiento;
use App\Services\ArchivoDocumental;
use App\Services\TranscripcionDocumento;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TranscripcionDocumentoController extends Controller
{
    public function guardar(Request $request,DocumentoPrueba $documento,TranscripcionDocumento $texto)
    {
        $data=$request->validate(['huella'=>'required|string|size:64','recorrido'=>'required|accepted','decision'=>'required|in:correcta,mejorar','pagina'=>'sometimes|integer|min:1|max:'.$documento->numero_paginas]);
        DB::transaction(function()use($request,$documento,$texto,$data){
            $doc=DocumentoPrueba::whereKey($documento->id)->lockForUpdate()->firstOrFail();
            abort_unless($doc->estado_procesamiento==='completado' && $texto->requiereRevision($doc),409,'Este documento no requiere una nueva revisión de lectura.');
            abort_unless(hash_equals($texto->huella($doc),$data['huella']),409,'El texto cambió. Recarga la página y revisa la última lectura.');
            $ultima=$texto->ultimaLectura($doc);
            abort_if($ultima && in_array($ultima->estado,['en_cola','procesando']),409,'La nueva lectura sigue en proceso. Espera a que termine.');
            if($data['decision']==='correcta'){
                $paginas=$texto->paginas($doc);
                if(count($paginas)!==$doc->numero_paginas || collect($paginas)->contains(fn($p)=>trim($p['texto'])==='')) {
                    throw ValidationException::withMessages(['decision'=>'Falta texto en una página. Solicita una nueva lectura antes de continuar.']);
                }
                if(collect($paginas)->contains(fn($p)=>$p['ilegible']))throw ValidationException::withMessages(['decision'=>'Hay partes ilegibles. Comprueba el original y corrige esas partes, o solicita otra lectura antes de continuar.']);
                $texto->confirmar($doc,$request->user()->id);
                app(ArchivoDocumental::class)->registrar('transcripcion_confirmada',$doc->id,$request->user()->id,null,['paginas'=>$doc->numero_paginas]);
                $meta=DB::table('metadatos_documentales')->where('documento_id',$doc->id)->where('componente','documento')->first();
                $diagnostico=json_decode($meta?->diagnostico??'{}',true);
                $contenido=collect($paginas)->map(fn($p)=>"[Página {$p['numero']}]\n{$p['texto']}")->implode("\n\n");
                if(!$meta?->automaticos || (isset($diagnostico['hash_texto']) && !hash_equals($diagnostico['hash_texto'],hash('sha256',$contenido)))) {
                    app(\App\Services\ColaClasificacion::class)->encolar($doc);
                }
                return;
            }
            $ajustes=app(AjustesProcesamiento::class);
            if(!$ajustes->tieneClaveGemini())throw ValidationException::withMessages(['decision'=>'Configura la clave de Gemini en Configuración → Inteligencia artificial para mejorar la lectura.']);
            $evaluacion=app(\App\Services\RevisionAutomaticaTranscripcion::class)->evaluar($texto->paginas($doc));
            $seleccion=$evaluacion['paginas']?:[(int)($data['pagina']??1)];
            if(count($seleccion)>config('gemini.lectura_max_paginas'))throw ValidationException::withMessages(['decision'=>'La mejora admite hasta '.config('gemini.lectura_max_paginas').' páginas afectadas por solicitud.']);
            if(DB::table('lecturas_nube')->where('documento_id',$doc->id)->count()>=config('gemini.lectura_max_intentos'))throw ValidationException::withMessages(['decision'=>'Este documento alcanzó el límite de intentos de mejora. Revisa el original o carga una imagen más clara.']);
            $id=DB::table('lecturas_nube')->insertGetId([
                'solicitud'=>(string)Str::uuid(),'documento_id'=>$doc->id,'usuario_id'=>$request->user()->id,'estado'=>'en_cola',
                'huella_origen'=>$data['huella'],'modelo'=>$ajustes->modeloGemini(),
                'entrada'=>json_encode(['paginas'=>$seleccion,'referencias'=>collect($texto->paginas($doc))->mapWithKeys(fn($p)=>[$p['numero']=>$p['referencia_id']])->all()],JSON_THROW_ON_ERROR),
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            DB::table('documentos_prueba')->where('id',$doc->id)->update(['transcripcion_confirmada_hash'=>null,'transcripcion_confirmada_at'=>null,'transcripcion_confirmada_por'=>null]);
            DB::afterCommit(fn()=>MejorarTranscripcion::dispatch($id));
            app(ArchivoDocumental::class)->registrar('lectura_nube_solicitada',$doc->id,$request->user()->id,null,['paginas'=>$seleccion]);
        });
        $destino=['documento'=>$documento];
        if($data['decision']==='correcta')$destino['esperar']=1;
        return to_route('documentos.revision',$destino)->with('status',$data['decision']==='correcta'?'Lectura confirmada. Estamos preparando los datos del documento.':'Nueva lectura solicitada. El documento permanece sin archivar.');
    }

    public function estado(DocumentoPrueba $documento,TranscripcionDocumento $texto)
    {
        $run=$texto->ultimaLectura($documento);
        return response()->json(['estado'=>$run?->estado??'sin_solicitud'])->header('Cache-Control','private, no-store');
    }
}
