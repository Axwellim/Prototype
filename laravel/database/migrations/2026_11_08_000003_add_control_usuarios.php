<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('activo')->default(true);
            $table->unsignedInteger('version_acceso')->default(1);
            $table->unsignedInteger('version_cuenta')->default(1);
        });
        Schema::create('control_usuarios', function (Blueprint $table) { $table->unsignedSmallInteger('id')->primary(); });
        DB::table('control_usuarios')->insert(['id'=>1]);
    }
    public function down(): void
    {
        Schema::dropIfExists('control_usuarios');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['activo','version_acceso','version_cuenta']));
    }
};
