<?php

namespace App\Exceptions;

use Exception;

class ContinuarClasificacion extends Exception
{
    public function __construct(public readonly string $fase)
    {
        parent::__construct('Continuar automáticamente en la etapa '.$fase.'.');
    }
}
