<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ejecuciones_clasificacion', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('documento_id')->constrained('documentos_prueba')->restrictOnDelete();
            $table->string('estado', 30)->default('en_cola');
            $table->string('modelo');
            $table->string('version_prompt');
            $table->json('solicitud')->nullable();
            $table->json('respuesta')->nullable();
            $table->json('metadatos')->nullable();
            $table->text('error')->nullable();
            $table->unsignedBigInteger('duracion_ms')->nullable();
            $table->timestampsTz();
            $table->index(['documento_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ejecuciones_clasificacion');
    }
};
