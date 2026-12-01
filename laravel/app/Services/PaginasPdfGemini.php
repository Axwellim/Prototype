<?php
namespace App\Services;

use App\Exceptions\LecturaNoDisponible;
use Symfony\Component\Process\Process;

class PaginasPdfGemini
{
    public function extraer(string $archivo,array $paginas,int $total): string
    {
        $python=config('documentos.python');
        $proceso=new Process([$python,base_path('../procesamiento/seleccionar_paginas.py')]);
        $proceso->setInput(json_encode(['source'=>$archivo,'pages'=>$paginas,'expected'=>$total,
            'max_bytes'=>config('gemini.lectura_max_bytes')],JSON_THROW_ON_ERROR));
        $proceso->setTimeout(30);
        try {
            $proceso->run();
            $pdf=$proceso->getOutput();
            if(!$proceso->isSuccessful() || !str_starts_with($pdf,'%PDF-') || strlen($pdf)>config('gemini.lectura_max_bytes')) {
                throw new \RuntimeException;
            }
            return $pdf;
        } catch(\Throwable) {
            throw new LecturaNoDisponible('No se pudieron preparar las páginas seleccionadas. No se envió el documento a Gemini.');
        }
    }
}
