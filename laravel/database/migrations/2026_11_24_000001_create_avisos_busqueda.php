<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('avisos_busqueda', function(Blueprint $t) {
            $t->id();
            $t->foreignId('usuario_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('documento_id')->constrained('documentos_prueba')->cascadeOnDelete();
            $t->string('version',64);
            $t->string('huella',64);
            $t->string('modelo');
            $t->string('digest');
            $t->timestamp('leido_at')->nullable();
            $t->timestamp('created_at');
            $t->unique(['usuario_id','documento_id','version']);
        });
    }
    public function down(): void { Schema::dropIfExists('avisos_busqueda'); }
};
