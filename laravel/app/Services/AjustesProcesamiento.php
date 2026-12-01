<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;

class AjustesProcesamiento
{
    public function ocrActivo(): bool
    {
        return (bool)(DB::table('ajustes_procesamiento')->where('clave','ocr_habilitado')->value('activo')??true);
    }

    public function iaActiva(): bool
    {
        // Leer en cada tarea: el trabajador permanece abierto entre documentos.
        return (bool) (DB::table('ajustes_procesamiento')->where('clave', 'metadatos_ia')->value('activo') ?? true);
    }

    public function guardar(bool $activo): void
    {
        DB::table('ajustes_procesamiento')->updateOrInsert(['clave' => 'metadatos_ia'], ['activo' => $activo]);
    }

    public function proveedor(): string
    {
        return DB::table('ajustes_procesamiento')->where('clave', 'proveedor_ia')->value('valor') === 'gemini' ? 'gemini' : 'local';
    }

    public function modeloGemini(): string
    {
        $modelo = DB::table('ajustes_procesamiento')->where('clave', 'modelo_gemini')->value('valor');
        return array_key_exists($modelo ?? '', config('gemini.modelos')) ? $modelo : config('gemini.modelo');
    }

    public function tieneClaveGemini(): bool
    {
        return (bool) DB::table('ajustes_procesamiento')->where('clave', 'clave_gemini')->value('valor');
    }

    public function claveGemini(): string
    {
        $valor = DB::table('ajustes_procesamiento')->where('clave', 'clave_gemini')->value('valor');
        if (! $valor) throw new \RuntimeException('Configura la clave API de Gemini en Configuración.');
        try {
            return Crypt::decryptString($valor);
        } catch (\Throwable) {
            throw new \RuntimeException('No se pudo leer la clave de Gemini. Vuelve a guardarla en Configuración.');
        }
    }

    public function guardarProveedor(string $proveedor, string $modelo, ?string $clave = null): void
    {
        DB::transaction(function () use ($proveedor, $modelo, $clave) {
            foreach (['proveedor_ia' => $proveedor, 'modelo_gemini' => $modelo] as $nombre => $valor) {
                DB::table('ajustes_procesamiento')->updateOrInsert(['clave' => $nombre], ['valor' => $valor, 'activo' => true]);
            }
            if ($clave !== null && $clave !== '') {
                DB::table('ajustes_procesamiento')->updateOrInsert(['clave' => 'clave_gemini'], ['valor' => Crypt::encryptString($clave), 'activo' => true]);
            }
        });
    }

    public function modeloIa(): string
    {
        return $this->proveedor() === 'gemini' ? 'gemini:'.$this->modeloGemini() : config('clasificacion.modelo');
    }

    public function omitir(int $documentoId): void
    {
        DB::table('metadatos_documentales')->insertOrIgnore([
            'documento_id' => $documentoId, 'componente' => 'documento',
            'estado' => 'ia_desactivada', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('metadatos_documentales')->where('documento_id', $documentoId)->where('componente', 'documento')
            ->update(['estado' => 'ia_desactivada', 'updated_at' => now()]);
    }
}
