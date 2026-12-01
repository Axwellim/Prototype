<?php

namespace Tests\Feature;

use App\Jobs\ClasificarDocumento;
use App\Models\DocumentoPrueba;
use App\Models\User;
use App\Services\AjustesProcesamiento;
use App\Services\ClasificadorLocal;
use App\Services\ColaClasificacion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class DebugProcesamientoTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_interruptor_requiere_sesion_y_valida_el_valor(): void
    {
        $this->post('/debug/procesamiento', ['metadatos_ia' => 0])->assertRedirect('/ingresar');
        $this->actingAs(User::factory()->create())->postJson('/debug/procesamiento', ['metadatos_ia' => 'incorrecto'])->assertUnprocessable();
        $this->assertTrue(app(AjustesProcesamiento::class)->iaActiva());
    }

    public function test_desactivar_y_reactivar_persiste_y_no_repite_la_transcripcion(): void
    {
        Bus::fake();
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());
        $doc = $this->documento();
        $this->post('/debug/procesamiento', ['metadatos_ia' => 0])->assertRedirect();
        $this->assertFalse((new AjustesProcesamiento)->iaActiva());
        $this->assertFalse(app(ColaClasificacion::class)->encolar($doc));
        Bus::assertNothingDispatched();
        $this->assertDatabaseCount('ejecuciones_clasificacion', 0);
        $this->getJson('/documentos/estados?uuids[]='.$doc->uuid)->assertOk()
            ->assertJsonPath('documentos.0.estado_general', 'completado')
            ->assertJsonPath('documentos.0.estado_etiqueta', 'Solo transcripción')
            ->assertJsonPath('documentos.0.listo_revision', true);
        $this->get('/documentos')->assertOk()->assertSee('Solo transcripción');
        $this->get(route('configuracion.ia'))->assertOk()->assertSee('Completar datos con IA');
        $this->post('/documentos/'.$doc->uuid.'/clasificar')->assertStatus(409);
        $this->post('/debug/procesamiento', ['metadatos_ia' => 1])->assertRedirect();
        $this->post('/documentos/'.$doc->uuid.'/clasificar')->assertRedirect();
        Bus::assertDispatched(ClasificarDocumento::class);
        $this->assertSame('completado', $doc->fresh()->estado_procesamiento);
        Http::assertNothingSent();
    }

    public function test_una_tarea_pendiente_respeta_el_interruptor_sin_borrar_metadatos(): void
    {
        Bus::fake();
        Http::preventStrayRequests();
        $doc = $this->documento();
        app(ColaClasificacion::class)->encolar($doc);
        DB::table('metadatos_documentales')->where('documento_id', $doc->id)->update(['automaticos' => '{"comunidad":"Casco Parroquial"}']);
        $run = DB::table('ejecuciones_clasificacion')->first();
        app(AjustesProcesamiento::class)->guardar(false);
        (new ClasificarDocumento($doc->id, $run->id))->handle(app(ClasificadorLocal::class));
        $this->assertDatabaseHas('ejecuciones_clasificacion', ['id' => $run->id, 'estado' => 'omitido_debug']);
        $this->assertDatabaseHas('metadatos_documentales', ['documento_id' => $doc->id, 'estado' => 'ia_desactivada']);
        $this->assertSame(['comunidad' => 'Casco Parroquial'], json_decode(
            DB::table('metadatos_documentales')->where('documento_id', $doc->id)->value('automaticos'), true, 512, JSON_THROW_ON_ERROR));
        Http::assertNothingSent();
        app(AjustesProcesamiento::class)->guardar(true);
        $this->assertTrue(app(ColaClasificacion::class)->encolar($doc));
    }

    private function documento(): DocumentoPrueba
    {
        return DocumentoPrueba::create([
            'uuid' => (string) Str::uuid(), 'nombre_original' => 'prueba.png', 'tipo_archivo' => 'png',
            'tamano_bytes' => 10, 'hash_sha256' => str_repeat('a', 64), 'ruta_privada' => 'prueba.png',
            'estado_procesamiento' => 'completado', 'fecha_carga' => now(), 'modo_ocr' => 'automatico',
        ]);
    }
}
