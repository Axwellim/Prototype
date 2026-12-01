<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AjustesProcesamiento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SidebarTest extends TestCase
{
    use RefreshDatabase;

    public function test_configuracion_es_una_lista_y_los_ajustes_se_abren_por_separado(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['rol'=>'administrador']));
        $pagina = $this->get(route('configuracion'))->assertOk()
            ->assertDontSee('name="gemini_api_key"', false)
            ->assertDontSee('name="metadatos_ia"', false);
        foreach (['configuracion.apariencia','configuracion.ia','configuracion.usuarios','configuracion.catalogos','configuracion.busqueda','configuracion.ocr'] as $ruta) {
            $pagina->assertSee(route($ruta), false);
            $this->get(route($ruta))->assertOk()->assertSee(route('configuracion'), false);
        }
        $this->get(route('configuracion.ia'))->assertSee('name="gemini_api_key"', false)->assertDontSee('settings-list-item',false);
        $this->get(route('configuracion.ocr'))->assertSee('Tamaño máximo por archivo')->assertDontSee('name="gemini_api_key"',false);
        $this->actingAs(User::factory()->create(['rol'=>'consulta']));
        foreach (['configuracion','configuracion.apariencia','configuracion.ia','configuracion.ocr'] as $ruta) {
            $this->get(route($ruta))->assertForbidden();
        }
        Http::assertNothingSent();
    }

    public function test_las_paginas_nuevas_exigen_sesion_y_el_acceso_publico_no_muestra_el_menu(): void
    {
        foreach (['panel','gestion-documental','estadisticas','configuracion','configuracion.apariencia','configuracion.ia','configuracion.ocr','historial-actividad','perfil'] as $ruta) {
            $this->get(route($ruta))->assertRedirect(route('login'));
        }
        $this->post(route('configuracion.procesamiento'), ['metadatos_ia'=>0])->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk()->assertDontSee('id="app-sidebar"', false)->assertSee('name="password"', false);
    }

    public function test_registrar_documento_conserva_formulario_seguimiento_y_rutas_del_ocr(): void
    {
        Http::preventStrayRequests();
        Bus::fake();
        $this->actingAs(User::factory()->create());
        $html = $this->get('/documentos')->assertOk()->assertSee('Registrar documento')
            ->assertSee('id="upload-form"', false)->assertSee('id="document-list"', false)
            ->assertSee('data-status-url=', false)->assertSee('carga-compuesta.js')->getContent();
        $this->assertStringNotContainsString('name="gemini_api_key"', $html);
        $this->assertMatchesRegularExpression('/class="sidebar-link is-active"[^>]*aria-current="page"[^>]*>.*?Registrar documento/s', $html);
        Http::assertNothingSent();
        Bus::assertNothingDispatched();
    }

    public function test_destinos_pendientes_son_navegables_y_no_muestran_funciones_como_implementadas(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('gestion-documental'))->assertOk()->assertSee('Búsqueda inteligente')->assertSee('id="archive-smart-toggle"',false);
        $this->get(route('estadisticas'))->assertOk()->assertSee('Documentos por comisión');
        $this->get(route('historial-actividad'))->assertOk()->assertSee('Todavía no se registran operaciones.');
        $this->get(route('panel'))->assertOk()->assertSee('Panel principal')->assertSee(route('documentos.index'));
        $this->assertDatabaseCount('documentos_prueba', 0);
    }

    public function test_configuracion_reutiliza_el_guardado_actual_y_conserva_la_clave_sin_exponerla(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());
        $clave = 'clave_ficticia_solo_para_sidebar_123456789';
        $this->from(route('configuracion.ia'))->post(route('configuracion.procesamiento'), [
            'metadatos_ia'=>1, 'proveedor_ia'=>'gemini', 'modelo_gemini'=>'gemini-2.5-flash', 'gemini_api_key'=>$clave,
        ])->assertRedirect(route('configuracion.ia'));
        $this->get(route('configuracion.ia'))->assertOk()->assertSee('Guardada')->assertDontSee($clave);
        $this->post(route('configuracion.procesamiento'), ['metadatos_ia'=>0, 'gemini_api_key'=>''])->assertRedirect();
        $this->assertFalse(app(AjustesProcesamiento::class)->iaActiva());
        $this->assertSame($clave, app(AjustesProcesamiento::class)->claveGemini());
        Http::assertNothingSent();
    }

    public function test_el_perfil_usa_la_cuenta_actual_y_salir_invalida_la_sesion(): void
    {
        $usuario = User::factory()->create(['name'=>'Persona <script>prueba</script>']);
        $this->actingAs($usuario)->get(route('perfil'))->assertOk()->assertSee($usuario->name)
            ->assertDontSee('<script>prueba</script>', false)->assertDontSee($usuario->email)->assertDontSee('Correo de contacto');
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->get(route('panel'))->assertRedirect(route('login'));
    }
}
