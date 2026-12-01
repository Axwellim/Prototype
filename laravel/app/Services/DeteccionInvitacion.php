<?php

namespace App\Services;

use App\Models\DocumentoPrueba;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Detecta, a partir de la transcripción, si un documento cargado es una invitación.
 * Es invitación una tarjeta que invita a un evento, y también una carta formal
 * (encabezado numerado, «Presente», «Atentamente») cuyo propósito es invitar a un
 * acto ceremonial. Una carta que convoca a reuniones o talleres, o que pide apoyo,
 * sigue siendo oficio.
 */
class DeteccionInvitacion
{
    public const METODO = 'deteccion_invitacion_v1';

    public function esInvitacion(string $texto): bool
    {
        $plano = trim(preg_replace('/\[P[áa]gina\s+\d+\]/iu', ' ', $texto));
        if ($plano === '') return false;
        $normalizado = Str::lower(Str::ascii(preg_replace('/\s+/u', ' ', $plano)));

        if (preg_match('/^convenio\b/u', $normalizado)) return false;

        $invita = preg_match('/\b(?:invitacion|invitamos|invitarle|invitarles|invitarlos|invitarlas|invita|invitan|invitado|invitados|invitada|invitadas'
            .'|(?:honor|agrado|gusto|placer) de invitar|acompanenos|acompananos|confirmar (?:su )?asistencia|r\.?s\.?v\.?p)\b/u', $normalizado);
        $evento = preg_match('/\b(?:evento|ceremonia|inauguracion|lanzamiento|celebracion|homenaje|gala|acto|actos|conferencia|foro|feria|festival'
            .'|lugar|auditorio|salon|hora|horas|\d{1,2}[:h]\d{2}|\d{1,2}\s*(?:am|pm|a\.m\.|p\.m\.)|fecha)\b/u', $normalizado);
        if (! $invita || ! $evento) return false;

        $encabezado = implode("\n", array_slice(preg_split('/\R/u', $plano), 0, 12));
        $numerado = (bool) preg_match('/(?:^|\R|[ \t])(OFICIO|MEMORANDO|MEMORANDUM|INFORME|ACTA|CIRCULAR|RESOLUCI[ÓO]N|SOLICITUD)[ \t]+N(?:[ÚU]MERO|RO|O)?[.º°o \t:–-]*[A-Z0-9]+(?:\s*[-\/]\s*[A-Z0-9]+)+/iu', $encabezado);
        $saludoFormal = (bool) preg_match('/\b(?:presente|de (?:mi|nuestra) (?:mas alta )?consideracion)\b/u', $normalizado);
        $despedidaFormal = (bool) preg_match('/\b(?:atentamente|cordialmente|saludos cordiales|con sentimientos de)\b/u', $normalizado);
        if (! $numerado && ! ($saludoFormal && $despedidaFormal)) return true;

        // Una carta formal es invitación solo si su propósito es invitar a un acto ceremonial
        // y no pide apoyo; si no, es un oficio (reuniones, talleres o solicitudes que mencionan invitar).
        $formula = preg_match('/\b(?:(?:honor|agrado|gusto|placer) de invitar|invitar(?:le|les)? a usted(?:es)?|me permito invitar(?:le|les)?|(?:le|les) invitamos'
            .'|confirmar (?:su )?asistencia|r\.?s\.?v\.?p)\b/u', $normalizado);
        $ceremonial = preg_match('/\b(?:ceremonia|sesion solemne|acto (?:solemne|conmemorativo|central|de)|actos conmemorativos|conmemoracion|aniversario|inauguracion'
            .'|celebracion|homenaje|gala|eucaristia|misa|desfile|festival|fiestas?|posesion|graduacion|incorporacion|lanzamiento|condecoracion)\b/u', $normalizado);
        $pideApoyo = preg_match('/\bsolicit\w*\s+(?:\w+\s+){0,8}(?:apoyo|ayuda|donacion|contribucion|auspicio|financiamiento|colaboracion|aporte|maquinaria)\b/u', $normalizado);

        return (bool) ($formula && $ceremonial && ! $pideApoyo);
    }

