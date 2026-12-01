<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('indices_busqueda',function(Blueprint $t){
            $t->foreignId('documento_id')->primary()->constrained('documentos_prueba')->restrictOnDelete();
            $t->uuid('solicitud');$t->string('estado',20);$t->string('huella',64)->nullable();$t->string('modelo',100)->nullable();
            $t->string('digest',100)->nullable();$t->string('error',500)->nullable();$t->timestamps();
        });
        Schema::create('fragmentos_busqueda',function(Blueprint $t){
            $t->id();$t->foreignId('documento_id')->constrained('documentos_prueba')->restrictOnDelete();
            $t->unsignedInteger('pagina');$t->unsignedInteger('orden');$t->string('origen',30);$t->longText('texto');$t->json('vector');
            $t->unique(['documento_id','orden']);
        });
    }
    public function down(): void {Schema::dropIfExists('fragmentos_busqueda');Schema::dropIfExists('indices_busqueda');}
};
