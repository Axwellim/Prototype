<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CrearOperador extends Command
{
    protected $signature = 'documentos:crear-operador {--rol=administrador : administrador o consulta}';

    protected $description = 'Crea un operador local sin registro público';

    public function handle(): int
    {
        if (!in_array($this->option('rol'),['administrador','consulta'],true)) {
            $this->error('Selecciona administrador o consulta.');
            return self::FAILURE;
        }
        $name = $this->ask('Nombre del operador');
        $username = strtolower(trim((string) $this->ask('Usuario de acceso')));
        $password = $this->secret('Contraseña (mínimo 12 caracteres)');
        $confirmation = $this->secret('Repite la contraseña');
        $validator = Validator::make(
            ['name' => $name, 'username' => $username, 'password' => $password, 'password_confirmation' => $confirmation],
            ['name' => 'required|string|max:255', 'username' => ['required','string','min:3','max:50','regex:/\A[a-z0-9][a-z0-9._-]*\z/','unique:users,username'], 'password' => 'required|string|min:12|max:128|confirmed']
        );
        if ($validator->fails()) {
            $this->error('Verifica el nombre, un usuario único de 3 a 50 caracteres y una contraseña de al menos 12 caracteres, repetida correctamente.');

            return self::FAILURE;
        }
        $usuario = new User(['name' => $name, 'username' => $username, 'email'=>null, 'password' => $password]);
        $usuario->rol = $this->option('rol');
        $usuario->es_superusuario = !User::exists() && $usuario->rol==='administrador' && $username==='operador' && $name==='Operador Imantag';
        $usuario->save();
        $this->info('Operador creado. Ya puedes ingresar desde el navegador.');

        return self::SUCCESS;
    }
}
