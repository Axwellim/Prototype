<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UsuariosConfiguracionTest extends TestCase
{
    use RefreshDatabase;
    private function datos(User $u, array $extra=[]): array
    {
        $u->refresh();
        return array_replace(['name'=>$u->name,'username'=>$u->username,'email'=>$u->email,'rol'=>$u->rol,'activo'=>1,'version_cuenta'=>$u->version_cuenta],$extra);
    }
    public function test_consulta_no_puede_administrar_cuentas(): void
    {
        $u=User::factory()->create(['rol'=>'consulta']);$this->actingAs($u);
        $this->get(route('configuracion.usuarios'))->assertForbidden();
        $this->get(route('configuracion.usuarios.crear'))->assertForbidden();
        $this->get(route('configuracion.usuarios.editar',$u))->assertForbidden();
        $this->post(route('configuracion.usuarios.guardar'),[])->assertForbidden();
        $this->put(route('configuracion.usuarios.actualizar',$u),$this->datos($u,['rol'=>'administrador']))->assertForbidden();
        $this->assertDatabaseCount('users',1);
    }
    public function test_creacion_guarda_hash_y_audita_sin_contrasenas(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('configuracion'))->assertOk()->assertSee('Administrar usuarios');
        $this->get(route('configuracion.usuarios.crear'))->assertOk()->assertSee('Crear usuario');
        $this->post(route('configuracion.usuarios.guardar'),['name'=>'Nueva cuenta','username'=>'nueva.cuenta','email'=>'NUEVA@example.test','rol'=>'consulta','activo'=>1,
            'password'=>'ClaveSoloDePrueba2026','password_confirmation'=>'ClaveSoloDePrueba2026'])->assertRedirect(route('configuracion.usuarios'));
        $u=User::where('email','nueva@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('ClaveSoloDePrueba2026',$u->password));$this->assertSame('consulta',$u->rol);
        $this->assertTrue($u->activo);
        $a=DB::table('actividades_documentales')->where('accion','usuario_creado')->first();
        $this->assertNotNull($a);$this->assertStringNotContainsString('ClaveSoloDePrueba2026',$a->despues);
        $this->assertStringNotContainsString($u->password,$a->despues);
        $this->get(route('configuracion.usuarios',['q'=>'Nueva']))->assertOk()->assertSee('Nueva cuenta');
    }
    public function test_validacion_no_filtra_contrasenas_ni_permite_roles_desconocidos(): void
    {
        $this->actingAs(User::factory()->create());
        $this->post(route('configuracion.usuarios.guardar'),['name'=>'A','username'=>'cuenta.prueba','email'=>'a@example.test','rol'=>'superusuario','activo'=>1,
            'password'=>'secreto','password_confirmation'=>'otro'])->assertSessionHasErrors(['rol','password'])->assertSessionMissing('_old_input.password')->assertSessionMissing('_old_input.password_confirmation');
        $this->assertDatabaseCount('users',1);
    }
    public function test_cambios_son_versionados_y_no_sobrescriben_otro_formulario(): void
    {
        $admin=User::factory()->create();$u=User::factory()->create(['rol'=>'consulta']);$this->actingAs($admin);
        $datos=$this->datos($u,['name'=>'Nombre nuevo']);
        $this->put(route('configuracion.usuarios.actualizar',$u),$datos)->assertSessionHasNoErrors();
        $this->put(route('configuracion.usuarios.actualizar',$u),$datos+['password'=>'ClaveNuevaSoloPrueba','password_confirmation'=>'ClaveNuevaSoloPrueba'])->assertSessionHasErrors('version_cuenta');
        $u->refresh();$this->assertSame('Nombre nuevo',$u->name);$this->assertSame(2,$u->version_cuenta);$this->assertSame(1,$u->version_acceso);
        $this->get(route('configuracion.usuarios.editar',$u))->assertOk();
    }
    public function test_no_se_puede_desactivar_ni_degradar_la_cuenta_propia(): void
    {
        $u=User::factory()->create();$this->actingAs($u);
        foreach([['activo'=>0],['rol'=>'consulta']] as $cambio)
            $this->put(route('configuracion.usuarios.actualizar',$u),$this->datos($u,$cambio))->assertSessionHasErrors('rol');
        $this->assertTrue($u->fresh()->activo);$this->assertSame('administrador',$u->fresh()->rol);
    }
    public function test_desactivacion_impide_login_y_revoca_sesion_existente(): void
    {
        $admin=User::factory()->create();$u=User::factory()->create(['rol'=>'consulta','password'=>'ClaveSoloDePrueba2026']);
        $this->actingAs($admin)->put(route('configuracion.usuarios.actualizar',$u),$this->datos($u,['activo'=>0]))->assertSessionHasNoErrors();
        $this->actingAs($u->fresh())->withSession(['version_acceso'=>1])->get(route('gestion-documental'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->post(route('login.store'),['username'=>$u->username,'password'=>'ClaveSoloDePrueba2026'])->assertSessionHasErrors('username');
        $this->assertGuest();
        $this->assertDatabaseCount('users',2);
    }
    public function test_reactivar_no_revive_sesion_antigua_y_permite_nuevo_login(): void
    {
        $admin=User::factory()->create();$u=User::factory()->create(['rol'=>'consulta','activo'=>false,'version_acceso'=>2,'password'=>'ClaveSoloDePrueba2026']);
        $this->actingAs($admin)->put(route('configuracion.usuarios.actualizar',$u),$this->datos($u))->assertSessionHasNoErrors();
        $this->actingAs($u->fresh())->withSession(['version_acceso'=>1])->get(route('gestion-documental'))->assertRedirect(route('login'));
        $this->post(route('login.store'),['username'=>$u->username,'password'=>'ClaveSoloDePrueba2026'])->assertSessionHasNoErrors()->assertRedirect(route('gestion-documental'));
        $this->assertAuthenticatedAs($u->fresh());
        $this->get(route('gestion-documental'))->assertOk();
    }
    public function test_cambiar_rol_y_contrasena_revoca_sesion_y_conserva_historial(): void
    {
        $admin=User::factory()->create();$u=User::factory()->create();$this->actingAs($admin);
        $this->put(route('configuracion.usuarios.actualizar',$u),$this->datos($u,['rol'=>'consulta','password'=>'ClaveCambiadaPrueba2026','password_confirmation'=>'ClaveCambiadaPrueba2026']))->assertSessionHasNoErrors();
        $u->refresh();$this->assertSame(2,$u->version_acceso);$this->assertTrue(Hash::check('ClaveCambiadaPrueba2026',$u->password));
        $this->actingAs($u)->withSession(['version_acceso'=>1])->get(route('panel'))->assertRedirect(route('login'));
        $this->assertDatabaseHas('actividades_documentales',['accion'=>'usuario_actualizado','usuario_id'=>$admin->id]);
    }
    public function test_cambio_propio_de_contrasena_conserva_sesion_actual_y_revoca_anteriores(): void
    {
        $u=User::factory()->create();$this->actingAs($u)->withSession(['version_acceso'=>1]);
        $this->put(route('configuracion.usuarios.actualizar',$u),$this->datos($u,['password'=>'ClavePropiaSoloPrueba','password_confirmation'=>'ClavePropiaSoloPrueba']))->assertSessionHasNoErrors()->assertSessionHas('version_acceso',2);
        $this->get(route('configuracion.usuarios'))->assertOk();
        $this->withSession(['version_acceso'=>1])->get(route('panel'))->assertRedirect(route('login'));
    }
    public function test_correo_duplicado_no_se_admite_aunque_cambien_mayusculas(): void
    {
        $admin=User::factory()->create();User::factory()->create(['email'=>'Otro@Example.test']);$this->actingAs($admin);
        $this->post(route('configuracion.usuarios.guardar'),['name'=>'Duplicado','username'=>'otra.cuenta','email'=>'otro@example.test','rol'=>'consulta','activo'=>1,
            'password'=>'ClaveSoloDePrueba2026','password_confirmation'=>'ClaveSoloDePrueba2026'])->assertSessionHasErrors('email');
        $this->assertDatabaseCount('users',2);
    }
}
