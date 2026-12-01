<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class SesionController extends Controller
{
    public function create()
    {
        return response()->view('auth.login')->header('Cache-Control','private, no-store');
    }

    public function store(Request $request)
    {
        if (is_string($request->input('username'))) {
            $request->merge(['username'=>strtolower(trim($request->input('username')))]);
        }
        $credentials = $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/\A[a-z0-9][a-z0-9._-]*\z/'],
            'password' => ['required', 'string', 'max:1024'],
        ], ['username.required'=>'Introduce tu nombre de usuario.', 'username.regex'=>is_string($request->input('username')) && str_contains($request->input('username'),'@')?'Introduce tu nombre de usuario, no tu correo electrónico.':'Introduce un usuario válido.',
            'username.min'=>'El usuario debe tener al menos 3 caracteres.', 'username.max'=>'El usuario admite hasta 50 caracteres.',
            'password.required' => 'Introduce tu contraseña.']);
        if (! Auth::attempt($credentials + ['activo'=>true])) {
            throw ValidationException::withMessages(['username' => 'El usuario o la contraseña no son correctos.']);
        }
        $request->session()->regenerate();
        $request->session()->put('version_acceso',(int)$request->user()->version_acceso);

        return redirect()->intended(route($request->user()->esAdministrador() ? 'documentos.index' : 'gestion-documental'));
    }

    public function destroy(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login');
    }
}
