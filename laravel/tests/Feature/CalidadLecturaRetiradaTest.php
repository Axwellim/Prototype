<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CalidadLecturaRetiradaTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_aparece_en_configuracion_panel_ni_rutas_antiguas(): void
    {
        Bus::fake();Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['rol'=>'administrador']));
        foreach(['configuracion','panel'] as $ruta) {
            $this->get(route($ruta))->assertOk()->assertDontSee('Calidad de lectura')->assertDontSee('Documentos de referencia')->assertDontSee('Ejemplos revisados');
        }
        foreach(['/documentos-referencia','/configuracion/calidad-lectura','/configuracion/calidad-lectura/ejemplos'] as $ruta) {
            $this->get($ruta)->assertNotFound();
        }
        $this->post('/configuracion/calidad-lectura/ejemplos/1/comparar',['confirmacion'=>1])->assertNotFound();
        $this->assertDatabaseCount('comparaciones_lectura',0);
        Bus::assertNothingDispatched();Http::assertNothingSent();
    }
}
