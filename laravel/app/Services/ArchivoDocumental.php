<?php

namespace App\Services;

use App\Models\DocumentoPrueba;
use Illuminate\Support\Facades\DB;

class ArchivoDocumental
{
    // Proyección de la última revisión humana para consultas e índices; un registro por documento.
    // El llamador mantiene el bloqueo del documento y la transacción del guardado.
    public function sincronizar(DocumentoPrueba $doc, array $valores, int $revision, mixed $fecha = null): void
    {
        $actual=DB::table('archivos_documentales')->where('documento_id',$doc->id)->first();
        DB::table('archivos_documentales')->updateOrInsert(['documento_id'=>$doc->id], [
            'revision_id'=>$revision,'comision'=>$valores['comision'],'tipo_movimiento'=>$valores['tipo_movimiento'],
            'fecha_documento'=>($valores['fecha_documento']??null) ?: $doc->fecha_carga->format('Y-m-d'),
            'comunidad'=>$valores['comunidad']??null,'tipo_documental'=>$valores['tipo_documental']??'Oficio',
            'numero_documento'=>$valores['numero_documento']??null,'resumen'=>$valores['resumen']??null,
            'asunto'=>$valores['asunto']??null,'archivado_at'=>$actual?->archivado_at ?? $fecha ?? now(),
            'texto_revision_pendiente'=>false,
            'created_at'=>$actual?->created_at ?? now(),'updated_at'=>now(),
        ]);
    }

    public function registrar(string $accion, ?int $documento, ?int $usuario, mixed $antes = null, mixed $despues = null): void
    {
        DB::table('actividades_documentales')->insert([
            'accion'=>$accion,'documento_id'=>$documento,'usuario_id'=>$usuario,
            'antes'=>$antes===null?null:json_encode($antes,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),
            'despues'=>$despues===null?null:json_encode($despues,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),
            'created_at'=>now(),
        ]);
        if($documento && in_array($accion,['documento_archivado','metadatos_editados','transcripcion_corregida','documento_restaurado'],true))
            DB::afterCommit(fn()=>app(BusquedaSemantica::class)->encolar($documento));
    }
}
