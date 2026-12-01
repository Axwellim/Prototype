<?php
namespace App\Exceptions;

class RespuestaLecturaInvalida extends LecturaNoDisponible
{
    public function __construct(string $mensaje, public readonly array $respuesta, public readonly ?array $uso, public readonly array $diagnostico)
    {
        parent::__construct($mensaje);
    }
}