    /**
     * Tipo de una sola página: «invitacion», «oficio» o null si la página no tiene
     * señales propias (la continuación de una carta, un anexo o una hoja casi vacía);
     * esas páginas toman el tipo de la página anterior.
     */
    public function tipoPagina(string $texto): ?string
    {
        $plano = trim(preg_replace('/\[P[áa]gina\s+\d+\]/iu', ' ', $texto));
        if ($plano === '') return null;
        if ($this->esInvitacion($plano)) return 'invitacion';
        $normalizado = Str::lower(Str::ascii(preg_replace('/\s+/u', ' ', $plano)));
        $encabezado = implode("\n", array_slice(preg_split('/\R/u', $plano), 0, 12));
        $numerado = preg_match('/(?:^|\R|[ \t])(OFICIO|MEMORANDO|MEMORANDUM|INFORME|ACTA|CIRCULAR|RESOLUCI[ÓO]N|SOLICITUD|CONVENIO)[ \t]+N(?:[ÚU]MERO|RO|O)?[.º°o \t:–-]*[A-Z0-9]+(?:\s*[-\/]\s*[A-Z0-9]+)+/iu', $encabezado);
        $carta = preg_match('/\b(?:presente|de (?:mi|nuestra) (?:mas alta )?consideracion|asunto\s*:|atentamente|cordialmente|saludos cordiales)\b/u', $normalizado);

        return $numerado || $carta || preg_match('/^convenio\b/u', $normalizado) ? 'oficio' : null;
    }

    /**
     * Convierte un documento en invitación cuando su texto lo indica. Se llama dentro de
     * una transacción, con el documento bloqueado, en dos momentos: al terminar el OCR y,
     * como segunda revisión, al terminar la clasificación (con la transcripción ya mejorada
     * y el asunto que propuso la IA). Devuelve false y no cambia nada si no corresponde.
     *
     * @param  string|null  $movimiento  Recibido o Enviado si la clasificación ya lo detectó.
     * @param  string  $etapa  ocr | clasificacion | manual, para el diagnóstico.
     */
    public function convertirSiCorresponde(DocumentoPrueba $documento, string $texto, ?string $movimiento = null, string $etapa = 'ocr'): bool
    {
        if ($documento->tipo_registro !== 'documento' || $documento->invitacion_nombre
            || $documento->estado_procesamiento !== 'completado' || ! $this->esInvitacion($texto)) {
            return false;
        }

        return $this->convertir($documento, $movimiento, $etapa);
    }

    /** Pasa el documento al flujo de invitaciones si nadie ha revisado ni archivado sus datos. */
    public function convertir(DocumentoPrueba $documento, ?string $movimiento, string $etapa): bool
    {
        $registro = DB::table('metadatos_documentales')->where('documento_id', $documento->id)->where('componente', 'documento')->first();
        $ocupado = DB::table('lecturas_nube')->where('documento_id', $documento->id)->whereIn('estado', ['en_cola', 'procesando'])->exists();
        if (($registro && DB::table('revisiones_metadatos')->where('metadato_id', $registro->id)->exists())
            || DB::table('archivos_documentales')->where('documento_id', $documento->id)->exists() || $ocupado) {
            return false;
        }
        // Las ejecuciones de clasificación anteriores se conservan como historial.
        DB::table('ejecuciones_clasificacion')->where('documento_id', $documento->id)->whereIn('estado', ['en_cola', 'procesando'])
            ->update(['estado' => 'error', 'error' => 'El documento se detectó como invitación.', 'updated_at' => now()]);
        if ($registro) DB::table('metadatos_documentales')->where('id', $registro->id)->delete();
        // Los componentes conservan cómo se cargaron; solo cambia el tipo del registro.
        $documento->forceFill(['tipo_registro' => 'invitacion'])->save();
        $movimiento = in_array($movimiento, ['Recibido', 'Enviado'], true) ? $movimiento : null;
        app(MetadatosDocumentales::class)->inicializar($documento, $movimiento);
        $invitacion = DB::table('metadatos_documentales')->where('documento_id', $documento->id)->where('componente', 'invitacion')->first();
        $diagnostico = json_decode($invitacion->diagnostico ?? '{}', true) ?: [];
        DB::table('metadatos_documentales')->where('id', $invitacion->id)->update([
            'diagnostico' => json_encode(array_merge($diagnostico, ['tipo_registro_origen' => self::METODO, 'etapa_deteccion' => $etapa],
                $movimiento ? ['movimiento_origen' => 'clasificacion'] : []), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);

        return true;
    }
}
