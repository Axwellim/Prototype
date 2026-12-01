<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('rol', 20)->default('consulta');
        });
        // Las cuentas anteriores ya tenían acceso de escritura; conservar ese acceso.
        DB::table('users')->update(['rol'=>'administrador']);
        Schema::create('archivos_documentales', function (Blueprint $table) {
            $table->foreignId('documento_id')->primary()->constrained('documentos_prueba')->restrictOnDelete();
            $table->foreignId('revision_id')->constrained('revisiones_metadatos')->restrictOnDelete();
            $table->string('comision',100)->index();
            $table->string('tipo_movimiento',10)->index();
            $table->date('fecha_documento')->index();
            $table->string('comunidad',100)->nullable()->index();
            $table->string('tipo_documental',30)->default('Oficio');
            $table->string('numero_documento')->nullable();
            $table->text('resumen')->nullable();
            $table->text('asunto')->nullable();
            $table->timestampTz('archivado_at');
            $table->boolean('texto_revision_pendiente')->default(false);
            $table->timestampsTz();
        });
        Schema::create('actividades_documentales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('documento_id')->nullable()->constrained('documentos_prueba')->restrictOnDelete();
            $table->string('accion',50)->index();
            $table->json('antes')->nullable();
            $table->json('despues')->nullable();
            $table->timestampTz('created_at')->index();
        });
        // Recuperar únicamente confirmaciones humanas válidas, nunca predicciones de IA.
        $ultima = DB::table('revisiones_metadatos')->selectRaw('MAX(id) AS id')->groupBy('metadato_id');
        DB::table('revisiones_metadatos as r')->join('metadatos_documentales as m','m.id','=','r.metadato_id')
            ->whereIn('r.id',$ultima)->where('m.componente','documento')->select('r.*','m.documento_id')
            ->orderBy('r.id')->get()->each(function ($r) {
                $doc=App\Models\DocumentoPrueba::withTrashed()->find($r->documento_id);
                $valores=json_decode($r->valores,true);
                if ($doc && $doc->estado_procesamiento === 'completado' && is_array($valores)
                    && array_key_exists($valores['comision']??'',config('clasificacion.comisiones'))
                    && in_array($valores['tipo_movimiento']??null,['Recibido','Enviado'],true)) {
                    app(App\Services\ArchivoDocumental::class)->sincronizar($doc,$valores,$r->id,$r->created_at);
                }
            });
    }
    public function down(): void
    {
        Schema::dropIfExists('actividades_documentales');
        Schema::dropIfExists('archivos_documentales');
        Schema::table('users', fn(Blueprint $table)=>$table->dropColumn('rol'));
    }
};
