<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('secuencias_documentales', function (Blueprint $table) {
            $table->unsignedInteger('anio')->primary();
            $table->unsignedBigInteger('ultimo')->default(0);
        });
        Schema::create('metadatos_documentales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('documento_id')->constrained('documentos_prueba')->restrictOnDelete();
            $table->string('componente', 20);
            $table->string('estado', 30)->default('pendiente_modelo');
            $table->string('codigo_sistema')->nullable()->unique();
            $table->json('automaticos')->nullable();
            $table->json('diagnostico')->nullable();
            $table->timestampsTz();
            $table->unique(['documento_id', 'componente']);
        });
        Schema::create('revisiones_metadatos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('metadato_id')->constrained('metadatos_documentales')->restrictOnDelete();
            $table->foreignId('usuario_id')->constrained('users')->restrictOnDelete();
            $table->json('valores');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revisiones_metadatos');
        Schema::dropIfExists('metadatos_documentales');
        Schema::dropIfExists('secuencias_documentales');
    }
};
