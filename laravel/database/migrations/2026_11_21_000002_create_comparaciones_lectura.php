<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('documentos_prueba', fn(Blueprint $table)=>$table->uuid('fuente_uuid')->nullable());
        Schema::create('comparaciones_lectura', function(Blueprint $table){
            $table->id();
            $table->foreignId('documento_id')->constrained('documentos_prueba')->restrictOnDelete();
            $table->foreignId('version_referencia_id')->constrained('versiones_referencia')->restrictOnDelete();
            $table->foreignId('usuario_id')->constrained('users')->restrictOnDelete();
            $table->string('estado',25)->default('en_cola');
            $table->char('hash_original',64);
            $table->json('entrada');
            $table->json('resultado')->nullable();
            $table->text('error')->nullable();
            $table->timestampsTz();
            $table->index(['documento_id','estado']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('comparaciones_lectura');
        Schema::table('documentos_prueba',fn(Blueprint $table)=>$table->dropColumn('fuente_uuid'));
    }
};
