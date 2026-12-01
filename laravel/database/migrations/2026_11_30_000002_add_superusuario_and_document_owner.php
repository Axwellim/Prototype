<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void {
        Schema::table('users',fn(Blueprint $t)=>$t->boolean('es_superusuario')->default(false));
        // Se identifica la cuenta instalada una sola vez; los permisos posteriores
        // dependen de la marca persistida, nunca de un nombre enviado por formulario.
        DB::table('users')->where('username','operador')->where('name','Operador Imantag')
            ->update(['es_superusuario'=>true,'rol'=>'administrador','activo'=>true,'comisiones_consulta'=>null]);
        Schema::table('documentos_prueba',fn(Blueprint $t)=>$t->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete());
    }
    public function down(): void {
        Schema::table('documentos_prueba',fn(Blueprint $t)=>$t->dropConstrainedForeignId('creado_por'));
        Schema::table('users',fn(Blueprint $t)=>$t->dropColumn('es_superusuario'));
    }
};
