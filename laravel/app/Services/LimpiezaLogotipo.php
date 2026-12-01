<?php
namespace App\Services;

class LimpiezaLogotipo
{
    public function limpiar(string $texto): string
    {
        // Consonante minúscula aislada entre fecha y tratamiento del destinatario.
        // No borrar iniciales mayúsculas, preposiciones ni letras dentro del cuerpo.
        $texto=preg_replace('/\A(?<fecha>[^\r\n]*\b\d{1,2}\h+de\h+(?:enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|octubre|noviembre|diciembre)\h+de[l]?\h+\d{4})\h*\R\h*[bcdfghjklmnpqrstvwxz]\h*\R(?=\s*(?:Ingenier[oa]|Licenciad[oa]|Doctor[ae]?|Señor[ae]?|Sr[ae]?\.)\b)/u',"$1\n",$texto)??$texto;
        // Solo dos rótulos aislados antes del identificador formal, nunca el cuerpo.
        $texto=preg_replace('/\A\h*(?:\p{L}[\p{L}\h-]{1,60})\h*\R\h*MUNICIPIO\h*\R(?=\h*(?:OFICIO|CIRCULAR|MEMORANDO|DELEGACI[ÓO]N)\b)/u','',$texto)??$texto;
        $texto=preg_replace('/\A\h*GAD\h+Parroquial\h*\R\h*\p{L}[\p{L}\h-]{1,60}\h*\R\h*[-–—]\h*[^\r\n]{2,80}?\h*[-–—]\h*\R(?=\h*(?:OFICIO|CIRCULAR|MEMORANDO|DELEGACI[ÓO]N)\b)/iu','',$texto)??$texto;
        // El período administrativo y la banda conjunta de contactos identifican
        // un pie gráfico. Un correo de firma aislado nunca basta para eliminarlo.
        if(preg_match('/(?:\A|\R)\h*Administraci[oó]n\h+20\d{2}\h*[-–—]\h*20\d{2}\h*\R(?<banda>[^\r\n]{1,300}(?:\R[^\r\n]{1,300}){0,2})\s*\z/iu',$texto,$footer,PREG_OFFSET_CAPTURE)){
            $band=$footer['banda'][0];
            if(preg_match('/[\w.+-]+@[\w.-]+\.[a-z]{2,}/iu',$band)
                && preg_match('/\b(?:www\.|https?:\/\/)/iu',$band)
                && preg_match('/\b\d{3,}\h+\d{3,}\h*[-–—]\h*\d{3,}\h+\d{3,}\b/u',$band)){
                $texto=rtrim(substr($texto,0,$footer[0][1]))."\n";
            }
        }
        // Pie gráfico después de una despedida completa: fragmento de web y
        // emblemas/símbolos. No retirar direcciones citadas en el cuerpo ni anexos.
        if(preg_match('/(?<cierre>\b(?:consideraci[óo]n\h+y\h+estima|atenci[óo]n\h+y\h+colaboraci[óo]n)[.!])\h*\R(?:\h*\R)+(?<banda>[^\r\n]{1,300}(?:\R\h*[A-Z])?)\s*\z/iu',$texto,$footer,PREG_OFFSET_CAPTURE)){
            $band=$footer['banda'][0];
            if(!preg_match('/\A\h*(?:Anexos?|Nota|Adjuntos?)\s*[:.]/iu',$band)
                && preg_match('/\b(?:www|waw|wwv|wvv)[.\\\\]/iu',$band)
                && preg_match('/[>\\\\]|\b[A-ZÁÉÍÓÚÑ]{4,}\h+[A-ZÁÉÍÓÚÑ]{4,}\b/u',$band)){
                $texto=rtrim(substr($texto,0,$footer['banda'][1]))."\n";
            }
        }
        // Banda final degradada: período administrativo, entidad, varios grupos
        // telefónicos y ruido gráfico juntos; nunca un correo aislado de firma.
        if(preg_match('/(?:\A|\R)(?<banda>[^\r\n]{1,300})\s*\z/u',$texto,$tail,PREG_OFFSET_CAPTURE)){
            $band=$tail['banda'][0];
            if(preg_match('/\b20\d{2}\h*[-–—]\h*20\d{2}\b/u',$band)
                && preg_match('/\b(?:gad|cad|parroqu\w*|administraci\w*)\b/iu',$band)
                && preg_match_all('/\d{3,}/u',$band)>=3
                && preg_match('/[<>€$]|\b[A-Z]\h+[A-Z]\b/u',$band)
                && !preg_match('/[.!?]\h*\z/u',$band)){
                $texto=rtrim(substr($texto,0,$tail[0][1]))."\n";
            }
        }
        // Una letra suelta después del bloque final de cargos no es una inicial
        // del firmante. No tocar anexos, enumeraciones ni letras dentro del cuerpo.
        if(preg_match('/\b(?:Atentament[eo]|ACEPTACI[ÓO]N\h+Y\h+SUSCRIPCI[ÓO]N)\b/iu',$texto)
            && preg_match('/(?:\A|\R)(?<cargo>[^\r\n]*\b(?:President[ae]|Director[ae]?|Representante\h+Legal|Secretari[oa])\b[^\r\n]*)\R\h*\R\h*[A-Z]\h*\s*\z/u',$texto,$end,PREG_OFFSET_CAPTURE)){
            $texto=rtrim(substr($texto,0,$end['cargo'][1]+strlen($end['cargo'][0])))."\n";
        }
        return $texto;
    }
}
