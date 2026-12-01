<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PerfilTest extends TestCase
{
    use RefreshDatabase;

    public function test_cada_rol_puede_cambiar_su_nombre_sin_modificar_permisos(): void
    {
        foreach (['administrador', 'consulta'] as $rol) {
            $u = User::factory()->create(['rol'=>$rol]);
            $otra = User::factory()->create();
            $this->actingAs($u)->get(route('perfil'))->assertOk()->assertSee('Nombre visible');
            $this->put(route('perfil.guardar'), ['name'=>'  Nombre actualizado  ', 'version_cuenta'=>$u->version_cuenta,
                'rol'=>'administrador', 'email'=>'otro@example.test', 'usuario_id'=>$otra->id])
                ->assertRedirect(route('perfil'))->assertSessionHasNoErrors();
            $this->assertSame('Nombre actualizado', $u->fresh()->name);
            $this->assertSame($rol, $u->fresh()->rol);
            $this->assertSame($u->email, $u->fresh()->email);
            $this->assertSame($otra->name, $otra->fresh()->name);
            $this->assertDatabaseHas('actividades_documentales', ['accion'=>'perfil_actualizado','usuario_id'=>$u->id]);
        }
    }

    public function test_foto_privada_se_puede_reemplazar_y_quitar(): void
    {
        Storage::fake('perfiles');
        $u = User::factory()->create();
        $this->actingAs($u);
        $this->get(route('perfil.foto'))->assertNotFound();
        $this->put(route('perfil.guardar'), ['name'=>$u->name, 'version_cuenta'=>$u->version_cuenta,
            'foto'=>UploadedFile::fake()->image('foto.png', 80, 80)])->assertSessionHasNoErrors();
        $primera = $u->fresh()->foto_perfil;
        Storage::disk('perfiles')->assertExists($primera);
        $this->get(route('perfil.foto'))->assertOk()->assertHeader('X-Content-Type-Options','nosniff');
        $this->get(route('panel'))->assertOk()->assertSee(route('perfil.foto'), false);
        $otro = User::factory()->create();
        $this->actingAs($otro)->get(route('perfil.foto'))->assertNotFound();
        $this->actingAs($u->fresh())->put(route('perfil.guardar'), ['name'=>$u->name,
            'version_cuenta'=>$u->fresh()->version_cuenta,'foto'=>UploadedFile::fake()->image('nueva.jpg')])->assertSessionHasNoErrors();
        Storage::disk('perfiles')->assertMissing($primera);
        $segunda = $u->fresh()->foto_perfil;
        $this->actingAs($u->fresh())->put(route('perfil.guardar'), ['name'=>$u->name,
            'version_cuenta'=>$u->fresh()->version_cuenta,'quitar_foto'=>1])->assertSessionHasNoErrors();
        Storage::disk('perfiles')->assertMissing($segunda);
        $this->assertNull($u->fresh()->foto_perfil);
        $this->get(route('perfil.foto'))->assertNotFound();
    }

    public function test_rechaza_archivos_no_admitidos_y_cambios_obsoletos_sin_dejar_fotos(): void
    {
        Storage::fake('perfiles');
        $u = User::factory()->create();
        $this->actingAs($u);
        foreach ([UploadedFile::fake()->create('foto.svg', 1, 'image/svg+xml'),
            UploadedFile::fake()->image('grande.png')->size(2049),
            UploadedFile::fake()->image('ancha.png', 4097, 2)] as $foto) {
            $this->put(route('perfil.guardar'), ['name'=>$u->name,'version_cuenta'=>$u->version_cuenta,'foto'=>$foto])->assertSessionHasErrors('foto');
        }
        $u->increment('version_cuenta');
        $this->put(route('perfil.guardar'), ['name'=>'Otro nombre','version_cuenta'=>1,
            'foto'=>UploadedFile::fake()->image('fallida.png')])->assertSessionHasErrors('version_cuenta');
        $this->assertSame([], Storage::disk('perfiles')->allFiles());
        $this->assertSame($u->name, $u->fresh()->name);
        $this->put(route('perfil.guardar'), ['name'=>'   ','version_cuenta'=>$u->version_cuenta])->assertSessionHasErrors('name');
    }

    public function test_las_rutas_de_perfil_exigen_autenticacion(): void
    {
        $this->put(route('perfil.guardar'), [])->assertRedirect(route('login'));
        $this->get(route('perfil.foto'))->assertRedirect(route('login'));
    }
}
