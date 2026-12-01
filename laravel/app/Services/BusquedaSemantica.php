<?php
namespace App\Services;

use App\Models\DocumentoPrueba;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Exceptions\BusquedaNoDisponible as RuntimeException;

class BusquedaSemantica
{
    public const VERSION='contenido-v1';
    public function fuente(DocumentoPrueba $doc): array
    {
        $a=DB::table('archivos_documentales')->where('documento_id',$doc->id)->first();
        if($doc->trashed()||$doc->estado_procesamiento!=='completado')throw new RuntimeException('El documento debe tener su lectura terminada para preparar la búsqueda.');
        if($a?->texto_revision_pendiente)throw new RuntimeException('Confirma los metadatos después de corregir el texto antes de indexar.');
        if($doc->tipo_registro==='invitacion')return ['huella'=>hash('sha256','sin-texto-'.$a?->revision_id),'fragmentos'=>[]];
        $largo=(int)$doc->extracciones()->selectRaw('COALESCE(SUM(LENGTH(texto_extraido)),0) AS largo')->value('largo');
        if($largo>200000)throw new RuntimeException('El texto OCR supera el límite de 200000 caracteres del índice.');
        $ultimas=DB::table('evaluaciones_ocr')->where('documento_id',$doc->id)->whereNotNull('numero_pagina')->whereNotNull('usuario_id')->selectRaw('MAX(id) AS id')->groupBy('numero_pagina');
        if((int)DB::table('evaluaciones_ocr')->whereIn('id',clone $ultimas)->selectRaw('COALESCE(SUM(LENGTH(texto_referencia)),0) AS largo')->value('largo')>200000)throw new RuntimeException('El texto corregido supera el límite del índice.');
        $revisiones=DB::table('evaluaciones_ocr')->whereIn('id',$ultimas)->get(['id','numero_pagina','texto_referencia'])->keyBy('numero_pagina');
        $paginas=$doc->extracciones()->orderBy('numero_pagina')->get(['numero_pagina','texto_extraido']);
        if(!$doc->numero_paginas||$doc->numero_paginas>1000||$paginas->count()!==$doc->numero_paginas||$paginas->pluck('numero_pagina')->map(fn($n)=>(int)$n)->all()!==range(1,$doc->numero_paginas))throw new RuntimeException('No están disponibles todas las páginas para preparar el índice.');
        $fragmentos=[];$hashes=[];$longitud=0;
        $actuales=collect(app(TranscripcionDocumento::class)->paginas($doc))->keyBy('numero');
        foreach($paginas as $p){
            $actual=$actuales[$p->numero_pagina];
            $texto=trim($actual['texto']);$longitud+=mb_strlen($texto);
            if($longitud>200000)throw new RuntimeException('El texto supera el límite de 200000 caracteres del índice.');
            $hashes[]=$actual['origen']==='nube'
                ? [$p->numero_pagina,'nube',$actual['revision'],hash('sha256',$texto)]
                : [$p->numero_pagina,$actual['origen']==='revision_humana'?$actual['revision']:null,hash('sha256',$texto)];
            for($i=0;$i<mb_strlen($texto);$i+=2100){
                if(count($fragmentos)>=config('busqueda.max_fragmentos'))throw new RuntimeException('El documento supera el límite de fragmentos del índice.');
                $fragmentos[]=['pagina'=>$p->numero_pagina,'orden'=>count($fragmentos)+1,'origen'=>$actual['origen'],'texto'=>mb_substr($texto,$i,2400)];
            }
        }
        return ['huella'=>hash('sha256',json_encode([self::VERSION,$doc->hash_sha256,$a?->revision_id,$hashes],JSON_THROW_ON_ERROR)),'fragmentos'=>$fragmentos];
    }
    public function activa(): bool
    {
        return (bool)(DB::table('ajustes_procesamiento')->where('clave','busqueda_inteligente')->value('activo')??true);
    }
    /**
     * Encola los documentos con lectura terminada cuyo índice falta, quedó en espera, falló
     * o ya no corresponde a su contenido (por ejemplo, archivados mientras estaba desactivada).
     */
    public function sincronizar(): int
    {
        if(!$this->activa())return 0;
        $filas=DB::table('documentos_prueba as d')->leftJoin('indices_busqueda as i','i.documento_id','=','d.id')
            ->where('d.estado_procesamiento','completado')->whereNull('d.deleted_at')->orderBy('d.id')->get(['d.id','i.estado','i.huella','i.modelo']);
        $ids=[];
        foreach($filas as $fila){
            $vigente=$fila->estado==='sin_texto'||($fila->estado==='listo'&&$fila->modelo===config('busqueda.modelo'));
            if($vigente&&$fila->estado==='listo'){
                try{$vigente=$fila->huella===$this->fuente(DocumentoPrueba::findOrFail($fila->id))['huella'];}catch(RuntimeException){$vigente=false;}
            }
            if(!$vigente)$ids[]=$fila->id;
        }
        foreach($ids as $id)$this->encolar($id);
        return count($ids);
    }
    public function encolar(int $id): void
    {
        if(!$this->activa())return;
        if(!DocumentoPrueba::whereKey($id)->where('estado_procesamiento','completado')->exists())return;
        $solicitud=(string)Str::uuid();
        $sinTexto=DB::table('documentos_prueba')->where('id',$id)->value('tipo_registro')==='invitacion';
        DB::table('indices_busqueda')->upsert([['documento_id'=>$id,'solicitud'=>$solicitud,'estado'=>$sinTexto?'sin_texto':'en_cola','error'=>null,'created_at'=>now(),'updated_at'=>now()]],['documento_id'],['solicitud','estado','error','updated_at']);
        if($sinTexto)return;
        \App\Jobs\IndexarDocumento::dispatch($id,$solicitud);
    }
    public function indexar(int $id,string $solicitud): void
    {
        if(!$this->activa())return;
        $registro=DB::table('indices_busqueda')->where('documento_id',$id)->where('solicitud',$solicitud)->first();if(!$registro)return;
        $doc=DocumentoPrueba::find($id);if(!$doc)return;
        $fuente=$this->fuente($doc);$v=app(VectoresDocumentales::class);$digest=null;$vectores=[];
        if($fuente['fragmentos']){
            $digest=$v->digest();
            foreach(array_chunk($fuente['fragmentos'],8) as $lote)$vectores=array_merge($vectores,$v->generar(array_map(fn($f)=>'title: Documento institucional | text: '.$f['texto'],$lote)));
            if($digest!==$v->digest())throw new RuntimeException('El modelo cambió durante la indexación. Vuelve a preparar el índice.');
        }
        DB::transaction(function()use($id,$solicitud,$fuente,$digest,$vectores){
            $doc=DocumentoPrueba::whereKey($id)->lockForUpdate()->firstOrFail();
            $actual=DB::table('indices_busqueda')->where('documento_id',$id)->lockForUpdate()->first();
            if($actual->solicitud!==$solicitud)return;
            if($fuente['huella']!==$this->fuente($doc)['huella'])throw new RuntimeException('El contenido cambió durante la indexación. Vuelve a preparar el índice.');
            DB::table('fragmentos_busqueda')->where('documento_id',$id)->delete();
            foreach($fuente['fragmentos'] as $i=>$f)DB::table('fragmentos_busqueda')->insert($f+['documento_id'=>$id,'vector'=>json_encode($vectores[$i],JSON_THROW_ON_ERROR)]);
            DB::table('indices_busqueda')->where('documento_id',$id)->update(['estado'=>$vectores?'listo':'sin_texto','huella'=>$fuente['huella'],'modelo'=>config('busqueda.modelo'),'digest'=>$digest,'error'=>null,'updated_at'=>now()]);
            if($vectores)app(NotificacionesBusqueda::class)->listo($doc,$fuente['huella'],$digest);
        });
    }
    public function buscar(array $ids,string $consulta): array
    {
        if(count($ids)>config('busqueda.max_candidatos'))throw new RuntimeException('Hay demasiados documentos para esta búsqueda. Acota los filtros a 200 documentos.');
        if(!$ids)return ['coincidencias'=>[],'omitidos'=>0];
        $indices=DB::table('indices_busqueda')->whereIn('documento_id',$ids)->where('estado','listo')->get()->keyBy('documento_id');
        $vigentes=[];
        foreach(DocumentoPrueba::whereIn('id',$ids)->get() as $doc){
            $index=$indices->get($doc->id);if(!$index)continue;
            try{if($index->huella===$this->fuente($doc)['huella'] && $index->modelo===config('busqueda.modelo'))$vigentes[]=$doc->id;}catch(RuntimeException){}
        }
        $omitidos=count($ids)-count($vigentes);if(!$vigentes)return ['coincidencias'=>[],'omitidos'=>$omitidos];
        $v=app(VectoresDocumentales::class);$digest=$v->digest();
        $validos=array_values(array_filter($vigentes,fn($id)=>$indices[$id]->digest===$digest));$omitidos+=count($vigentes)-count($validos);
        if(!$validos)return ['coincidencias'=>[],'omitidos'=>$omitidos];
        $q=DB::table('fragmentos_busqueda')->whereIn('documento_id',$validos);
        if((clone $q)->count()>config('busqueda.max_vectores'))throw new RuntimeException('Hay demasiados fragmentos. Acota la comisión, comunidad o el periodo.');
        $vector=$v->generar(['task: search result | query: '.$consulta])[0];
        $terminosConsulta=\App\Support\TerminosBusqueda::terminos($consulta);$fragmentos=[];$terminosDocumento=[];
        foreach($q->orderBy('documento_id')->orderBy('orden')->get() as $f){
            $w=json_decode($f->vector,true,512,JSON_THROW_ON_ERROR);if(count($w)!==count($vector))throw new RuntimeException('El índice necesita actualizarse para el modelo actual.');
            $score=0;foreach($vector as $i=>$x)$score+=$x*$w[$i];
            $presentes=array_values(array_intersect($terminosConsulta,\App\Support\TerminosBusqueda::terminos($f->texto)));
            $fragmentos[$f->documento_id][]=['score'=>$score,'presentes'=>$presentes,'pagina'=>$f->pagina,'origen'=>$f->origen,'fragmento'=>$f->texto];
            $terminosDocumento[$f->documento_id]=array_unique(array_merge($terminosDocumento[$f->documento_id]??[],$presentes));
        }
        $coincidencias=$this->relevantes($fragmentos,$terminosDocumento,$terminosConsulta);
        if($digest!==$v->digest())throw new RuntimeException('El modelo cambió durante la consulta. Inténtalo otra vez.');
        foreach(array_keys($coincidencias) as $id){
            $doc=DocumentoPrueba::find($id);$actual=DB::table('indices_busqueda')->where('documento_id',$id)->first();
            try{$valido=$doc && $actual && $actual->estado==='listo' && $actual->solicitud===$indices[$id]->solicitud && $actual->huella===$this->fuente($doc)['huella'];}catch(RuntimeException){$valido=false;}
            if(!$valido){unset($coincidencias[$id]);$omitidos++;}
        }
        uasort($coincidencias,fn($a,$b)=>$b['orden']<=>$a['orden']);
        return ['coincidencias'=>array_slice($coincidencias,0,20,true),'omitidos'=>$omitidos];
    }

