<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
class TiposDocumentales
{
    public function nombres(): array { return DB::table('tipos_documentales')->orderBy('id')->pluck('nombre')->all(); }
    /**
     * Tipos que puede proponer la IA para documentos. Invitación se reserva a las
     * invitaciones cargadas solas, para no cambiar la clasificación de los oficios.
     */
    public function clasificables(): array { return DB::table('tipos_documentales')->where('clave','!=','invitacion')->orderBy('id')->pluck('nombre')->all(); }
    /** Tipo de las invitaciones independientes; Oficio si el catálogo no tiene Invitación. */
    public function invitacion(): string {
        return DB::table('tipos_documentales')->where('clave','invitacion')->value('nombre') ?? 'Oficio';
    }
    public function regla(): string {
        return 'Tipo documental: elige únicamente entre '.json_encode($this->clasificables(),JSON_UNESCAPED_UNICODE).'. Clasifica por la forma y el encabezado del documento, no solo por su finalidad. Una comunicación formal que invita puede seguir siendo Oficio. Usa Oficio si ninguna otra categoría configurada está sustentada. No inventes tipos nuevos.';
    }
}
