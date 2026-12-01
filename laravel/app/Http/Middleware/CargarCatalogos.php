<?php
namespace App\Http\Middleware;

use App\Services\CatalogosInstitucionales;
use Closure;
use Illuminate\Http\Request;

class CargarCatalogos
{
    public function handle(Request $request,Closure $next)
    {
        if($request->user()) {
            app(CatalogosInstitucionales::class)->cargar();
            app(\App\Services\LimitesOcr::class)->cargar();
        }
        return $next($request);
    }
}
