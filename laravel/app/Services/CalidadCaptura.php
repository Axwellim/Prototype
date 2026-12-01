<?php
namespace App\Services;

use App\Models\DocumentoPrueba;
use Illuminate\Support\Facades\DB;

class CalidadCaptura
{
    public const MENSAJE='No se pudo obtener una lectura fiable del documento. Toma otra foto con buena luz, enfocada y con la página completa, o carga una copia más clara.';

    // Solo después de recibir una lectura no utilizable, nunca por un fallo de red o cuota.
    public function bloquear(DocumentoPrueba $doc,array $origen,array $resultado): bool
    {
        if(($resultado['utilizable']??true) || $doc->estado_procesamiento!=='completado')return false;
        $afectadas=[];
        foreach($origen['plan']['visuales']??[] as $numero){
            $detalle=$origen['plan']['detalles'][$numero]??[];
            $grave=array_intersect($detalle['motivos']??[],['texto_escaso','fragmentos_danados','texto_repetido','zonas_sin_transcribir','bloque_deteriorado']);
            $cantidad=$detalle['palabras_sospechosas']??0;
            if($grave || ($cantidad>=8 && $cantidad/max(1,$detalle['palabras_analizadas']??0)>=.12))$afectadas[]=$numero;
        }
        if(!$afectadas)return false;
        if(DB::table('archivos_documentales')->where('documento_id',$doc->id)->exists())return false;
        $anteriores=DB::table('metadatos_documentales')->where('documento_id',$doc->id)->get()->toArray();
        DB::table('documentos_prueba')->where('id',$doc->id)->update(['estado_procesamiento'=>'ilegible','error_procesamiento'=>self::MENSAJE,
            'transcripcion_confirmada_hash'=>null,'transcripcion_confirmada_at'=>null,'transcripcion_confirmada_por'=>null]);
        DB::table('ejecuciones_clasificacion')->where('documento_id',$doc->id)->whereIn('estado',['en_cola','procesando'])->update(['estado'=>'cancelado','updated_at'=>now()]);
        DB::table('metadatos_documentales')->where('documento_id',$doc->id)->where('componente','documento')->update(['estado'=>'captura_ilegible','automaticos'=>null,'updated_at'=>now()]);
        DB::table('indices_busqueda')->where('documento_id',$doc->id)->update(['estado'=>'error','error'=>self::MENSAJE,'updated_at'=>now()]);
        app(ArchivoDocumental::class)->registrar('captura_ilegible',$doc->id,null,['metadatos'=>$anteriores],['paginas'=>$afectadas,'evaluacion'=>$resultado,'motivo'=>self::MENSAJE]);
        return true;
    }
}
