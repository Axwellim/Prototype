<?php
namespace Tests\Feature;

use App\Models\DocumentoPrueba;
use App\Models\User;
use App\Services\AjustesProcesamiento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OcrDesactivadoTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void
    {
        parent::setUp();Storage::fake('documentos');Bus::fake();Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['rol'=>'administrador']));
    }
    public function test_interruptor_solo_admin_guarda_sin_cambiar_los_limites_ni_la_ia(): void
    {
        $this->get(route('configuracion.ocr'))->assertOk()->assertSee('id="ocr-activo"',false);
        $this->put(route('configuracion.ocr.estado'),['activo'=>0])->assertRedirect();
        $this->assertFalse(app(AjustesProcesamiento::class)->ocrActivo());
        $this->assertTrue(app(AjustesProcesamiento::class)->iaActiva());
        $this->assertDatabaseMissing('ajustes_procesamiento',['clave'=>'limites_ocr']);
        $this->actingAs(User::factory()->create(['rol'=>'consulta']))->put(route('configuracion.ocr.estado'),['activo'=>1])->assertForbidden();
        $this->assertFalse(app(AjustesProcesamiento::class)->ocrActivo());
    }
    public function test_sin_ocr_no_hay_camara_se_rechazan_imagenes_y_se_encola_pdf(): void
    {
        $this->put(route('configuracion.ocr.estado'),['activo'=>0]);
        $this->get(route('documentos.index'))->assertOk()->assertSee('data-ocr-enabled="0"',false)->assertDontSee('id="mobile-file-picker"',false)->assertSee('accept=".pdf,application/pdf"',false);
        $this->postJson(route('documentos.store'),['archivo'=>UploadedFile::fake()->image('foto.jpg')])->assertUnprocessable();
        $this->postJson(route('documentos.store'),['archivos'=>[UploadedFile::fake()->image('foto.png')]])->assertUnprocessable();
        $this->assertDatabaseCount('documentos_prueba',0);
        $pdf=UploadedFile::fake()->createWithContent('digital.pdf',"%PDF-1.4\narchivo de prueba\n%%EOF");
        $this->postJson(route('documentos.store'),['archivo'=>$pdf])->assertCreated();
        $doc=DocumentoPrueba::firstOrFail();$this->assertFalse((bool)$doc->ocr_habilitado);
        $this->put(route('configuracion.ocr.estado'),['activo'=>1])->assertRedirect();
        $this->assertFalse((bool)$doc->fresh()->ocr_habilitado);
        $this->get(route('documentos.index'))->assertSee('id="mobile-file-picker"',false);
        Http::assertNothingSent();
    }
}