    /**
     * Conserva solo los documentos con evidencia suficiente. La similitud de vectores
     * ordena bien, pero siempre devuelve algún parecido; por eso se exige una similitud
     * alta y cercana a la mejor, o que el documento contenga los términos de la consulta.
     * Umbrales medidos con embeddinggemma:300m sobre los documentos del archivo.
     */
    private function relevantes(array $fragmentos,array $terminosDocumento,array $terminosConsulta): array
    {
        if(!$fragmentos)return [];
        $c=config('busqueda.relevancia');$n=count($fragmentos);$peso=[];
        foreach($terminosConsulta as $t){
            $df=count(array_filter($terminosDocumento,fn($presentes)=>in_array($t,$presentes,true)));
            $peso[$t]=log(1+($n-$df+0.5)/($df+0.5));
        }
        $total=array_sum($peso);$mejor=max(array_map(fn($lista)=>max(array_column($lista,'score')),$fragmentos));$salida=[];
        foreach($fragmentos as $id=>$lista){
            $score=max(array_column($lista,'score'));
            $cobertura=$total>0?array_sum(array_map(fn($t)=>$peso[$t],$terminosDocumento[$id]))/$total:0.0;
            $semantica=$score>=$c['similitud']&&$score>=$c['relativa']*$mejor;
            $lexica=($cobertura>=$c['cobertura_alta']&&$score>=$c['similitud_minima'])||($cobertura>=$c['cobertura_media']&&$score>=$c['similitud_media']);
            if(!$semantica&&!$lexica)continue;
            // Evidencia: el fragmento con más términos de la consulta y, entre ellos, el más parecido.
            usort($lista,fn($a,$b)=>[count($b['presentes']),$b['score']]<=>[count($a['presentes']),$a['score']]);
            if($semantica)usort($lista,fn($a,$b)=>$b['score']<=>$a['score']);
            $f=$lista[0];
            $salida[$id]=['score'=>$score,'cobertura'=>$cobertura,'orden'=>$score+0.1*$cobertura,'pagina'=>$f['pagina'],'origen'=>$f['origen'],'fragmento'=>$f['fragmento']];
        }
        return $salida;
    }
}
