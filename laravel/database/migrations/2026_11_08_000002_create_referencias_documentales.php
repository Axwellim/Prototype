<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('control_referencias',function(Blueprint $table){$table->unsignedInteger('id')->primary();});
        DB::table('control_referencias')->insert(['id'=>1]);
        Schema::create('referencias_documentales',function(Blueprint $table){
            $table->id();
            $table->foreignId('documento_id')->unique()->constrained('documentos_prueba')->restrictOnDelete();
            $table->string('grupo',100)->index();
            $table->string('particion',20)->index();
            $table->char('hash_original',64)->index();
            $table->boolean('usado_en_ajustes')->default(true);
            $table->boolean('activa')->default(true);
            $table->unsignedInteger('version')->default(1);
            $table->timestampsTz();
        });
        Schema::create('versiones_referencia',function(Blueprint $table){
            $table->id();
            $table->foreignId('referencia_id')->constrained('referencias_documentales')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('accion',20);
            $table->foreignId('usuario_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('validador_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('revision_metadatos_id')->constrained('revisiones_metadatos')->restrictOnDelete();
            $table->text('procedencia');
            $table->text('observaciones')->nullable();
            $table->char('hash_texto',64)->index();
            $table->char('huella',64);
            $table->longText('texto');
            $table->json('paginas');
            $table->json('metadatos');
            $table->timestampTz('created_at');
            $table->unique(['referencia_id','version']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('versiones_referencia');Schema::dropIfExists('referencias_documentales');Schema::dropIfExists('control_referencias');
    }
};
