<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('control_catalogos',fn(Blueprint $t)=>$t->unsignedSmallInteger('id')->primary());
        DB::table('control_catalogos')->insert(['id'=>1]);
        Schema::create('catalogos_institucionales',function(Blueprint $t){
            $t->id();$t->string('tipo',20);$t->string('nombre',150);$t->string('codigo',10);
            $t->text('descripcion')->nullable();$t->unsignedInteger('version')->default(1);$t->timestamps();
            $t->unique(['tipo','nombre']);$t->unique(['tipo','codigo']);
        });
        foreach(['comision'=>'comisiones','comunidad'=>'comunidades'] as $tipo=>$clave)
            foreach(config('clasificacion.'.$clave) as $nombre=>$codigo)
                DB::table('catalogos_institucionales')->insert(['tipo'=>$tipo,'nombre'=>$nombre,'codigo'=>$codigo,'version'=>1,'created_at'=>now(),'updated_at'=>now()]);
        Schema::create('versiones_competencias',function(Blueprint $t){
            $t->id();$t->foreignId('catalogo_id')->constrained('catalogos_institucionales')->restrictOnDelete();
            $t->unsignedInteger('version');$t->string('estado',20);$t->longText('texto');$t->text('fuente');
            $t->text('ubicacion');$t->text('url')->nullable();$t->date('vigente_desde');$t->date('vigente_hasta')->nullable();
            $t->foreignId('usuario_id')->constrained('users')->restrictOnDelete();$t->timestamp('created_at');
            $t->unique(['catalogo_id','version']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('versiones_competencias');Schema::dropIfExists('catalogos_institucionales');Schema::dropIfExists('control_catalogos');
    }
};
