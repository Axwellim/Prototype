<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ActividadDocumentalController extends Controller
{
    public function index(Request $request)
    {
        $acciones=['documento_archivado','metadatos_editados','transcripcion_corregida','enviado_papelera','documento_restaurado','composicion_decidida','documento_dividido','documento_separado','referencia_confirmada','referencia_retirada','usuario_creado','usuario_actualizado','perfil_actualizado','limites_ocr_actualizados','catalogo_creado','catalogo_actualizado','competencias_versionadas','indice_busqueda_solicitado','busqueda_inteligente_configurada'];
        $filtros=$request->validate(['accion'=>['nullable',Rule::in($acciones)]]);
        $consulta=DB::table('actividades_documentales as a')->leftJoin('users as u','u.id','=','a.usuario_id')
            ->leftJoin('documentos_prueba as d','d.id','=','a.documento_id')
            ->leftJoin('metadatos_documentales as m',fn($j)=>$j->on('m.documento_id','=','d.id')->whereRaw("m.componente = CASE WHEN d.tipo_registro = 'invitacion' THEN 'invitacion' ELSE 'documento' END"));
        if($filtros['accion']??null)$consulta->where('a.accion',$filtros['accion']);
        $request->user()->limitarDocumentos($consulta,'d.id');
        $actividades=$consulta->select('a.*','u.name as autor','m.codigo_sistema','d.uuid','d.deleted_at')
            ->orderByDesc('a.id')->paginate(30)->withQueryString();
        return response()->view('administracion.actividad',compact('actividades','acciones','filtros'))->header('Cache-Control','private, no-store');
    }

    public function panel(Request $request)
    {
        $datos=$request->user()->esAdministrador()?app(\App\Services\EstadisticasDocumentales::class)->estadoGlobal($request->user()):[];
        return response()->view('administracion.panel',$datos)->header('Cache-Control','private, no-store');
    }

    public function estadisticas(Request $request)
    {
        $filtros=$request->validate([
            'desde'=>'nullable|date_format:Y-m-d|after_or_equal:1900-01-01|before_or_equal:9999-12-31',
            'hasta'=>['nullable','date_format:Y-m-d','after_or_equal:1900-01-01','before_or_equal:9999-12-31',Rule::when($request->filled('desde'),'after_or_equal:desde')],
            'comision'=>['nullable',Rule::in(array_keys(config('clasificacion.comisiones')))],
            'comunidad'=>['nullable',Rule::in([...array_keys(config('clasificacion.comunidades')),'__sin__'])],
            'movimiento'=>'nullable|in:Recibido,Enviado','agrupacion'=>'nullable|in:mes,anio',
        ],['hasta.after_or_equal'=>'La fecha final debe ser igual o posterior a la inicial.','in'=>'Selecciona un valor válido para :attribute.','date_format'=>'Introduce una fecha válida en :attribute.']);
        $datos=app(\App\Services\EstadisticasDocumentales::class)->consultar($filtros,$request->user());
        if($request->expectsJson())return response()->json(['html'=>view('administracion.estadisticas-resultados',$datos+compact('filtros'))->render(),'totales'=>view('administracion.estadisticas-totales',$datos)->render()])->header('Cache-Control','private, no-store');
        return response()->view('administracion.estadisticas',$datos+compact('filtros'))->header('Cache-Control','private, no-store');
    }
}
