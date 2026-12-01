<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccesoUsuarioTest extends TestCase
{
    use RefreshDatabase;

    public function test_ingresa_con_usuario_sin_distinguir_mayusculas_y_el_correo_no_es_credencial(): void
    {
        $u = User::factory()->create(['username'=>'operador.prueba','rol'=>'consulta','password'=>'ClaveSoloPrueba2026']);
        $this->get(route('login'))->assertOk()->assertSee('name="username"',false)->assertDontSee('name="email"',false);
        $this->post(route('login.store'),['email'=>$u->email,'password'=>'ClaveSoloPrueba2026'])->assertSessionHasErrors('username');
        $this->assertGuest();
        $this->post(route('login.store'),['username'=>$u->email,'password'=>'ClaveSoloPrueba2026'])
            ->assertSessionHasErrors(['username'=>'Introduce tu nombre de usuario, no tu correo electrónico.']);
        $this->assertGuest();
        $this->post(route('login.store'),['username'=>' OPERADOR.PRUEBA ','password'=>'ClaveSoloPrueba2026'])
            ->assertSessionHasNoErrors()->assertRedirect(route('gestion-documental'))->assertSessionHas('version_acceso',1);
        $this->assertAuthenticatedAs($u);
    }

    public function test_crea_sin_correo_y_rechaza_usuario_duplicado_o_invalido(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin);
        $datos = ['name'=>'Persona de prueba','username'=>' NUEVO.USUARIO ','rol'=>'consulta','activo'=>1,
            'password'=>'ClaveSoloPrueba2026','password_confirmation'=>'ClaveSoloPrueba2026'];
        $this->post(route('configuracion.usuarios.guardar'),$datos)->assertSessionHasNoErrors();
        $u = User::where('username','nuevo.usuario')->firstOrFail();
        $this->assertNull($u->email);
        $this->assertTrue(Hash::check('ClaveSoloPrueba2026',$u->password));
        $this->post(route('configuracion.usuarios.guardar'),$datos)->assertSessionHasErrors('username');
        foreach (['ab','con espacio','correo@example.test','_empieza','ácceso'] as $username) {
            $this->post(route('configuracion.usuarios.guardar'),array_replace($datos,compact('username')))->assertSessionHasErrors('username');
        }
        $this->get(route('configuracion.usuarios',['q'=>'nuevo.usuario']))->assertOk()->assertSee('nuevo.usuario');
        $this->assertDatabaseCount('users',2);
    }

    public function test_cambiar_usuario_revoca_sesiones_y_conserva_la_contrasena(): void
    {
        $admin = User::factory()->create();
        $u = User::factory()->create(['username'=>'anterior','rol'=>'consulta','password'=>'ClaveSoloPrueba2026']);
        $u->refresh();
        $hash = $u->password;
        $this->actingAs($admin)->put(route('configuracion.usuarios.actualizar',$u),[
            'name'=>$u->name,'username'=>'nuevo.acceso','rol'=>'consulta','activo'=>1,'version_cuenta'=>$u->version_cuenta,
        ])->assertSessionHasNoErrors();
        $u->refresh();
        $this->assertSame($hash,$u->password);
        $this->assertSame(2,$u->version_acceso);
        $this->actingAs($u)->withSession(['version_acceso'=>1])->get(route('panel'))->assertRedirect(route('login'));
        $this->post(route('login.store'),['username'=>'anterior','password'=>'ClaveSoloPrueba2026'])->assertSessionHasErrors('username');
        $this->post(route('login.store'),['username'=>'nuevo.acceso','password'=>'ClaveSoloPrueba2026'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($u);
        $this->assertDatabaseHas('actividades_documentales',['accion'=>'usuario_actualizado','usuario_id'=>$admin->id]);
    }

    public function test_cambiar_nombre_visible_no_cambia_usuario_de_acceso(): void
    {
        $u = User::factory()->create(['username'=>'acceso.fijo']);
        $u->refresh();
        $this->actingAs($u)->put(route('perfil.guardar'),[
            'name'=>'Nuevo nombre visible','username'=>'inyectado','version_cuenta'=>$u->version_cuenta,
        ])->assertSessionHasNoErrors();
        $this->assertSame('acceso.fijo',$u->fresh()->username);
        $this->get(route('perfil'))->assertOk()->assertSee('acceso.fijo')->assertSee('Nuevo nombre visible');
    }

    public function test_migracion_asigna_usuarios_unicos_sin_perder_cuentas_ni_contrasenas(): void
    {
        $migration = require database_path('migrations/2026_11_14_000001_add_username_to_users.php');
        $migration->down();
        $hash = Hash::make('ClaveAnteriorPrueba2026');
        foreach (['Operador@uno.test','operador@dos.test',null] as $email) {
            DB::table('users')->insert(['name'=>'Operador de prueba','email'=>$email,'password'=>$hash,'rol'=>'administrador','activo'=>true]);
        }
        $migration->up();
        $users = User::orderBy('id')->get();
        $this->assertSame('operador',$users[0]->username);
        $this->assertSame('operador-2',$users[1]->username);
        $this->assertCount(3,$users->pluck('username')->unique());
        foreach ($users as $u) {
            $this->assertSame($hash,$u->password);
            $this->assertTrue($u->activo);
            $this->assertSame('administrador',$u->rol);
        }
    }
}
