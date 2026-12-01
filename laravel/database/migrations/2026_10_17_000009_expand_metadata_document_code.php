<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('metadatos_documentales', fn (Blueprint $table) => $table->string('codigo_sistema', 512)->nullable()->change());
    }

    public function down(): void
    {
        // Se conserva la longitud ampliada para no truncar identificadores ya emitidos.
    }
};
