<?php
namespace App\Services;

use Symfony\Component\Process\Process;

class RevisionLenguaje
{
    private array $cache = [];

    public function evaluar(array $paginas): array
    {
        $entrada=json_encode(array_map(fn($p)=>['numero'=>$p['numero'],'texto'=>$p['texto']??''],$paginas),JSON_THROW_ON_ERROR);
        $clave=hash('sha256',$entrada);
        if(isset($this->cache[$clave]))return $this->cache[$clave];
        try {
            $proceso=new Process([config('documentos.python'),base_path('../procesamiento/revisar_lenguaje.py')]);
            $proceso->setInput($entrada);$proceso->setTimeout(25);$proceso->mustRun();
            $resultado=json_decode($proceso->getOutput(),true,512,JSON_THROW_ON_ERROR);
            if(count($this->cache)>=32)$this->cache=[];
            return $this->cache[$clave]=collect($resultado)->keyBy('numero')->all();
        } catch (\Throwable $e) {
            // Un control que no se ejecutó no debe presentarse como una revisión aprobada.
            report(new \RuntimeException('No se pudo ejecutar la revisión local de lenguaje.'));
            return collect($paginas)->mapWithKeys(fn($p)=>[$p['numero']=>['motivos'=>['revision_lenguaje_no_disponible']]])->all();
        }
    }
}
