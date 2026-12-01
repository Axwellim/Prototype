<?php
namespace Tests\Feature;

use App\Models\DocumentoPrueba;
use App\Models\User;
use App\Jobs\ProcesarDocumento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class NuevaCapturaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();Storage::fake('documentos');Bus::fake();
        $this->actingAs(User::factory()->create(['rol'=>'administrador']));
    }

    private function documento(string $estado='ilegible'): DocumentoPrueba
    {
        $uuid=(string)Str::uuid();$file=UploadedFile::fake()->image('borrosa.jpg');
        $path=$file->storeAs('originales',$uuid.'.jpg','documentos');
        $doc=DocumentoPrueba::create(['uuid'=>$uuid,'nombre_original'=>'borrosa.jpg','tipo_archivo'=>'jpg','tamano_bytes'=>$file->getSize(),
            'ruta_privada'=>$path,'hash_sha256'=>hash_file('sha256',$file->getRealPath()),'estado_procesamiento'=>$estado,'fecha_carga'=>now(),'modo_ocr'=>'automatico']);
        app(\App\Services\MetadatosDocumentales::class)->inicializar($doc,null);
        return $doc;
    }

    public function test_nueva_captura_conserva_el_registro_y_el_original_y_encola_otra_lectura(): void
    {
        $doc=$this->documento();$ruta=$doc->ruta_privada;$uuid=$doc->uuid;
        $doc->extracciones()->create(['numero_pagina'=>1,'texto_extraido'=>'Lectura deteriorada','metodo_extraccion'=>'ocr','duracion_ms'=>1]);
        $this->get(route('documentos.index',['nueva_captura'=>$uuid]))->assertOk()->assertSee(route('documentos.recapturar',$doc),false);
        $this->postJson(route('documentos.recapturar',$doc),['archivo'=>UploadedFile::fake()->image('nitida.jpg',800,1200)])
            ->assertCreated()->assertJsonPath('uuid',$uuid);
        $this->assertDatabaseCount('documentos_prueba',1);
        $doc->refresh();$this->assertSame('pendiente',$doc->estado_procesamiento);
        $this->assertNotSame($ruta,$doc->ruta_privada);
        $this->assertNotNull($doc->fuente_uuid);
        Storage::disk('documentos')->assertExists($ruta);Storage::disk('documentos')->assertExists($doc->ruta_privada);
        $this->assertDatabaseHas('actividades_documentales',['documento_id'=>$doc->id,'accion'=>'captura_sustituida']);
        $this->assertDatabaseCount('extracciones_documento',0);
        Bus::assertDispatched(ProcesarDocumento::class,fn($job)=>$job->documentoId===$doc->id && $job->solicitudUuid===$doc->solicitud_uuid);
        $this->postJson(route('documentos.recapturar',$doc),['archivo'=>UploadedFile::fake()->image('otra.jpg')])->assertConflict();
        $this->assertDatabaseCount('documentos_prueba',1);
        $doc->update(['estado_procesamiento'=>'completado']);
        $this->get(route('documentos.original',$doc))->assertOk();
    }

    public function test_retirar_ilegible_lo_saca_de_pendientes_sin_borrar_archivos(): void
    {
        $doc=$this->documento();$otro=$this->documento('completado');
        $this->postJson(route('documentos.retirar-ilegible',$doc),[])->assertUnprocessable();
        $this->post(route('documentos.retirar-ilegible',$doc),['confirmacion'=>1])->assertRedirect(route('documentos.index'));
        $doc->refresh();$this->assertSame('cancelado',$doc->estado_procesamiento);
        $this->assertNotNull($doc->historial_oculto_at);$this->assertNull($doc->deleted_at);
        Storage::disk('documentos')->assertExists($doc->ruta_privada);
        $this->get(route('documentos.index'))->assertOk()->assertDontSee($doc->uuid);
        $this->get(route('gestion-documental',['ubicacion'=>'pendientes']))->assertOk()->assertDontSee($doc->uuid);
        $this->assertSame(1,app(\App\Services\EstadisticasDocumentales::class)->estadoGlobal()['pendientes']);
        $this->postJson(route('documentos.retirar-ilegible',$otro),['confirmacion'=>1])->assertConflict();
        Bus::assertNothingDispatched();
    }
}
