<?php

namespace App\Http\Controllers;

use App\Models\DocumentoPrueba;
use App\Services\ArchivoDocumental;
use App\Services\MetadatosDocumentales;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class ArchivoDocumentalController extends Controller
{
    public function index(Request $request)
    {
        $filtros=$request->validate([
            'comision'=>['nullable',Rule::in(array_keys(config('clasificacion.comisiones')))],
            'movimiento'=>'nullable|in:Recibido,Enviado','vista'=>'nullable|in:cuadricula,lista',
            'ubicacion'=>'nullable|in:todos,pendientes,papelera','q'=>'nullable|string|max:250',
            'desde'=>'nullable|date_format:Y-m-d','hasta'=>['nullable','date_format:Y-m-d',Rule::when($request->filled('desde'),'after_or_equal:desde')],
            'comunidad'=>['nullable',Rule::in([...array_keys(config('clasificacion.comunidades')),'__sin__'])],
            'modo'=>'nullable|in:normal,inteligente',
            'buscar'=>'nullable|in:1',
        ]);
        $ubicacion=$filtros['ubicacion']??'todos';
        abort_if(! $request->user()->esAdministrador() && $ubicacion!=='todos',403);
        $busquedaActiva=app(\App\Services\BusquedaSemantica::class)->activa();
        $busquedaDirecta=$ubicacion==='todos' && !empty($filtros['comision']);
        $modoPreferido=$ubicacion!=='papelera' && $request->user()->prefiere_busqueda_inteligente ? 'inteligente' : 'normal';
        $inteligente=$busquedaActiva&&($busquedaDirecta || ($filtros['modo']??$modoPreferido)==='inteligente');
        if($inteligente && $ubicacion==='papelera')throw \Illuminate\Validation\ValidationException::withMessages(['modo'=>'La búsqueda inteligente está disponible en el archivo activo.']);
        $consulta=DB::table('documentos_prueba as d')->leftJoin('archivos_documentales as a','a.documento_id','=','d.id')
            ->leftJoin('metadatos_documentales as m',function($join){$join->on('m.documento_id','=','d.id')->whereRaw("m.componente = CASE WHEN d.tipo_registro = 'invitacion' THEN 'invitacion' ELSE 'documento' END");});
        if($request->user()->esAdministrador())$request->user()->limitarDocumentos($consulta,'d.id');
        else $request->user()->limitarComisiones($consulta);
        if(!empty($filtros['comision']))abort_unless(in_array($filtros['comision'],$request->user()->comisionesVisibles(),true),403);
        if ($ubicacion==='papelera') $consulta->whereNotNull('d.deleted_at');
        else $consulta->whereNull('d.deleted_at');
        if ($ubicacion==='pendientes') $consulta->whereNull('a.documento_id')->where('d.estado_procesamiento','!=','cancelado');
        elseif ($ubicacion==='todos') $consulta->whereNotNull('a.documento_id');
        $comision=$filtros['comision']??null;
        $mostrarResultados=$ubicacion!=='todos' || $request->filled('buscar')
            || collect(['movimiento','q','desde','hasta','comunidad'])->contains(fn($campo)=>$request->filled($campo));
        if (!$mostrarResultados) $consulta->whereRaw('1=0');
        $campoComision=$ubicacion==='pendientes'?'m.automaticos->comision':'a.comision';
        $campoMovimiento=$ubicacion==='pendientes'?'m.automaticos->tipo_movimiento':'a.tipo_movimiento';
        if ($comision) $consulta->where($campoComision,$comision);
        if ($filtros['movimiento']??null) $consulta->where($campoMovimiento,$filtros['movimiento']);
        if (($filtros['comunidad']??null)==='__sin__') $consulta->whereNull(($ubicacion==='pendientes'?'m.automaticos->comunidad':'a.comunidad'));
        elseif ($filtros['comunidad']??null) $consulta->where(($ubicacion==='pendientes'?'m.automaticos->comunidad':'a.comunidad'),$filtros['comunidad']);
        foreach(['desde'=>'>=','hasta'=>'<='] as $filtro=>$operador) {
            if(!($filtros[$filtro]??null))continue;
            if($ubicacion!=='pendientes')$consulta->where('a.fecha_documento',$operador,$filtros[$filtro]);
            else $consulta->where(function($query)use($operador,$filtros,$filtro){
                $query->where('m.automaticos->fecha_documento',$operador,$filtros[$filtro])
                    ->orWhere(function($sinFecha)use($operador,$filtros,$filtro){
                        $sinFecha->whereNull('m.automaticos->fecha_documento')->whereDate('d.fecha_carga',$operador,$filtros[$filtro]);
                    });
            });
        }
        $q=trim($filtros['q']??'');$coincidencias=[];$omitidos=0;$errorBusqueda=null;
        if ($q && !$inteligente) {
            $patron='%'.str_replace(['!','%','_'],['!!','!%','!_'],mb_strtolower($q)).'%';
            $consulta->where(function($query)use($patron){
                foreach(['m.codigo_sistema','a.comision','a.tipo_movimiento','a.fecha_documento','a.comunidad','a.tipo_documental','a.numero_documento','a.resumen'] as $campo) {
                    $query->orWhereRaw("LOWER(CAST($campo AS TEXT)) LIKE ? ESCAPE '!'",[$patron]);
                }
            });
        }
        if($inteligente && $q){
            try{
                $ids=(clone $consulta)->orderBy('d.id')->limit(config('busqueda.max_candidatos')+1)->pluck('d.id')->all();
                $resultado=app(\App\Services\BusquedaSemantica::class)->buscar($ids,$q);
                $coincidencias=$resultado['coincidencias'];$omitidos=$resultado['omitidos'];
                $consulta->whereIn('d.id',array_keys($coincidencias));
                if($coincidencias){
                    $orden='CASE d.id ';$parametros=[];
                    foreach(array_keys($coincidencias) as $puesto=>$id){$orden.='WHEN ? THEN '.$puesto.' ';$parametros[]=$id;}
                    $consulta->orderByRaw($orden.'END',$parametros);
                }
            }catch(\App\Exceptions\BusquedaNoDisponible $e){$errorBusqueda=$e->getMessage();$consulta->whereRaw('1=0');}
        }
        $documentos=$consulta->select('d.id','d.uuid','d.nombre_original','d.estado_procesamiento','d.numero_paginas','d.tipo_registro','d.fecha_carga','d.ruta_pdf',
            $campoComision.' as comision',$campoMovimiento.' as tipo_movimiento','a.fecha_documento','a.comunidad','a.tipo_documental','a.numero_documento','a.resumen','a.asunto','a.archivado_at','m.codigo_sistema')
            ->orderByDesc('d.fecha_carga')->orderByDesc('d.id')->paginate(24)->withQueryString();
        $conteos=DB::table('archivos_documentales as a')->join('documentos_prueba as d','d.id','=','a.documento_id')
            ->whereNull('d.deleted_at')->select('a.comision','a.tipo_movimiento')->selectRaw('COUNT(*) AS cantidad');
        $request->user()->limitarComisiones($conteos);
        $conteos=$conteos
            ->groupBy('a.comision','a.tipo_movimiento')->get();
        return response()->view('archivo.index',compact('documentos','filtros','ubicacion','comision','conteos','inteligente','coincidencias','omitidos','errorBusqueda','mostrarResultados','busquedaActiva'))->header('Cache-Control','private, no-store');
    }

    public function show(Request $request, DocumentoPrueba $documento, MetadatosDocumentales $metadatos)
    {
        $archivo=DB::table('archivos_documentales')->where('documento_id',$documento->id)->first();
        $datos=$metadatos->exportar($documento,$documento->tipo_registro==='invitacion'?'invitacion':'documento');
        $numero=filter_var($request->query('pagina',1),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>max(1,$documento->numero_paginas??1)]]);
        abort_if($numero===false,404);
        return response()->view('archivo.ver',compact('documento','archivo','datos','numero'))->header('Cache-Control','private, no-store');
    }

    public function edit(DocumentoPrueba $documento)
    {
        abort_unless($documento->estado_procesamiento==='completado',409,'Completa el procesamiento para editar los metadatos.');
        $texto=app(\App\Services\TranscripcionDocumento::class);
        if($texto->requiereRevisionManual($documento) && !$texto->confirmada($documento))return to_route('documentos.revision',$documento);
        return response()->view('archivo.editar',compact('documento'))->header('Cache-Control','private, no-store');
    }

    public function download(DocumentoPrueba $documento)
    {
        $respuesta=app(RevisionDocumentoController::class)->original($documento);
        $nombre=$documento->codigo_archivo.'.'.$documento->tipo_archivo;
        $fallback=preg_replace('/[^A-Za-z0-9._-]/','_',\Illuminate\Support\Str::ascii($nombre));
        $respuesta->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT,$nombre,$fallback);
        return $respuesta;
    }

    public function destroy(Request $request, DocumentoPrueba $documento, ArchivoDocumental $archivo)
    {
        $request->validate(['confirmacion'=>'accepted']);
        DB::transaction(function()use($request,$documento,$archivo){
            $actual=DocumentoPrueba::whereKey($documento->id)->lockForUpdate()->firstOrFail();
            abort_if($actual->estado_procesamiento==='procesando',409,'Espera a que termine el procesamiento.');
            $actual->delete();
            $archivo->registrar('enviado_papelera',$actual->id,$request->user()->id,['activo'=>true],['activo'=>false]);
        });
        return to_route('gestion-documental')->with('status','Documento enviado a la papelera. Puedes restaurarlo; se conservan los archivos y sus revisiones.');
    }

    public function trashSelected(Request $request, ArchivoDocumental $archivo)
    {
        $datos=$request->validate([
            'confirmacion'=>'accepted',
            'documentos'=>'required|array|min:1|max:100',
            'documentos.*'=>'required|uuid|distinct',
        ]);
        $cantidad=DB::transaction(function()use($datos,$request,$archivo){
            $documentos=DocumentoPrueba::whereIn('uuid',$datos['documentos'])->orderBy('id')->lockForUpdate()->get();
            abort_unless($request->user()->limitarDocumentos(DocumentoPrueba::whereKey($documentos->modelKeys()))->count()===$documentos->count(),404);
            if($documentos->count()!==count($datos['documentos']))throw \Illuminate\Validation\ValidationException::withMessages(['documentos'=>'La selección cambió. Actualiza la página y vuelve a seleccionar los documentos.']);
            if($documentos->contains('estado_procesamiento','procesando'))throw \Illuminate\Validation\ValidationException::withMessages(['documentos'=>'Espera a que termine el procesamiento de los documentos seleccionados.']);
            foreach($documentos as $documento){
                $documento->delete();
                $archivo->registrar('enviado_papelera',$documento->id,$request->user()->id,['activo'=>true],['activo'=>false]);
            }
            return $documentos->count();
        });
        return back()->with('status', $cantidad.' documento(s) enviados a la papelera. Puedes restaurarlos desde la papelera.');
    }

    public function restore(Request $request, DocumentoPrueba $documento, ArchivoDocumental $archivo)
    {
        $request->validate(['confirmacion'=>'accepted']);
        DB::transaction(function()use($documento,$request,$archivo){
            $actual=DocumentoPrueba::withTrashed()->whereKey($documento->id)->lockForUpdate()->firstOrFail();
            abort_unless($actual->trashed(),409,'El documento ya está activo.');
            $actual->restore();
            $archivo->registrar('documento_restaurado',$actual->id,$request->user()->id,['activo'=>false],['activo'=>true]);
        });
        return to_route('gestion-documental')->with('status','Documento restaurado. Conserva su comisión, movimiento, código y revisiones.');
    }
}
