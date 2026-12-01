<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;

class EstadisticasDocumentales
{
    public function consultar(array $filtros, ?\App\Models\User $usuario=null): array
    {
        $consulta=DB::table('archivos_documentales as a')->join('documentos_prueba as d','d.id','=','a.documento_id')->whereNull('d.deleted_at');
        $usuario?->limitarComisiones($consulta);
        if($filtros['desde']??null)$consulta->where('a.fecha_documento','>=',$filtros['desde']);
        if($filtros['hasta']??null)$consulta->where('a.fecha_documento','<=',$filtros['hasta']);
        if($filtros['comision']??null)$consulta->where('a.comision',$filtros['comision']);
        if($filtros['movimiento']??null)$consulta->where('a.tipo_movimiento',$filtros['movimiento']);
        if(($filtros['comunidad']??null)==='__sin__')$consulta->whereNull('a.comunidad');
        elseif($filtros['comunidad']??null)$consulta->where('a.comunidad',$filtros['comunidad']);
        $longitud=($filtros['agrupacion']??'mes')==='anio'?4:7;
        // Todas las distribuciones usan la misma proyección; unir el historial duplicaría documentos.
        $periodo="SUBSTR(CAST(a.fecha_documento AS TEXT), 1, $longitud)";
        $filas=$consulta->select('a.comision','a.tipo_movimiento','a.comunidad','a.tipo_documental')->selectRaw("$periodo AS periodo, COUNT(*) AS cantidad")
            ->groupBy('a.comision','a.tipo_movimiento','a.comunidad','a.tipo_documental')->groupByRaw($periodo)->get();
        $total=0;$porComision=[];$porComunidad=[];$porTipo=[];$porPeriodo=[];
        foreach($filas as $fila){
            $n=(int)$fila->cantidad;$total+=$n;$comunidad=$fila->comunidad??'__sin__';
            $porComision[$fila->comision]=($porComision[$fila->comision]??0)+$n;
            $porComunidad[$comunidad]=($porComunidad[$comunidad]??0)+$n;
            $porTipo[$fila->tipo_documental]=($porTipo[$fila->tipo_documental]??0)+$n;
            $porPeriodo[$fila->periodo]=($porPeriodo[$fila->periodo]??0)+$n;
        }
        arsort($porComision);arsort($porComunidad);arsort($porTipo);ksort($porPeriodo);
        $periodosOmitidos=max(0,count($porPeriodo)-24);
        $periodos=collect(array_slice($porPeriodo,-24,null,true))->map(fn($n,$etiqueta)=>['etiqueta'=>$etiqueta,'cantidad'=>$n])->values();
        $comisiones=collect($porComision)->map(fn($n,$etiqueta)=>['etiqueta'=>$etiqueta,'cantidad'=>$n])->values();
        $comunidades=collect($porComunidad)->map(fn($n,$etiqueta)=>['etiqueta'=>$etiqueta==='__sin__'?'Sin comunidad':$etiqueta,'cantidad'=>$n,'valor'=>$etiqueta])->values();
        $tipos=collect($porTipo)->map(fn($n,$etiqueta)=>['etiqueta'=>$etiqueta,'cantidad'=>$n])->values();
        $distribucion=$filas->groupBy(fn($f)=>$f->comision.'|'.$f->tipo_movimiento)->map(fn($grupo)=>(object)[
            'comision'=>$grupo->first()->comision,'tipo_movimiento'=>$grupo->first()->tipo_movimiento,'cantidad'=>$grupo->sum('cantidad')])->values();
        $recibidos=(int)$distribucion->where('tipo_movimiento','Recibido')->sum('cantidad');
        $enviados=(int)$distribucion->where('tipo_movimiento','Enviado')->sum('cantidad');
        $movimientos=empty($filtros['movimiento'])?['Recibido','Enviado']:[$filtros['movimiento']];
        $seriesComisiones=collect($movimientos)->map(fn($movimiento)=>[
            'label'=>$movimiento==='Recibido'?'Recibidos':'Enviados',
            'data'=>$comisiones->map(fn($fila)=>(int)$distribucion->where('comision',$fila['etiqueta'])->where('tipo_movimiento',$movimiento)->sum('cantidad'))->all(),
            'backgroundColor'=>$movimiento==='Recibido'?'#267568':'#638dd3',
        ])->all();
        return compact('total','distribucion','comisiones','comunidades','tipos','periodos','periodosOmitidos','recibidos','enviados','seriesComisiones');
    }

    /** Indicadores globales del panel: no dependen de filtros por fecha documental. */
    public function estadoGlobal(?\App\Models\User $usuario=null): array
    {
        $q=DB::table('documentos_prueba')->whereNull('deleted_at');$usuario?->limitarDocumentos($q);
        $estados=$q->select('estado_procesamiento','tipo_registro')->selectRaw('COUNT(*) AS cantidad')->groupBy('estado_procesamiento','tipo_registro')->get();
        $ocr=$estados->where('tipo_registro','!=','invitacion')->groupBy('estado_procesamiento')->map->sum('cantidad');
        $sinOcr=(int)$estados->where('tipo_registro','invitacion')->sum('cantidad');
        $clasificacion=DB::table('documentos_prueba as d')->leftJoin('metadatos_documentales as m',fn($j)=>$j->on('m.documento_id','=','d.id')->where('m.componente','documento'))
            ->whereNull('d.deleted_at')->where('d.tipo_registro','!=','invitacion')->where('d.estado_procesamiento','completado')
            ->select('m.estado')->selectRaw('COUNT(*) AS cantidad')->groupBy('m.estado');
        $usuario?->limitarDocumentos($clasificacion,'d.id');$clasificacion=$clasificacion->get();
        $q=DB::table('documentos_prueba as d')->whereNull('d.deleted_at')->where('d.estado_procesamiento','!=','cancelado')->whereNotExists(function($q){$q->selectRaw('1')->from('archivos_documentales as a')->whereColumn('a.documento_id','d.id');});
        $usuario?->limitarDocumentos($q,'d.id');$pendientes=$q->count();
        $q=DB::table('documentos_prueba')->whereNotNull('deleted_at');$usuario?->limitarDocumentos($q);$papelera=$q->count();
        return compact('ocr','sinOcr','clasificacion','pendientes','papelera');
    }
}
