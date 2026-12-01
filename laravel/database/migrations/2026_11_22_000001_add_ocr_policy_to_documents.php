<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { Schema::table('documentos_prueba',fn(Blueprint $table)=>$table->boolean('ocr_habilitado')->default(true)); }
    public function down(): void { Schema::table('documentos_prueba',fn(Blueprint $table)=>$table->dropColumn('ocr_habilitado')); }
};
