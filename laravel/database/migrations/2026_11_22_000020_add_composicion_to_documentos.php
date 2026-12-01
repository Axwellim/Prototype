<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tipo detectado en cada página (oficio o invitación), si el documento mezcla tipos,
     * la decisión de la persona al archivarlo y la relación con las partes separadas.
     */
    public function up(): void
    {
        Schema::table('documentos_prueba', fn (Blueprint $table) => $table->json('composicion')->nullable());
    }

    public function down(): void
    {
        Schema::table('documentos_prueba', fn (Blueprint $table) => $table->dropColumn('composicion'));
    }
};
