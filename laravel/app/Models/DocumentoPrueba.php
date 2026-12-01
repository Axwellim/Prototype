<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class DocumentoPrueba extends Model
{
    use SoftDeletes;

    protected $table = 'documentos_prueba';

    protected $fillable = ['uuid', 'nombre_original', 'tipo_archivo', 'tamano_bytes', 'hash_sha256', 'ruta_privada', 'numero_paginas', 'estado_procesamiento', 'fecha_carga', 'solicitud_uuid', 'modo_ocr', 'encolado_at', 'procesamiento_inicio', 'procesamiento_fin', 'intentos', 'duracion_total_ms', 'metodos_extraccion', 'error_procesamiento', 'ruta_pdf', 'hash_pdf', 'tamano_pdf', 'politica_digitalizacion', 'tipo_registro', 'componentes', 'invitacion_nombre', 'ruta_invitacion', 'hash_invitacion', 'tamano_invitacion', 'paginas_invitacion', 'composicion'];

    protected $hidden = ['ruta_privada', 'ruta_pdf', 'ruta_invitacion', 'componentes'];

    protected function casts(): array
    {
        return ['componentes' => 'array', 'composicion' => 'array','fecha_carga' => 'immutable_datetime', 'tamano_bytes' => 'integer', 'numero_paginas' => 'integer', 'encolado_at' => 'immutable_datetime', 'procesamiento_inicio' => 'immutable_datetime', 'procesamiento_fin' => 'immutable_datetime', 'intentos' => 'integer', 'duracion_total_ms' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function metadatosIdentidad(): HasMany
    {
        return $this->hasMany(MetadatoDocumental::class,'documento_id')->select('id','documento_id','componente','codigo_sistema');
    }

    public function getCodigoVisibleAttribute(): string
    {
        $componente=$this->tipo_registro==='invitacion'?'invitacion':'documento';
        return $this->metadatosIdentidad->firstWhere('componente',$componente)?->codigo_sistema ?: 'Código pendiente';
    }

    public function getCodigoArchivoAttribute(): string
    {
        return preg_replace('/[^A-Za-z0-9._-]/','_',\Illuminate\Support\Str::ascii($this->codigo_visible));
    }

    public function scopeRetirablesDelHistorial($query)
    {
        return $query->where('estado_procesamiento', 'completado')
            ->whereExists(fn($q) => $q->selectRaw('1')->from('archivos_documentales as archivado')->whereColumn('archivado.documento_id', 'documentos_prueba.id')->where('archivado.texto_revision_pendiente', false))
            ->where(fn($q)=>$q->whereNull('composicion->separacion_estado')->orWhere('composicion->separacion_estado','!=','en_cola'))
            ->whereNotExists(fn($q) => $q->selectRaw('1')->from('archivos_documentales as a')->whereColumn('a.documento_id', 'documentos_prueba.id')->where('a.texto_revision_pendiente', true))
            ->whereNotExists(fn($q) => $q->selectRaw('1')->from('lecturas_nube as l')->whereColumn('l.documento_id', 'documentos_prueba.id')->whereIn('l.estado', ['en_cola', 'procesando']))
            ->whereNotExists(fn($q) => $q->selectRaw('1')->from('ejecuciones_clasificacion as e')->whereColumn('e.documento_id', 'documentos_prueba.id')->whereIn('e.estado', ['en_cola', 'procesando']))
            ->whereNotExists(fn($q) => $q->selectRaw('1')->from('metadatos_documentales as m')->whereColumn('m.documento_id', 'documentos_prueba.id')->whereIn('m.estado', ['en_cola', 'procesando']));
    }

    public function extracciones(): HasMany
    {
        return $this->hasMany(ExtraccionDocumento::class, 'documento_id');
    }

    public function evaluaciones(): HasMany
    {
        return $this->hasMany(EvaluacionOcr::class, 'documento_id');
    }
}
