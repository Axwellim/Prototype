<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class Administrador
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->user()?->esAdministrador(),403,'Esta operación requiere el rol administrador.');
        if($request->user()->accesoLimitado()){
            abort_unless($request->routeIs('documentos.*','archivo.*','estadisticas','historial-actividad'),403,'Esta configuración requiere una cuenta con acceso a todas las comisiones.');
            $doc=$request->route('documento');
            if($doc instanceof \App\Models\DocumentoPrueba)abort_unless($request->user()->limitarDocumentos(\App\Models\DocumentoPrueba::withTrashed()->whereKey($doc->id))->exists(),404);
        }
        return $next($request);
    }
}
