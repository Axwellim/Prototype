<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CuentaActiva
{
    public function handle(Request $request, Closure $next)
    {
        if ($usuario=$request->user()) {
            // Consultar de nuevo: también revoca sesiones abiertas antes del cambio.
            $usuario->refresh();
            $version=$request->session()->get('version_acceso');
            if (!$usuario->activo || (int)($version??1)!==(int)$usuario->version_acceso) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                return to_route('login')->withErrors(['username'=>'Tu acceso cambió. Inicia sesión nuevamente o consulta al administrador.']);
            }
            $request->session()->put('version_acceso',(int)$usuario->version_acceso);
        }
        return $next($request);
    }
}
