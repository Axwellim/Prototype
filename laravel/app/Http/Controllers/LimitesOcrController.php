<?php

namespace App\Http\Controllers;

use App\Services\ArchivoDocumental;
use App\Services\LimitesOcr;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LimitesOcrController extends Controller
{
    public function estado(Request $request)
    {
        $datos=$request->validate(['activo'=>'required|boolean']);
        DB::transaction(function()use($request,$datos){
            $antes=app(\App\Services\AjustesProcesamiento::class)->ocrActivo();
            DB::table('ajustes_procesamiento')->updateOrInsert(['clave'=>'ocr_habilitado'],['activo'=>(bool)$datos['activo']]);
            app(ArchivoDocumental::class)->registrar('ocr_configurado',null,$request->user()->id,['activo'=>$antes],['activo'=>(bool)$datos['activo']]);
        });
        return to_route('configuracion.ocr')->with('status',$datos['activo']?'OCR activado. Puedes cargar PDF, imágenes o tomar fotos.':'OCR desactivado. Las nuevas cargas admiten solo PDF y extraen su texto digital.');
    }

    public function index(LimitesOcr $limites)
    {
        return response()->view('administracion.configuracion-ocr', [
            'limites' => $limites->valores(), 'version' => $limites->version(),
            'maxMb' => (int) floor(config('documentos.upload_ceiling_kb') / 1024),
            'maxTarea' => (int) config('queue.connections.documentos.retry_after') - 61,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function guardar(Request $request, LimitesOcr $limites)
    {
        $maxMb = (int) floor(config('documentos.upload_ceiling_kb') / 1024);
        $maxTarea = (int) config('queue.connections.documentos.retry_after') - 61;
        $datos = $request->validate([
            'max_upload_mb' => 'required|integer|min:1|max:'.$maxMb,
            'http_timeout' => 'required|integer|min:10|max:'.($maxTarea - 16),
            'job_timeout' => 'required|integer|min:26|max:'.$maxTarea,
            'version' => 'required|string|size:64',
        ], [
            'required' => 'Completa el campo :attribute.',
            'integer' => 'Introduce un número entero en :attribute.',
            'min.numeric' => 'El campo :attribute debe ser al menos :min.',
            'max.numeric' => 'El campo :attribute admite como máximo :max.',
        ], ['max_upload_mb'=>'tamaño máximo (MB)', 'http_timeout'=>'tiempo de respuesta', 'job_timeout'=>'tiempo de la tarea']);
        if ($datos['job_timeout'] <= $datos['http_timeout'] + 15) {
            throw ValidationException::withMessages(['job_timeout'=>'El tiempo de la tarea debe superar el tiempo de respuesta en al menos 16 segundos.']);
        }
        DB::transaction(function () use ($request, $datos, $limites) {
            DB::table('control_usuarios')->where('id',1)->lockForUpdate()->first();
            if (!hash_equals($limites->version(), $datos['version'])) {
                throw ValidationException::withMessages(['version'=>'Los límites cambiaron mientras los editabas. Recarga esta pantalla.']);
            }
            $antes = $limites->valores();
            $nuevos = ['max_upload_kb'=>$datos['max_upload_mb'] * 1024,
                'http_timeout'=>(int)$datos['http_timeout'], 'job_timeout'=>(int)$datos['job_timeout']];
            DB::table('ajustes_procesamiento')->updateOrInsert(['clave'=>'limites_ocr'],
                ['activo'=>true,'valor'=>json_encode($nuevos, JSON_THROW_ON_ERROR)]);
            app(ArchivoDocumental::class)->registrar('limites_ocr_actualizados', null, $request->user()->id, $antes, $nuevos);
        });
        return to_route('configuracion.ocr')->with('status','Límites OCR guardados. Se aplican a las nuevas cargas y los nuevos reintentos.');
    }
}
