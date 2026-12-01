<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ArchivoDocumental;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class PerfilController extends Controller
{
    public function guardar(Request $request)
    {
        if (is_string($request->input('name'))) {
            $request->merge(['name' => trim($request->input('name'))]);
        }
        $datos = $request->validate([
            'name' => 'required|string|max:255',
            'version_cuenta' => 'required|integer|min:1',
            'foto' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048|dimensions:max_width=4096,max_height=4096',
            'quitar_foto' => 'nullable|boolean',
        ], [
            'name.required' => 'Introduce tu nombre.',
            'name.max' => 'El nombre admite hasta 255 caracteres.',
            'foto.image' => 'Selecciona una imagen válida.',
            'foto.mimes' => 'La foto debe ser JPG, PNG o WebP.',
            'foto.max' => 'La foto no debe superar los 2 MB.',
            'foto.dimensions' => 'La foto admite un máximo de 4096 × 4096 píxeles.',
        ]);
        if ($request->hasFile('foto') && $request->boolean('quitar_foto')) {
            throw ValidationException::withMessages(['foto' => 'Elige una foto nueva o retira la actual, sin marcar ambas opciones.']);
        }
        $nueva = null;
        $anterior = null;
        try {
            if ($request->hasFile('foto')) {
                $nueva = $request->file('foto')->store('fotos', 'perfiles');
            }
            DB::transaction(function () use ($request, $datos, $nueva, &$anterior) {
                DB::table('control_usuarios')->where('id', 1)->lockForUpdate()->first();
                $usuario = User::query()->lockForUpdate()->findOrFail($request->user()->id);
                abort_unless($usuario->activo && $usuario->version_acceso === $request->user()->version_acceso, 403);
                if ((int) $datos['version_cuenta'] !== $usuario->version_cuenta) {
                    throw ValidationException::withMessages(['version_cuenta' => 'Tu cuenta cambió mientras la editabas. Recarga Perfil antes de guardar.']);
                }
                $antes = ['usuario_id' => $usuario->id, 'nombre' => $usuario->name, 'tiene_foto' => (bool) $usuario->foto_perfil];
                $usuario->name = $datos['name'];
                if ($nueva || $request->boolean('quitar_foto')) {
                    $anterior = $usuario->foto_perfil;
                    $usuario->foto_perfil = $nueva;
                }
                if ($usuario->isDirty(['name', 'foto_perfil'])) {
                    $usuario->version_cuenta++;
                    $usuario->save();
                    app(ArchivoDocumental::class)->registrar('perfil_actualizado', null, $usuario->id, $antes,
                        ['usuario_id' => $usuario->id, 'nombre' => $usuario->name, 'tiene_foto' => (bool) $usuario->foto_perfil]);
                }
            });
        } catch (\Throwable $e) {
            if ($nueva) Storage::disk('perfiles')->delete($nueva);
            throw $e;
        }
        if ($anterior) Storage::disk('perfiles')->delete($anterior);
        return to_route('perfil')->with('status', 'Perfil actualizado.');
    }

    public function foto(Request $request)
    {
        $ruta = $request->user()->foto_perfil;
        abort_unless($ruta && Storage::disk('perfiles')->exists($ruta), 404);
        return Storage::disk('perfiles')->response($ruta, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
