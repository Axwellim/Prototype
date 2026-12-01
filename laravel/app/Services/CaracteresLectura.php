<?php
namespace App\Services;

/**
 * Caracteres de control en una lectura de la nube (p. ej. U+0082 en lugar de «ó»).
 *
 * A veces la respuesta llega con caracteres de control invisibles donde debía haber una
 * letra con tilde, «ñ» o «º». No se adivinan: cada palabra afectada se repara solo si la
 * lectura OCR del mismo documento contiene una única palabra que coincide en todas las
 * demás letras. Lo que no pueda repararse así se informa para rechazar la lectura.
 */
class CaracteresLectura
{
    private const CONTROL = '\x{0}-\x{8}\x{B}\x{C}\x{E}-\x{1F}\x{7F}-\x{9F}';

    public function tieneControles(string $texto): bool
    {
        return (bool) preg_match('/['.self::CONTROL.']/u', $texto);
    }

    /** @return array{0:string,1:int} Texto reparado y cantidad de palabras reparadas. */
    public function reparar(string $texto, string $referencia): array
    {
        if (! $this->tieneControles($texto)) return [$texto, 0];
        $puntuacion = '.,;:()¿?¡!"\'“”«»';
        $candidatas = [];
        foreach (preg_split('/\s+/u', $referencia, -1, PREG_SPLIT_NO_EMPTY) as $token) {
            $limpio = trim($token, $puntuacion);
            if ($limpio !== '' && ! $this->tieneControles($limpio)) $candidatas[$limpio] = true;
        }
        $candidatas = array_keys($candidatas);
        $reparadas = 0;
        $texto = preg_replace_callback('/[\p{L}\p{N}]*['.self::CONTROL.'](?:[\p{L}\p{N}]|['.self::CONTROL.'])*/u',
            function ($m) use ($candidatas, &$reparadas) {
                // Cada carácter de control ocupa el lugar de uno o dos caracteres visibles.
                $partes = preg_split('/['.self::CONTROL.']/u', $m[0]);
                $patron = '/^'.implode('[^\s'.self::CONTROL.']{1,2}', array_map(fn ($p) => preg_quote($p, '/'), $partes)).'$/iu';
                $coincidencias = array_values(array_unique(array_map('mb_strtolower', array_filter($candidatas, fn ($c) => preg_match($patron, $c)))));
                if (count($coincidencias) !== 1) return $m[0];
                $reparada = current(array_filter($candidatas, fn ($c) => preg_match($patron, $c)));
                $reparadas++;

                return $reparada;
            }, $texto);

        return [$texto, $reparadas];
    }
}
