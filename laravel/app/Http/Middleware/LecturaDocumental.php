<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LecturaDocumental
{
    public function handle(Request $request, Closure $next)
    {
        if($request->user()?->esAdministrador() && $request->user()->accesoLimitado()){
            $doc=$request->route('documento');
            abort_unless($doc instanceof \App\Models\DocumentoPrueba && $request->user()->limitarDocumentos(\App\Models\DocumentoPrueba::whereKey($doc->id))->exists(),404);
        }
        if (! $request->user()?->esAdministrador()) {
            $doc=$request->route('documento');
            abort_unless($doc instanceof \App\Models\DocumentoPrueba && ! $doc->trashed()
                && $request->user()->limitarComisiones(DB::table('archivos_documentales as a')->where('a.documento_id',$doc->id))->exists(),404);
        }
        return $next($request);
    }
}
