<?php
namespace App\Http\Controllers;
use App\Services\BusquedaSemantica;
use App\Services\ArchivoDocumental;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class IndiceBusquedaController extends Controller
{
    public function index()
    {
        $base=DB::table('documentos_prueba as d')->where('d.estado_procesamiento','completado')->leftJoin('indices_busqueda as i','i.documento_id','=','d.id')->whereNull('d.deleted_at');
        $estados=$base->select('i.estado')->selectRaw('COUNT(*) AS cantidad')->groupBy('i.estado')->get();
        $activa=app(BusquedaSemantica::class)->activa();
        return response()->view('administracion.busqueda',compact('estados','activa'))->header('Cache-Control','private, no-store');
    }
    public function guardar(Request $request,BusquedaSemantica $busqueda)
    {
        $request->validate(['activa'=>'sometimes|boolean']);
        $activa=$request->boolean('activa');
        $anterior=$busqueda->activa();
        DB::transaction(function()use($request,$activa,$anterior){
            DB::table('ajustes_procesamiento')->updateOrInsert(['clave'=>'busqueda_inteligente'],['activo'=>$activa]);
            app(ArchivoDocumental::class)->registrar('busqueda_inteligente_configurada',null,$request->user()->id,['activa'=>$anterior],['activa'=>$activa]);
        });
        $pendientes=$activa&&!$anterior?$busqueda->sincronizar():0;
        $mensaje=$activa?'Búsqueda inteligente activada.'.($pendientes?' '.$pendientes.' documentos en espera para prepararse.':''):'Búsqueda inteligente desactivada. Los documentos nuevos no se prepararán hasta que vuelvas a activarla.';
        return to_route('configuracion.busqueda')->with('status',$mensaje);
    }
    public function preparar(Request $request,BusquedaSemantica $busqueda)
    {
        $request->validate(['confirmacion'=>'required|accepted']);
        abort_unless($busqueda->activa(),409,'Activa la búsqueda inteligente para preparar los documentos.');
        $ids=DB::table('documentos_prueba as d')->where('d.estado_procesamiento','completado')->whereNull('d.deleted_at')->orderBy('d.id')->limit(501)->pluck('d.id');
        abort_if($ids->count()>500,422,'Para más de 500 documentos, usa documentos:indexar-busqueda por lotes desde la consola.');
        DB::transaction(function()use($ids,$busqueda,$request){
            foreach($ids as $id)$busqueda->encolar($id);
            app(ArchivoDocumental::class)->registrar('indice_busqueda_solicitado',null,$request->user()->id,null,['documentos'=>$ids->count()]);
        });
        return to_route('configuracion.busqueda')->with('status',$ids->isEmpty()?'No hay documentos con lectura terminada para preparar.':$ids->count().' documentos en espera para preparar la búsqueda.');
    }
}
