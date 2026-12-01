<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 50)->nullable();
            $table->string('email')->nullable()->change();
        });
        $usados = [];
        foreach (DB::table('users')->orderBy('id')->get(['id','name','email']) as $usuario) {
            $origen = $usuario->email ? explode('@', $usuario->email)[0] : $usuario->name;
            $base = trim(preg_replace('/[^a-z0-9._-]+/', '-', strtolower(Str::ascii($origen))), '.-_');
            if (strlen($base) < 3) $base = 'usuario-'.$usuario->id;
            $base = substr($base, 0, 50);
            $username = $base;
            for ($n = 2; isset($usados[$username]); $n++) {
                $sufijo = '-'.$n;
                $username = substr($base, 0, 50 - strlen($sufijo)).$sufijo;
            }
            $usados[$username] = true;
            DB::table('users')->where('id', $usuario->id)->update(['username'=>$username]);
        }
        Schema::table('users', fn (Blueprint $table) => $table->string('username',50)->nullable(false)->change());
        DB::statement('CREATE UNIQUE INDEX users_username_lower_unique ON users (LOWER(username))');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX users_username_lower_unique');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('username'));
        // El correo permanece opcional para conservar cuentas creadas sin correo.
    }
};
