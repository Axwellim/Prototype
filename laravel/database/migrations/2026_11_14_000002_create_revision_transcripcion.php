<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('documentos_prueba', function(Blueprint $table) {
            $table->string('transcripcion_confirmada_hash',64)->nullable();
            $table->foreignId('transcripcion_confirmada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('transcripcion_confirmada_at')->nullable();
        });
        Schema::create('lecturas_nube', function(Blueprint $table) {
            $table->id();
            $table->uuid('solicitud')->unique();
            $table->foreignId('documento_id')->constrained('documentos_prueba')->cascadeOnDelete();
            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('estado',25)->index();
            $table->string('huella_origen',64);
            $table->string('modelo');
            $table->json('entrada');
            $table->json('resultado')->nullable();
            $table->json('uso')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
            $table->index(['documento_id','id']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('lecturas_nube');
        Schema::table('documentos_prueba', function(Blueprint $table) {
            $table->dropForeign(['transcripcion_confirmada_por']);
            $table->dropColumn(['transcripcion_confirmada_hash','transcripcion_confirmada_por','transcripcion_confirmada_at']);
        });
    }
};
