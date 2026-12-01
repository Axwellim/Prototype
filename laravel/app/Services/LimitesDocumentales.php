<?php

namespace App\Services;

use Illuminate\Support\Str;

/** Señales de inicio y continuidad; compartir un tipo no identifica un documento. */
class LimitesDocumentales
{
    public function senales(string $texto): array
    {
        $lineas = preg_split('/\R/u', trim($texto));
        $cabecera = implode("\n", array_slice($lineas, 0, 20));
        $plano = implode("\n", array_map(static fn($linea)=>Str::lower(Str::ascii($linea)), explode("\n", $cabecera)));
        $numero = null;
        if (preg_match('/^\h*(?:oficio|memorando|memorandum|circular|resolucion|informe|acta|delegacion|certificado|convenio)\h+(?:n(?:ro|o|umero)?[.º°:\h-]*)?([a-z0-9]+(?:\h*[-\/]\h*[a-z0-9]+)*)/imu', $plano, $m)
            && preg_match('/\d/', $m[1])) $numero = preg_replace('/[^a-z0-9]/', '', $m[1]);
        $saludo = (bool) preg_match('/(?:^|\n)\h*(?:presente\b|de (?:mi|nuestra) (?:mas alta )?consideracion\b|asunto\h*:)/u', $plano);
        $fecha = (bool) preg_match('/\b\d{1,2}\h+de\h+(?:enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|octubre|noviembre|diciembre)\b/u', $plano);
        $invitacion = app(DeteccionInvitacion::class)->esInvitacion($texto);
        $cartaSinFecha = preg_match('/(?:^|\n)\h*presente\b/u', $plano)
            && preg_match('/\b(?:de (?:mi|nuestra) (?:mas alta )?consideracion|asunto\h*:)/u', $plano);
        $inicio = $numero !== null || ($saludo && $fecha) || $cartaSinFecha
            || ($invitacion && preg_match('/\b(?:invitacion|invita|invitan|invitamos|honor de invitar|agrado de invitar|placer de invitar)\b/u', $plano));
        return ['numero'=>$numero, 'inicio'=>(bool)$inicio, 'invitacion'=>$invitacion];
    }

    public function mismoEvento(string $a, string $b): bool
    {
        preg_match_all('/\b20\d{2}\b/u',$a,$aniosA);
        preg_match_all('/\b20\d{2}\b/u',$b,$aniosB);
        if($aniosA[0] && $aniosB[0] && !array_intersect($aniosA[0],$aniosB[0]))return false;
        // Comparar vocabulario distintivo, no fórmulas compartidas por todas las cartas.
        $palabras = static function (string $texto): array {
            $texto = Str::lower(Str::ascii($texto));
            preg_match_all('/[a-z]{5,}/', $texto, $m);
            $comunes = preg_split('/\s+/', 'invitacion invitar invitarle invitarles invitamos invitados presente consideracion atentamente cordial saludo saludos gobierno autonomo descentralizado parroquial rural provincia canton senora senores ingeniera presidente presidenta prefecto mediante permito participacion esperamos presencia contar usted ustedes lugar fecha horas jueves viernes sabado domingo lunes martes miercoles octubre noviembre diciembre enero febrero marzo abril mayo junio julio agosto septiembre institucion institucional autoridades comunidad imantag imbabura ibarra');
            return array_values(array_diff(array_unique($m[0]), $comunes));
        };
        $pa=$palabras($a);$pb=$palabras($b);$comunes=count(array_intersect($pa,$pb));
        return $comunes >= 4 && $comunes / max(1,min(count($pa),count($pb))) >= 0.2;
    }
}
