<?php
namespace App\Services;
use Illuminate\Support\Facades\Http;
use App\Exceptions\BusquedaNoDisponible as RuntimeException;

class VectoresDocumentales
{
    public function digest(): string
    {
        try {
            $r=Http::connectTimeout(3)->timeout(8)->get(rtrim(config('clasificacion.url'),'/').'/api/tags')->throw()->json();
            foreach($r['models']??[] as $m)if(($m['name']??'')===config('busqueda.modelo') && preg_match('/\A[a-f0-9]{64}\z/',$m['digest']??''))return $m['digest'];
        } catch(\Throwable) {throw new RuntimeException('El servicio local de búsqueda no está disponible. Inténtalo más tarde.');}
        throw new RuntimeException('Instala el modelo local de búsqueda indicado en Configuración.');
    }
    public function generar(array $textos): array
    {
        try {
            $r=Http::connectTimeout(3)->timeout(config('busqueda.timeout'))->post(rtrim(config('clasificacion.url'),'/').'/api/embed',[
                'model'=>config('busqueda.modelo'),'input'=>$textos,'truncate'=>false,'keep_alive'=>'1m','options'=>['num_thread'=>2,'num_gpu'=>0],
            ])->throw()->json();
            $vectores=$r['embeddings']??[];
            if(count($vectores)!==count($textos))throw new RuntimeException;
            $dim=null;
            foreach($vectores as &$v){
                if(!is_array($v)||!array_is_list($v)||count($v)!==config('busqueda.dimensiones')||($dim!==null&&count($v)!==$dim))throw new RuntimeException;
                $dim=count($v);$norma=0;
                foreach($v as $x){if(!is_numeric($x)||!is_finite((float)$x))throw new RuntimeException;$norma+=(float)$x*(float)$x;}
                if($norma<=0)throw new RuntimeException;
                $v=array_map(fn($x)=>(float)$x/sqrt($norma),$v);
            }
            return $vectores;
        }catch(\Throwable){throw new RuntimeException('No se pudieron obtener las representaciones del texto. Revisa el modelo de búsqueda local.');}
    }
}
