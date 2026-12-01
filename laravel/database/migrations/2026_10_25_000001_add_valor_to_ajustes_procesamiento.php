<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ajustes_procesamiento', fn (Blueprint $table) => $table->text('valor')->nullable());
    }

    public function down(): void
    {
        Schema::table('ajustes_procesamiento', fn (Blueprint $table) => $table->dropColumn('valor'));
    }
};
