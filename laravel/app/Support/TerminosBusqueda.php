<?php
namespace App\Support;

/**
 * Normaliza consultas y textos en español para comprobar si los términos de la
 * consulta aparecen en un documento. Complementa la similitud de vectores, que
 * por sí sola no distingue nombres propios ni descarta documentos sin relación.
 */
class TerminosBusqueda
{
    private const VACIAS = ['a','al','algo','algunas','algunos','ante','antes','como','con','contra','cual','cuando','de','del','desde','donde','durante','e','el','ella','ellas','ellos','en','entre','era','es','esa','esas','ese','eso','esos','esta','estas','este','esto','estos','fue','ha','hay','la','las','le','les','lo','los','mas','me','mi','mis','mucho','muy','ni','no','nos','o','os','otra','otro','para','pero','poco','por','porque','que','quien','se','sea','ser','si','sin','sobre','su','sus','tambien','te','tiene','tu','un','una','uno','unos','y','ya','vez','tienen','hace','hacer','son','sido','estan','cada','todo','todos','toda','todas'];
    private const TILDES = ['á'=>'a','à'=>'a','ä'=>'a','â'=>'a','é'=>'e','è'=>'e','ë'=>'e','ê'=>'e','í'=>'i','ì'=>'i','ï'=>'i','î'=>'i','ó'=>'o','ò'=>'o','ö'=>'o','ô'=>'o','ú'=>'u','ù'=>'u','ü'=>'u','û'=>'u','ñ'=>'n','ç'=>'c'];
    private const SUFIJOS = ['aciones','iciones','amiento','imiento','idades','acion','icion','mente','idad','ales','ores','eras','eros','ces','es','s'];

    /** @return list<string> raíces sin repetir */
    public static function terminos(string $texto): array
    {
        return array_values(array_unique(self::lista($texto)));
    }

    /** @return list<string> raíces en orden, con repeticiones */
    public static function lista(string $texto): array
    {
        $texto = strtr(mb_strtolower($texto), self::TILDES);
        preg_match_all('/[a-z0-9]+/', $texto, $m);
        $vacias = array_flip(self::VACIAS);
        $salida = [];
        foreach ($m[0] as $palabra) {
            if (mb_strlen($palabra) <= 2 || isset($vacias[$palabra])) continue;
            $salida[] = self::raiz($palabra);
        }
        return $salida;
    }

    private static function raiz(string $palabra): string
    {
        foreach (self::SUFIJOS as $sufijo) {
            if (str_ends_with($palabra, $sufijo) && mb_strlen($palabra) - mb_strlen($sufijo) >= 4) {
                $palabra = mb_substr($palabra, 0, -mb_strlen($sufijo));
                break;
            }
        }
        if (mb_strlen($palabra) > 5 && in_array(mb_substr($palabra, -1), ['a','e','o'], true)) {
            $palabra = mb_substr($palabra, 0, -1);
        }
        return $palabra;
    }
}
