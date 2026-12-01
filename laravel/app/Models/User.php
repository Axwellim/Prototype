<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    public function setUsernameAttribute(?string $value): void
    {
        $this->attributes['username'] = $value === null ? null : strtolower(trim($value));
    }
    public function esAdministrador(): bool
    {
        return $this->rol === 'administrador';
    }

    public function esSuperusuario(): bool { return (bool)$this->es_superusuario; }
    public function accesoLimitado(): bool { return !$this->esSuperusuario() && $this->comisiones_consulta !== null; }

    /** null concede todas, incluidas las comisiones que se creen posteriormente. */
    public function comisionesVisibles(): array
    {
        $catalogo=array_keys(config('clasificacion.comisiones'));
        return !$this->accesoLimitado()
            ? $catalogo : array_values(array_intersect($catalogo,$this->comisiones_consulta));
    }

    public function limitarComisiones($query, string $campo='a.comision')
    {
        return $this->accesoLimitado()
            ? $query->whereIn($campo,$this->comisionesVisibles()) : $query;
    }

    /** Archivo confirmado primero; antes de archivar se usa la clasificación.
     * Una carga aún sin clasificar solo es visible para quien la subió. */
    public function limitarDocumentos($query, string $columna='documentos_prueba.id')
    {
        if(!$this->accesoLimitado())return $query;
        $permitidas=$this->comisionesVisibles();
        return $query->whereExists(function($q)use($columna,$permitidas){
            $q->selectRaw('1')->from('documentos_prueba as permiso_doc')
                ->leftJoin('archivos_documentales as permiso_archivo','permiso_archivo.documento_id','=','permiso_doc.id')
                ->leftJoin('metadatos_documentales as permiso_meta',fn($j)=>$j->on('permiso_meta.documento_id','=','permiso_doc.id')->whereRaw("permiso_meta.componente = CASE WHEN permiso_doc.tipo_registro = 'invitacion' THEN 'invitacion' ELSE 'documento' END"))
                ->whereColumn('permiso_doc.id',$columna)->where(function($p)use($permitidas){
                    $p->whereIn('permiso_archivo.comision',$permitidas)->orWhere(function($s)use($permitidas){
                        $s->whereNull('permiso_archivo.documento_id')->where(function($m)use($permitidas){
                            $m->whereIn('permiso_meta.automaticos->comision',$permitidas)
                                ->orWhere(fn($n)=>$n->whereNull('permiso_meta.automaticos->comision')->where('permiso_doc.creado_por',$this->id));
                        });
                    });
                });
        });
    }
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'es_superusuario' => 'boolean',
            'comisiones_consulta' => 'array',
            'activo' => 'boolean',
            'version_acceso' => 'integer',
            'version_cuenta' => 'integer',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
