<?php

namespace App\Http\Controllers;

use App\Services\AjustesProcesamiento;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class DebugProcesamientoController extends Controller
{
    public function guardar(Request $request, AjustesProcesamiento $ajustes)
    {
        $validador = Validator::make($request->all(), [
            'metadatos_ia' => 'required|boolean',
            'proveedor_ia' => ['sometimes', Rule::in(['local', 'gemini'])],
            'modelo_gemini' => ['sometimes', Rule::in(array_keys(config('gemini.modelos')))],
            'gemini_api_key' => ['nullable', 'string', 'min:20', 'max:512', 'regex:/\A[A-Za-z0-9_.-]+\z/'],
        ], [
            'gemini_api_key.regex' => 'La clave contiene espacios o caracteres no admitidos. Copia únicamente la clave de acceso.',
            'gemini_api_key.min' => 'La clave parece incompleta. Copia la clave de acceso completa.',
            'gemini_api_key.max' => 'La clave es demasiado larga. Copia únicamente la clave de acceso.',
            'gemini_api_key.string' => 'Introduce una clave de acceso válida.',
            'proveedor_ia.in' => 'Selecciona Ollama local o Gemini en la nube.',
            'modelo_gemini.in' => 'Selecciona uno de los modelos de Gemini disponibles.',
            'metadatos_ia.boolean' => 'Elige si deseas activar la extracción de metadatos con IA.',
        ]);
        $validador->after(function ($validacion) use ($request, $ajustes) {
            if ($request->boolean('metadatos_ia') && $request->input('proveedor_ia', $ajustes->proveedor()) === 'gemini'
                && ! $request->filled('gemini_api_key') && ! $ajustes->tieneClaveGemini()) {
                $validacion->errors()->add('gemini_api_key', 'Introduce la clave de acceso para activar Gemini.');
            }
        });
        if ($validador->fails()) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Revisa los datos de configuración e inténtalo de nuevo.', 'errors' => $validador->errors()], 422)
                : back()->withErrors($validador)->withInput($request->except('gemini_api_key'));
        }
        $datos = $validador->validated();
        $activo = (bool) $datos['metadatos_ia'];
        DB::transaction(function () use ($datos, $activo, $ajustes) {
            $ajustes->guardarProveedor($datos['proveedor_ia'] ?? $ajustes->proveedor(), $datos['modelo_gemini'] ?? $ajustes->modeloGemini(), $datos['gemini_api_key'] ?? null);
            $ajustes->guardar($activo);
        });

        return back()->with('status', $activo
            ? 'Análisis de documentos activado con '.($ajustes->proveedor() === 'gemini' ? 'Gemini (nube).' : 'Ollama (local).')
            : 'IA desactivada. Se conservarán la transcripción y el PDF.');
    }
}
