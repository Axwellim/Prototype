<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('tipos_documentales')->insertOrIgnore(['nombre' => 'Invitación', 'clave' => 'invitacion', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Se conserva: puede estar asignado a documentos ya archivados.
    }
};
