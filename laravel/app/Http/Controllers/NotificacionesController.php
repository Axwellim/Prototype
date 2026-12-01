<?php
namespace App\Http\Controllers;

use App\Services\NotificacionesBusqueda;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotificacionesController extends Controller
{
    public function index(Request $request, NotificacionesBusqueda $avisos)
    {
        $q=$avisos->visibles($request->user());
        $pendientes=(clone $q)->whereNull('n.leido_at')->count();
        $items=$q->orderByRaw('CASE WHEN n.leido_at IS NULL THEN 0 ELSE 1 END')->orderByDesc('n.id')->limit(30)
            ->leftJoin('metadatos_documentales as m',fn($j)=>$j->on('m.documento_id','=','d.id')->where('m.componente','documento'))
            ->get(['n.id','n.leido_at','n.created_at','d.uuid','m.codigo_sistema'])
            ->map(fn($n)=>['id'=>$n->id,'leido'=>(bool)$n->leido_at,'fecha'=>$n->created_at,
                'documento'=>$n->codigo_sistema?:'Código pendiente','url'=>route('archivo.ver',$n->uuid)]);
        return response()->json(['pendientes'=>$pendientes,'items'=>$items])->header('Cache-Control','private, no-store');
    }

    public function leidas(Request $request, NotificacionesBusqueda $avisos)
    {
        $datos=$request->validate(['ids'=>'required|array|max:30','ids.*'=>'required|integer|distinct']);
        $ids=$avisos->visibles($request->user())->whereIn('n.id',$datos['ids'])->pluck('n.id');
        DB::table('avisos_busqueda')->where('usuario_id',$request->user()->id)->whereIn('id',$ids)->whereNull('leido_at')->update(['leido_at'=>now()]);
        return response()->noContent();
    }
}
