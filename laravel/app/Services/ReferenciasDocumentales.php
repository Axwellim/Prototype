<?php

namespace App\Services;

use App\Models\DocumentoPrueba;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReferenciasDocumentales
{
    public const PARTICIONES=['referencia'=>'Referencia','ajuste'=>'Ajuste','prueba'=>'Evaluación final'];

    public function preparar(DocumentoPrueba $doc): array
    {
        $archivo=DB::table('archivos_documentales')->where('documento_id',$doc->id)->first();
        $problemas=[];$paginas=[];$texto='';
        if(!$archivo || $doc->estado_procesamiento!=='completado' || $doc->trashed())$problemas[]='Confirma primero los metadatos y el archivo del documento.';
        if($doc->tipo_registro==='invitacion')$problemas[]='Este archivo se conservó sin transcripción. No dispone de texto revisado para ser un ejemplo de clasificación.';
        if($archivo?->texto_revision_pendiente)$problemas[]='Revisa y guarda los metadatos después de la última corrección de texto.';
        $cantidad=$doc->numero_paginas??0;
        if($cantidad<1 || $cantidad>1000)$problemas[]='No se pudo comprobar el número de páginas.';
        $ultimas=DB::table('evaluaciones_ocr')->where('documento_id',$doc->id)->whereNotNull('numero_pagina')
            ->selectRaw('MAX(id) AS id')->groupBy('numero_pagina');
        $longitud=(int)DB::table('evaluaciones_ocr')->whereIn('id',clone $ultimas)->selectRaw('COALESCE(SUM(LENGTH(texto_referencia)),0) AS total')->value('total');
        $excedido=$longitud>config('documentos.max_reference_chars');
        $campos=['id','numero_pagina','usuario_id'];
        if(!$excedido)$campos[]='texto_referencia';
        $revisiones=DB::table('evaluaciones_ocr')->whereIn('id',$ultimas)->get($campos)->keyBy('numero_pagina');
        $faltantes=[];
        for($numero=1;$numero<=min($cantidad,1000);$numero++){
            if($excedido)break;
            $r=$revisiones->get($numero);
            if(!$r?->usuario_id || trim($r->texto_referencia??'')===''){$faltantes[]=$numero;continue;}
            $paginas[]=['numero'=>$numero,'revision_id'=>$r->id,'usuario_id'=>$r->usuario_id,'hash'=>hash('sha256',$r->texto_referencia)];
            $texto.=($texto===''?'':"\f").$r->texto_referencia;
        }
        if($faltantes)$problemas[]='Falta confirmar la transcripción de las páginas: '.implode(', ',array_slice($faltantes,0,30)).(count($faltantes)>30?'…':'').'.';
        if($excedido || mb_strlen($texto)>config('documentos.max_reference_chars'))$problemas[]='La transcripción revisada supera el tamaño permitido para un ejemplo.';
        $metadatos=$archivo?json_decode(DB::table('revisiones_metadatos')->where('id',$archivo->revision_id)->value('valores')??'{}',true,32,JSON_THROW_ON_ERROR):[];
        if($archivo){
            $metadatos['fecha_utilizada_origen']=($metadatos['fecha_documento']??null)?'documento':'fecha_carga';
            $metadatos['fecha_documento']=$archivo->fecha_documento;
            $metadatos['tipo_documental']=$archivo->tipo_documental;
        }
        if($archivo && (!array_key_exists($metadatos['comision']??'',config('clasificacion.comisiones')) || !in_array($metadatos['tipo_movimiento']??null,['Recibido','Enviado'],true)))$problemas[]='La clasificación confirmada no coincide con el catálogo vigente.';
        $normal=class_exists(\Normalizer::class)?\Normalizer::normalize($texto,\Normalizer::FORM_C):$texto;
        $hash=hash('sha256',mb_strtolower(trim(preg_replace('/\s+/u',' ',$normal))));
        $huella=hash('sha256',json_encode([$doc->hash_sha256,$archivo?->revision_id,$paginas],JSON_THROW_ON_ERROR));
        return compact('problemas','faltantes','paginas','texto','metadatos','hash','huella')+['revision_metadatos_id'=>$archivo?->revision_id];
    }

    public function guardar(DocumentoPrueba $doc,array $datos,int $usuario): int
    {
        return DB::transaction(function()use($doc,$datos,$usuario){
            // Serializa el catálogo para impedir inserciones cruzadas entre conjuntos en PostgreSQL.
            DB::table('control_referencias')->where('id',1)->lockForUpdate()->firstOrFail();
            $actual=DocumentoPrueba::whereKey($doc->id)->lockForUpdate()->firstOrFail();
            $fuente=$this->preparar($actual);
            if($fuente['problemas'])throw ValidationException::withMessages(['documento'=>implode(' ',$fuente['problemas'])]);
            abort_unless(hash_equals($fuente['huella'],$datos['huella']),409,'El texto o los metadatos cambiaron. Recarga antes de confirmar el ejemplo.');
            // Reutiliza los controles de ruta privada e integridad del original.
            app(\App\Http\Controllers\RevisionDocumentoController::class)->original($actual);
            $registro=DB::table('referencias_documentales')->where('documento_id',$actual->id)->first();
            abort_unless((int)($registro?->version??0)===(int)$datos['version'],409,'Otra persona modificó esta referencia. Recarga antes de guardar.');
            $grupo=$datos['grupo'];$particion=$datos['particion'];
            if($registro && ($registro->grupo!==$grupo || $registro->particion!==$particion))throw ValidationException::withMessages(['particion'=>'El grupo y el conjunto se conservan desde el primer registro para evitar mezclar los conjuntos.']);
            $usado=(bool)$datos['usado_en_ajustes'] || (bool)($registro?->usado_en_ajustes??false);
            if($particion==='prueba' && $usado)throw ValidationException::withMessages(['usado_en_ajustes'=>'Un documento usado en ajustes no puede formar parte de la evaluación final.']);
            $conflicto=DB::table('referencias_documentales as r')->where('r.particion','!=',$particion)
                ->where(function($q)use($grupo,$actual,$fuente){$q->where('r.grupo',$grupo)->orWhere('r.hash_original',$actual->hash_sha256)
                    ->orWhereExists(function($sub)use($fuente){$sub->selectRaw('1')->from('versiones_referencia as v')->whereColumn('v.referencia_id','r.id')->where('v.hash_texto',$fuente['hash']);});})->exists();
            if($conflicto)throw ValidationException::withMessages(['grupo'=>'Este grupo, original o texto ya pertenece a otro conjunto. La restricción también conserva ejemplos retirados.']);
            $version=($registro?->version??0)+1;
            $valores=['grupo'=>$grupo,'particion'=>$particion,'hash_original'=>$actual->hash_sha256,'usado_en_ajustes'=>$usado,'activa'=>true,'version'=>$version,'updated_at'=>now()];
            if($registro){$id=$registro->id;DB::table('referencias_documentales')->where('id',$id)->update($valores);}
            else $id=DB::table('referencias_documentales')->insertGetId($valores+['documento_id'=>$actual->id,'created_at'=>now()]);
            DB::table('versiones_referencia')->insert([
                'referencia_id'=>$id,'version'=>$version,'accion'=>'confirmada','usuario_id'=>$usuario,'validador_id'=>$usuario,
                'revision_metadatos_id'=>$fuente['revision_metadatos_id'],'procedencia'=>$datos['procedencia'],'observaciones'=>$datos['observaciones']??null,
                'hash_texto'=>$fuente['hash'],'huella'=>$fuente['huella'],'texto'=>$fuente['texto'],'paginas'=>json_encode($fuente['paginas'],JSON_THROW_ON_ERROR),
                'metadatos'=>json_encode($fuente['metadatos'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'created_at'=>now(),
            ]);
            app(ArchivoDocumental::class)->registrar('referencia_confirmada',$actual->id,$usuario,
                $registro?['referencia_id'=>$id,'version'=>$registro->version,'activa'=>(bool)$registro->activa]:null,
                ['referencia_id'=>$id,'version'=>$version,'particion'=>$particion,'grupo'=>$grupo,'usado_en_ajustes'=>$usado]);
            return $id;
        },3);
    }

    public function retirar(DocumentoPrueba $doc,int $version,int $usuario): void
    {
        DB::transaction(function()use($doc,$version,$usuario){
            DB::table('control_referencias')->where('id',1)->lockForUpdate()->firstOrFail();
            $r=DB::table('referencias_documentales')->where('documento_id',$doc->id)->lockForUpdate()->firstOrFail();
            abort_unless($r->activa && $r->version===$version,409,'La referencia cambió o ya fue retirada. Recarga la página.');
            $anterior=(array)DB::table('versiones_referencia')->where('referencia_id',$r->id)->where('version',$r->version)->firstOrFail();
            unset($anterior['id']);
            $nueva=$r->version+1;
            DB::table('versiones_referencia')->insert(array_replace($anterior,['version'=>$nueva,'accion'=>'retirada','usuario_id'=>$usuario,'created_at'=>now()]));
            DB::table('referencias_documentales')->where('id',$r->id)->update(['activa'=>false,'version'=>$nueva,'updated_at'=>now()]);
            app(ArchivoDocumental::class)->registrar('referencia_retirada',$doc->id,$usuario,['version'=>$r->version,'activa'=>true],['version'=>$nueva,'activa'=>false]);
        },3);
    }
}
