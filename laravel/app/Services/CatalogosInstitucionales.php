<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;

class CatalogosInstitucionales
{
    public function cargar(): void
    {
        $filas=DB::table('catalogos_institucionales')->orderBy('id')->get(['tipo','nombre','codigo']);
        foreach(['comision'=>'comisiones','comunidad'=>'comunidades'] as $tipo=>$clave)
            config(['clasificacion.'.$clave=>$filas->where('tipo',$tipo)->pluck('codigo','nombre')->all()]);
    }
}
