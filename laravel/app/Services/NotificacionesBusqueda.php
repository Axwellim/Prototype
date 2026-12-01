<?php
namespace App\Services;

use App\Models\DocumentoPrueba;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class NotificacionesBusqueda
{
    // Se llama dentro de la misma transacción que publica el índice listo.
    public function listo(DocumentoPrueba $documento, string $huella, string $digest): void
    {
        if (!DB::table('archivos_documentales')->where('documento_id',$documento->id)->exists()) return;
        $modelo=config('busqueda.modelo');
        $version=hash('sha256',json_encode([$huella,$modelo,$digest]));
        User::where('activo',true)->select('id')->chunkById(100,function($usuarios)use($documento,$huella,$digest,$modelo,$version){
            DB::table('avisos_busqueda')->insertOrIgnore($usuarios->map(fn($u)=>[
                'usuario_id'=>$u->id,'documento_id'=>$documento->id,'version'=>$version,
                'huella'=>$huella,'modelo'=>$modelo,'digest'=>$digest,'created_at'=>now(),
            ])->all());
        });
    }

    public function visibles(User $usuario)
    {
        return $usuario->limitarComisiones(DB::table('avisos_busqueda as n')
            ->when(!app(BusquedaSemantica::class)->activa(),fn($q)=>$q->whereRaw('1 = 0'))
            ->join('documentos_prueba as d','d.id','=','n.documento_id')
            ->join('archivos_documentales as a','a.documento_id','=','d.id')
            ->join('indices_busqueda as i','i.documento_id','=','d.id')
            ->where('n.usuario_id',$usuario->id)->whereNull('d.deleted_at')
            ->where('d.estado_procesamiento','completado')->where('a.texto_revision_pendiente',false)
            ->where('i.estado','listo')->where('i.modelo',config('busqueda.modelo'))
            ->whereColumn('i.huella','n.huella')->whereColumn('i.modelo','n.modelo')->whereColumn('i.digest','n.digest'));
    }
}
