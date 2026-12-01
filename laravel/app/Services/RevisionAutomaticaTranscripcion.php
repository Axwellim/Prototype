<?php
namespace App\Services;

use App\Jobs\MejorarTranscripcion;
use App\Models\DocumentoPrueba;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RevisionAutomaticaTranscripcion
{
    public const VERSION = 'calidad-texto-v13';

    public function activa(): bool
    {
        return (bool) DB::table('ajustes_procesamiento')->where('clave','revision_automatica_transcripcion')->value('activo');
    }

    public function evaluar(array $paginas): array
    {
        $motivos=[];$afectadas=[];$visuales=[];$textuales=[];$detalles=[];
        $lenguaje=app(RevisionLenguaje::class)->evaluar($paginas);
        foreach($paginas as $pagina) {
            $resultado=$this->evaluarContenido([$pagina]);
            if($pagina['cobertura_pendiente']??false)$resultado['motivos'][]='zonas_sin_transcribir';
            if($pagina['datos_pendientes']??false)$resultado['motivos'][]='datos_sin_confirmar';
            if($pagina['tabla_detectada']??false)$resultado['motivos'][]='estructura_tabular';
            if($pagina['identificador_discrepante']??false)$resultado['motivos'][]='identificador_discrepante';
            $resultado['motivos']=array_values(array_unique(array_merge($resultado['motivos'],$lenguaje[$pagina['numero']]['motivos']??[])));
            $resultado['apta']=!$resultado['motivos'];
            $numero=(int)$pagina['numero'];
            $lexico=$lenguaje[$numero]??[];
            $cantidad=$lexico['palabras_sospechosas']??0;
            $proporcion=$cantidad/max(1,$lexico['palabras_analizadas']??0);
            $graves=array_intersect($resultado['motivos'],['texto_escaso','texto_ilegible','signos_inusuales','fragmentos_danados','texto_repetido','linea_con_ruido','linea_fragmentada','zonas_sin_transcribir','estructura_tabular','bloque_incompleto','bloque_deteriorado','identificador_discrepante','hora_deteriorada','firma_con_ruido','contacto_deteriorado','firma_incompleta','glifos_marginales','pie_grafico_deteriorado','lista_incompleta','residuo_grafico','fragmento_corto_deteriorado']);
            $accion=$graves || ($cantidad>=8 && $proporcion>=0.12) || ($cantidad>=4 && $proporcion>=0.3) ? 'visual'
                : (($cantidad>=2 || ($lexico['indicios_claros']??0)>0) && !empty($lexico['fragmentos']) ? 'texto' : 'conservar');
            // La concordancia por sí sola puede proceder del original: no consume una consulta.
            if(!$graves && in_array('revision_lenguaje_no_disponible',$resultado['motivos']))$accion='conservar';
            if($accion==='visual')$visuales[]=$numero;
            if($accion==='texto')$textuales[]=$numero;
            $detalles[$numero]=['accion'=>$accion,'motivos'=>$resultado['motivos'],
                'palabras_sospechosas'=>$cantidad,'palabras_analizadas'=>$lexico['palabras_analizadas']??0,
                'fragmentos'=>$accion==='texto'?$lexico['fragmentos']:[]];
            if(!$resultado['apta'])$afectadas[]=(int)$pagina['numero'];
            $motivos=array_merge($motivos,$resultado['motivos']);
        }
        if(!$paginas)$motivos[]='sin_paginas';
        sort($afectadas);
        return ['version'=>self::VERSION,'apta'=>!$motivos,'motivos'=>array_values(array_unique($motivos)),
            'paginas'=>array_values(array_unique($afectadas)),
            'plan'=>['visuales'=>$visuales,'texto'=>$textuales,'detalles'=>$detalles]];
    }

    private function evaluarContenido(array $paginas): array
    {
        $motivos=[];
        if (!$paginas) $motivos[]='sin_paginas';
        foreach ($paginas as $pagina) {
            $texto=trim($pagina['texto']??'');
            if(preg_match('/(?m)^\h*\|?\h*:?-{3,}:?\h*(?:\|\h*:?-{3,}:?\h*)+\|?\h*$/u',$texto)){
                $texto=preg_replace('/(?m)^\h*\|?\h*:?-{3,}:?\h*(?:\|\h*:?-{3,}:?\h*)+\|?\h*$/u','',$texto);
                $texto=str_replace('|',' ',$texto);
            }
            $compacto=preg_replace('/\s/u','',$texto);
            $total=max(1,mb_strlen($compacto));
            preg_match_all('/[\p{L}\p{N}]/u',$compacto,$letras);
            preg_match_all('/\p{L}+/u',$texto,$palabras);
            $tokens=$palabras[0];
            $rotos=count(array_filter($tokens,fn($p)=>mb_strlen($p)===1 || mb_strlen($p)>25));
            if (count($tokens)<20 || count($letras[0])<100) $motivos[]='texto_escaso';
            if (($pagina['ilegible']??false) || preg_match('/\[ilegible\]|\x{FFFD}|[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}]/ui',$texto)) $motivos[]='texto_ilegible';
            if (count($letras[0])/$total<0.85 || preg_match('/[^\p{L}\p{N}\s]{4,}/u',$texto)) $motivos[]='signos_inusuales';
            if ($rotos/max(1,count($tokens))>0.25 || preg_match('/(.)\1{5,}/u',$texto)) $motivos[]='fragmentos_danados';
            if (count($tokens)>30 && count(array_unique(array_map('mb_strtolower',$tokens)))/count($tokens)<0.2) $motivos[]='texto_repetido';
            // Un bloque pequeño de firma o sello no debe quedar diluido en la página.
            foreach (preg_split('/\R/u',$texto) as $linea) {
                if (preg_match('/[<>|~^`]{2,}|(?:[^\p{L}\p{N}\s.,;:!?()\[\]{}\/\\\-–—º°%$€@&+="\x{0027}]\s*){2,}/u',$linea)) {
                    $motivos[]='linea_con_ruido';
                }
                // Las abreviaturas de identificaci?n no son fragmentos de OCR.
                $lineaPalabras=preg_replace('/\b(?:C\.\s*I\.|R\.\s*U\.\s*C\.)\s*:?/ui','',$linea);
                preg_match_all('/\b\p{L}+\b/u',$lineaPalabras,$fragmentos);
                $palabrasLinea=$fragmentos[0];
                $sueltas=count(array_filter($palabrasLinea,fn($p)=>mb_strlen($p)===1));
                if (count($palabrasLinea)>=2 && $sueltas/count($palabrasLinea)>=0.6) $motivos[]='linea_fragmentada';
            }
        }
        $motivos=array_values(array_unique($motivos));
        return ['version'=>self::VERSION,'apta'=>!$motivos,'motivos'=>$motivos];
    }

    // Se llama con el documento bloqueado dentro de la transacción de procesamiento.
    public function procesar(DocumentoPrueba $doc): bool
    {
        if(!($doc->ocr_habilitado??true))return false;
        $texto=app(TranscripcionDocumento::class);
        if ($doc->estado_procesamiento!=='completado' || !$this->activa() || !$texto->requiereRevision($doc)) return false;
        $confirmacion=DB::table('documentos_prueba')->where('id',$doc->id)->first(['transcripcion_confirmada_por']);
        if ($texto->confirmada($doc) && $confirmacion->transcripcion_confirmada_por!==null) return false;
        // Una sola solicitud automática por carga. Nunca se reintenta en bucle.
        if (DB::table('lecturas_nube')->where('documento_id',$doc->id)->where('estado','!=','sustituido')->exists()
            || $doc->evaluaciones()->whereNotNull('usuario_id')->whereNotNull('numero_pagina')->exists()) return false;
        $paginas=$texto->paginas($doc);
        $evaluacion=$this->evaluar($paginas);
        if ($evaluacion['apta']) {
            if (!$texto->confirmada($doc)) $this->aprobar($doc,$evaluacion);
            return false;
        }
        DB::table('documentos_prueba')->where('id',$doc->id)->update([
            'transcripcion_confirmada_hash'=>null,'transcripcion_confirmada_at'=>null,'transcripcion_confirmada_por'=>null,
        ]);
        $ajustes=app(AjustesProcesamiento::class);
        $seleccion=array_merge($evaluacion['plan']['visuales'],$evaluacion['plan']['texto']);sort($seleccion);
        if (!$seleccion || !$ajustes->tieneClaveGemini() || count($seleccion)>config('gemini.lectura_max_paginas')) return false;
        $id=DB::table('lecturas_nube')->insertGetId([
            'solicitud'=>(string)Str::uuid(),'documento_id'=>$doc->id,'usuario_id'=>null,'estado'=>'en_cola',
            'huella_origen'=>$texto->huella($doc),'modelo'=>$ajustes->modeloGemini(),
            'entrada'=>json_encode(['automatica'=>true,'evaluacion'=>$evaluacion,'paginas'=>$seleccion,'plan'=>$evaluacion['plan'],
                'referencias'=>collect($paginas)->mapWithKeys(fn($p)=>[$p['numero']=>$p['referencia_id']])->all()],JSON_THROW_ON_ERROR),
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        app(ArchivoDocumental::class)->registrar('revision_automatica_solicitada',$doc->id,null,null,$evaluacion);
        DB::afterCommit(fn()=>MejorarTranscripcion::dispatch($id));
        return true;
    }

    public function evaluarNueva(array $paginas,array $anteriores): array
    {
        $evaluacion=$this->evaluar($paginas);
        $previas=collect($anteriores)->keyBy('numero');
        foreach ($paginas as $pagina) {
            $antes=app(LimpiezaLogotipo::class)->limpiar($previas->get($pagina['numero'])['texto']??'');
            // Una respuesta más limpia pero que omite gran parte del contenido requiere intervención.
            $longitud=fn($t)=>mb_strlen(preg_replace('/[^\p{L}\p{N}]/u','',$t));
            if ($longitud($antes)>100 && $longitud($pagina['texto'])<$longitud($antes)*0.6) {
                $evaluacion['apta']=false;$evaluacion['motivos'][]='posible_omision';
            }
            preg_match_all('/\b\d{3,}\b/u',$antes,$numeros);
            foreach (array_unique($numeros[0]) as $numero) {
                if (!preg_match('/(?<!\d)'.preg_quote($numero,'/').'(?!\d)/u',$pagina['texto'])) {
                    $evaluacion['apta']=false;$evaluacion['motivos'][]='cifras_distintas';break;
                }
            }
        }
        $evaluacion['motivos']=array_values(array_unique($evaluacion['motivos']));
        // Una duda localizada no invalida todo el texto legible de la página.
        // Se conserva como observación, nunca como aprobación de exactitud.
        $evaluacion['utilizable']=!array_diff($evaluacion['motivos'],['texto_ilegible','cifras_distintas','palabras_sospechosas','concordancia_sospechosa','identificador_ambiguo','fecha_no_detectada']);
        foreach($paginas as $pagina) {
            $texto=$pagina['texto'];
            $marcas=preg_match_all('/\[ilegible\]/ui',$texto);
            if(($pagina['ilegible']??false) && !$marcas)$evaluacion['utilizable']=false;
            if($marcas>2 || $marcas*10>mb_strlen(trim($texto))*0.05)$evaluacion['utilizable']=false;
        }
        return $evaluacion;
    }

    public function aprobar(DocumentoPrueba $doc,array $evaluacion): void
    {
        app(TranscripcionDocumento::class)->confirmar($doc,null);
        app(ArchivoDocumental::class)->registrar('transcripcion_aprobada_automaticamente',$doc->id,null,null,
            $evaluacion+['huella'=>app(TranscripcionDocumento::class)->huella($doc)]);
    }
}
