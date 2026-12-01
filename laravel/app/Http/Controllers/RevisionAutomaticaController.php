<?php
namespace App\Http\Controllers;

use App\Services\AjustesProcesamiento;
use App\Services\ArchivoDocumental;
use App\Services\RevisionAutomaticaTranscripcion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RevisionAutomaticaController extends Controller
{
    public function index(RevisionAutomaticaTranscripcion $revision)
    {
        return response()->view('administracion.revision-automatica',['activa'=>$revision->activa()])->header('Cache-Control','private, no-store');
    }

    public function guardar(Request $request,AjustesProcesamiento $ajustes)
    {
        $request->validate(['activa'=>'sometimes|boolean']);
        $activa=$request->boolean('activa');
        if ($activa && !$ajustes->tieneClaveGemini()) {
            throw ValidationException::withMessages(['activa'=>'Guarda primero la clave de Gemini en Inteligencia artificial para poder mejorar las lecturas que lo necesiten.']);
        }
        DB::transaction(function()use($request,$activa){
            $anterior=app(RevisionAutomaticaTranscripcion::class)->activa();
            DB::table('ajustes_procesamiento')->updateOrInsert(['clave'=>'revision_automatica_transcripcion'],['activo'=>$activa]);
            app(ArchivoDocumental::class)->registrar('revision_automatica_configurada',null,$request->user()->id,['activa'=>$anterior],['activa'=>$activa]);
        });
        return to_route('configuracion.revision-automatica')->with('status','Configuración guardada. La confirmación manual depende ahora del modo seleccionado.');
    }
}
