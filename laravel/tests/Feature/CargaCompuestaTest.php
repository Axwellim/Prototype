<?php

namespace Tests\Feature;

use App\Jobs\ProcesarDocumento;
use App\Models\DocumentoPrueba;
use App\Models\User;
use App\Services\ProcesadorDocumental;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class CargaCompuestaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('documentos');
        Queue::fake();
        $this->actingAs(User::factory()->create());
        config(['documentos.processor_token' => str_repeat('x', 40)]);
        Http::preventStrayRequests();
    }

    private function pdf(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\nDocumento sintetico\n%%EOF\n");
    }

    private function package(bool $invitationOnly, bool $requiereOcr=false): string
    {
        $text = $invitationOnly ? '' : 'Texto del documento';
        $data = ['estado' => 'completado', 'numero_paginas' => 1, 'duracion_total_ms' => 10,
            'texto_completo' => $text, 'invitacion_paginas' => $invitationOnly ? null : 1,
            'paginas' => [['numero' => 1, 'metodo' => $invitationOnly ? 'sin_transcripcion' : 'digital',
                'texto' => $text, 'duracion_ms' => 1, 'observaciones' => [], 'texto_digital' => null, 'variantes_ocr' => []]]];
        if($requiereOcr){$data['estado']='requiere_ocr';$data['paginas'][0]['metodo']='requiere_ocr';}
        $tmp = tempnam(sys_get_temp_dir(), 'imantag-test-');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::OVERWRITE);
        $zip->addFromString('resultado.json', json_encode($data));
        $zip->addFromString('documento.pdf', "%PDF-1.4\nDocumento\n%%EOF\n");
        if (! $invitationOnly) {
            $zip->addFromString('invitacion.pdf', "%PDF-1.4\nInvitacion\n%%EOF\n");
        }
        $zip->close();
        $bytes = file_get_contents($tmp);
        unlink($tmp);

        return $bytes;
    }

    public function test_documento_compuesto_conserva_orden_originales_e_invitacion(): void
    {
        $this->postJson('/documentos', ['archivos' => [UploadedFile::fake()->image('primera.png'), $this->pdf('segunda.pdf')],
            'invitacion' => $this->pdf('evento.pdf'), 'invitacion_movimiento' => 'Recibido', 'confirmacion_segundo' => 1])->assertCreated();
        $doc = DocumentoPrueba::firstOrFail();
        $this->assertSame('zip', $doc->tipo_archivo);
        $this->assertSame(['primera.png', 'segunda.pdf', 'evento.pdf'], array_column($doc->componentes, 'nombre'));
        $this->assertSame('evento.pdf', $doc->invitacion_nombre);
        $zip = new ZipArchive;
        $zip->open(Storage::disk('documentos')->path($doc->ruta_privada));
        $manifest = json_decode($zip->getFromName('manifest.json'), true);
        $this->assertCount(2, $manifest['documentos']);
        $this->assertSame('p002.pdf', $manifest['invitacion']['archivo']);
        $zip->close();
        Queue::assertPushed(ProcesarDocumento::class);
        Http::assertNothingSent();
    }

    public function test_sin_ocr_el_texto_digital_continua_hasta_metadatos_sin_lectura_visual(): void
    {
        \Illuminate\Support\Facades\DB::table('ajustes_procesamiento')->updateOrInsert(['clave'=>'ocr_habilitado'],['activo'=>false]);
        \Illuminate\Support\Facades\DB::table('ajustes_procesamiento')->updateOrInsert(['clave'=>'revision_automatica_transcripcion'],['activo'=>true]);
        $this->postJson('/documentos',['archivos'=>[$this->pdf('digital.pdf')],'invitacion'=>$this->pdf('evento.pdf'),'invitacion_movimiento'=>'Recibido','confirmacion_segundo'=>1])->assertCreated();
        $doc=DocumentoPrueba::firstOrFail();
        Http::fake(['*'=>Http::response($this->package(false),200)]);
        (new ProcesarDocumento($doc->id,$doc->solicitud_uuid))->handle(app(ProcesadorDocumental::class));
        $this->assertSame('completado',$doc->fresh()->estado_procesamiento);
        $this->assertSame('extraccion-digital-v1',$doc->fresh()->politica_digitalizacion);
        $this->assertSame('Texto del documento',$doc->extracciones()->value('texto_extraido'));
        Http::assertSent(fn($request)=>str_contains($request->url(),'ocr=false'));
        Queue::assertPushed(\App\Jobs\ClasificarDocumento::class);
        Queue::assertNotPushed(\App\Jobs\MejorarTranscripcion::class);
    }

    public function test_pdf_escaneado_sin_ocr_informa_que_hay_que_activarlo_y_no_inventa_datos(): void
    {
        \Illuminate\Support\Facades\DB::table('ajustes_procesamiento')->updateOrInsert(['clave'=>'ocr_habilitado'],['activo'=>false]);
        $this->postJson('/documentos',['archivos'=>[$this->pdf('escaneado.pdf')],'invitacion'=>$this->pdf('evento.pdf'),'invitacion_movimiento'=>'Recibido','confirmacion_segundo'=>1])->assertCreated();
        $doc=DocumentoPrueba::firstOrFail();
        Http::fake(['*'=>Http::response($this->package(false,true),200)]);
        try {
            (new ProcesarDocumento($doc->id,$doc->solicitud_uuid))->handle(app(ProcesadorDocumental::class));
            $this->fail('No debe dar por leído un PDF que necesita OCR.');
        } catch(\App\Exceptions\ProcesamientoFallido $error){$this->assertStringContainsString('Activa el OCR',$error->getMessage());}
        $this->assertSame('error',$doc->fresh()->estado_procesamiento);
        $this->assertDatabaseCount('extracciones_documento',0);
        Queue::assertNotPushed(\App\Jobs\ClasificarDocumento::class);
        Queue::assertNotPushed(\App\Jobs\MejorarTranscripcion::class);
    }

    public function test_admite_dos_pdf_y_rechaza_segundo_componente_sin_confirmacion(): void
    {
        $this->postJson('/documentos', ['archivos' => [$this->pdf('uno.pdf'), $this->pdf('dos.pdf')]])->assertCreated();
        $this->postJson('/documentos', ['archivos' => [$this->pdf('uno.pdf')], 'invitacion' => $this->pdf('evento.pdf'), 'invitacion_movimiento' => 'Recibido'])->assertUnprocessable()->assertJsonValidationErrors('confirmacion_segundo');
        $this->assertDatabaseCount('documentos_prueba', 1);
    }

    public function test_invitacion_independiente_no_crea_transcripcion_y_se_puede_consultar(): void
    {
        $this->postJson('/documentos', ['invitacion' => UploadedFile::fake()->image('invitacion.png'), 'invitacion_movimiento' => 'Enviado'])->assertCreated();
        $doc = DocumentoPrueba::firstOrFail();
        $this->assertSame('invitacion', $doc->tipo_registro);
        Http::fake(['*' => Http::response($this->package(true), 200)]);
        (new ProcesarDocumento($doc->id, $doc->solicitud_uuid))->handle(app(ProcesadorDocumental::class));
        $doc->refresh();
        $this->assertSame('completado', $doc->estado_procesamiento);
        $this->assertSame(0, $doc->extracciones()->count());
        Queue::assertNotPushed(\App\Jobs\ClasificarDocumento::class);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '&transcribir=false'));
        $this->get(route('documentos.revision', $doc))->assertOk()->assertSee('sin texto transcrito');
        $this->get(route('documentos.pdf', $doc))->assertOk();
        $this->get(route('documentos.texto', $doc))->assertStatus(409);
    }

    public function test_job_asocia_invitacion_sin_incluir_su_texto_en_el_documento(): void
    {
        $this->postJson('/documentos', ['archivos' => [$this->pdf('oficio.pdf')], 'invitacion' => $this->pdf('evento.pdf'), 'invitacion_movimiento' => 'Recibido', 'confirmacion_segundo' => 1])->assertCreated();
        $doc = DocumentoPrueba::firstOrFail();
        Http::fake(['*' => Http::response($this->package(false), 200)]);
        (new ProcesarDocumento($doc->id, $doc->solicitud_uuid))->handle(app(ProcesadorDocumental::class));
        $doc->refresh();
        $this->assertSame('completado', $doc->estado_procesamiento);
        $this->assertSame('Texto del documento', $doc->extracciones()->firstOrFail()->texto_extraido);
        Storage::disk('documentos')->assertExists($doc->ruta_invitacion);
        $this->get(route('documentos.invitacion', $doc))->assertOk();
        $this->get(route('documentos.revision', $doc))->assertOk()->assertDontSee('evento.pdf', false);
        $this->get(route('documentos.original', $doc))->assertOk();
        $this->post(route('logout'));
        $this->get(route('documentos.invitacion', $doc))->assertRedirect(route('login'));
    }

    public function test_invitacion_sola_en_varias_partes_se_compone_sin_transcripcion(): void
    {
        $this->postJson('/documentos', ['invitaciones' => [$this->pdf('invitacion.pdf'), UploadedFile::fake()->image('invitacion2.png')]])->assertCreated();
        $doc = DocumentoPrueba::firstOrFail();
        $this->assertSame('invitacion', $doc->tipo_registro);
        $this->assertSame('zip', $doc->tipo_archivo);
        $this->assertSame('invitacion.pdf', $doc->nombre_original);
        $this->assertSame(['invitacion', 'invitacion'], array_column($doc->componentes, 'tipo'));
        $zip = new ZipArchive;
        $zip->open(Storage::disk('documentos')->path($doc->ruta_privada));
        $manifest = json_decode($zip->getFromName('manifest.json'), true);
        $zip->close();
        $this->assertSame([], $manifest['documentos']);
        $this->assertNull($manifest['invitacion']);
        $this->assertSame(['p000.pdf', 'p001.png'], array_column($manifest['invitacion_partes'], 'archivo'));
        Http::fake(['*' => Http::response($this->package(true), 200)]);
        (new ProcesarDocumento($doc->id, $doc->solicitud_uuid))->handle(app(ProcesadorDocumental::class));
        $this->assertSame('completado', $doc->fresh()->estado_procesamiento);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '&transcribir=false') && $request->header('Content-Type')[0] === 'application/zip');
    }

    public function test_invitacion_en_partes_admite_varios_pdf_y_no_acompana_a_un_documento(): void
    {
        $this->postJson('/documentos', ['invitaciones' => [$this->pdf('uno.pdf'), $this->pdf('dos.pdf')]])->assertCreated();
        $this->postJson('/documentos', ['archivos' => [$this->pdf('oficio.pdf')], 'invitaciones' => [$this->pdf('uno.pdf'), UploadedFile::fake()->image('dos.png')], 'confirmacion_segundo' => 1])->assertUnprocessable();
        $this->postJson('/documentos', ['invitacion' => $this->pdf('uno.pdf'), 'invitaciones' => [$this->pdf('dos.pdf'), UploadedFile::fake()->image('tres.png')]])->assertUnprocessable();
        $this->assertDatabaseCount('documentos_prueba', 1);
    }

    public function test_acumula_varios_pdf_e_imagenes_en_una_carga_sin_reemplazar_partes(): void
    {
        $files=[$this->pdf('primero.pdf'),UploadedFile::fake()->image('foto.png'),$this->pdf('segundo.pdf'),$this->pdf('tercero.pdf')];
        $this->postJson('/documentos',['archivos'=>$files])->assertCreated();
        $doc=DocumentoPrueba::firstOrFail();
        $this->assertSame(['primero.pdf','foto.png','segundo.pdf','tercero.pdf'],array_column($doc->componentes,'nombre'));
        $zip=new ZipArchive;$zip->open(Storage::disk('documentos')->path($doc->ruta_privada));
        $manifest=json_decode($zip->getFromName('manifest.json'),true);
        $this->assertSame(['p000.pdf','p001.png','p002.pdf','p003.pdf'],array_column($manifest['documentos'],'archivo'));
        foreach($files as $i=>$file)$this->assertSame(file_get_contents($file->getRealPath()),$zip->getFromName($manifest['documentos'][$i]['archivo']));
        $zip->close();Queue::assertPushed(ProcesarDocumento::class,1);
    }

    public function test_rechaza_multiples_invitaciones_y_zip_enviado_por_navegador(): void
    {
        $this->postJson('/documentos', ['invitacion' => [$this->pdf('uno.pdf'), $this->pdf('dos.pdf')]])->assertUnprocessable();
        $this->postJson('/documentos', ['archivos' => [UploadedFile::fake()->createWithContent('archivo.zip', 'PK0000')]])->assertUnprocessable();
    }

    public function test_revision_respeta_el_orden_y_permite_consultar_todas_las_paginas(): void
    {
        $this->postJson('/documentos', ['archivos' => [UploadedFile::fake()->image('imagen.png'), $this->pdf('principal.pdf')]])->assertCreated();
        $doc = DocumentoPrueba::firstOrFail();
        $components = $doc->componentes;
        $components[0]['paginas'] = 1;
        $components[1]['paginas'] = 2;
        $doc->update(['componentes' => $components, 'estado_procesamiento' => 'completado', 'numero_paginas' => 3]);
        foreach ([1 => 'Texto de la imagen', 2 => 'Texto del PDF primera', 3 => 'Texto del PDF segunda'] as $number => $text) {
            $doc->extracciones()->create(['numero_pagina' => $number, 'metodo_extraccion' => 'digital', 'texto_extraido' => $text, 'duracion_ms' => 1]);
        }
        $this->get(route('documentos.revision', $doc))->assertOk()->assertSee('Texto de la imagen')->assertSee('Texto completo del documento');
        $this->get(route('documentos.revision', ['documento' => $doc, 'pagina' => 2]))->assertOk()->assertSee('Texto del PDF primera')->assertDontSee('principal.pdf');
        $this->get(route('documentos.revision', ['documento' => $doc, 'pagina' => 1]))->assertOk()->assertSee('Texto de la imagen')->assertDontSee('imagen.png');
        $this->get(route('documentos.revision', ['documento' => $doc, 'pagina' => 3]))->assertOk()->assertSee('Texto del PDF segunda')->assertViewHas('origen', fn ($item) => $item['inicio'] === 2 && $item['fin'] === 3);
    }

    public function test_cargas_previas_tambien_abren_la_primera_pagina_del_conjunto(): void
    {
        $this->postJson('/documentos', ['archivos' => [UploadedFile::fake()->image('primera.png'), $this->pdf('principal.pdf')]])->assertCreated();
        $doc = DocumentoPrueba::firstOrFail();
        $doc->update(['estado_procesamiento' => 'completado', 'numero_paginas' => 2]);
        foreach ([1 => 'Texto de la imagen', 2 => 'Texto del PDF'] as $number => $text) {
            $doc->extracciones()->create(['numero_pagina' => $number, 'metodo_extraccion' => 'digital', 'texto_extraido' => $text, 'duracion_ms' => 1]);
        }
        $this->get(route('documentos.revision', $doc))->assertOk()->assertSee('Texto de la imagen')->assertDontSee('primera.png');
    }
}
