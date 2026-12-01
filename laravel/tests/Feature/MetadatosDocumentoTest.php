<?php

namespace Tests\Feature;

use App\Models\DocumentoPrueba;
use App\Models\User;
use App\Services\MetadatosDocumentales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MetadatosDocumentoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('documentos');
        Queue::fake();
        $this->actingAs(User::factory()->create());
        $this->travelTo(now()->setDate(2026, 10, 15)->setTime(14, 30));
    }

    public function test_invitacion_no_exige_movimiento_y_rechaza_valores_no_validos(): void
    {
        // El movimiento lo detecta Gemini (invitación sola) o se hereda del documento (adjunta).
        foreach ([[], ['archivos' => [UploadedFile::fake()->image('oficio.png')], 'confirmacion_segundo' => 1]] as $extra) {
            $this->postJson('/documentos', array_merge($extra, ['invitacion' => UploadedFile::fake()->image('evento.png'), 'invitacion_movimiento' => 'Otro']))
                ->assertUnprocessable()->assertJsonValidationErrors('invitacion_movimiento');
            $this->postJson('/documentos', array_merge($extra, ['invitacion' => UploadedFile::fake()->image('evento.png')]))
                ->assertJsonMissingValidationErrors('invitacion_movimiento');
        }
    }

    public function test_codigo_incluye_numero_original_y_conserva_secuencia_anual(): void
    {
        $servicio = app(MetadatosDocumentales::class);
        $codigos = DB::transaction(fn () => [
            $servicio->codigo('2026-05-05', 'SCO', 'AMB', 'N° 001'),
            $servicio->codigo('2026-05-05', 'SCO', 'AMB', 'GADPRI-319-2026'),
            $servicio->codigo('2026-05-05', 'SCO', 'AMB', null),
            $servicio->codigo('2027-01-01', 'SCO', 'AMB', 'No. 007'),
        ]);
        $this->assertSame([
            'GADIM-2026-0505-SCO-AMB-001-0001',
            'GADIM-2026-0505-SCO-AMB-GADPRI-319-2026-0002',
            'GADIM-2026-0505-SCO-AMB-0003',
            'GADIM-2027-0101-SCO-AMB-007-0001',
        ], $codigos);
        $this->assertSame('GADIM-2026-0505-SCO-AMB-001-0009', $servicio->actualizarCodigo('GADIM-2026-0505-SCO-AMB-0009', '2026-05-05', 'SCO', 'AMB', 'N° 001'));
        $this->assertSame(3, DB::table('secuencias_documentales')->where('anio', 2026)->value('ultimo'));
    }

    public function test_listado_espera_la_clasificacion_para_habilitar_revision(): void
    {
        $this->postJson('/documentos', ['archivo' => UploadedFile::fake()->image('oficio.png')])
            ->assertCreated()->assertJsonPath('seguimiento_url', route('documentos.index'));
        $doc = DocumentoPrueba::firstOrFail();
        $doc->update(['estado_procesamiento' => 'completado']);
        $url = route('documentos.estados', ['uuids' => [$doc->uuid]]);

        foreach (['pendiente_modelo', 'en_cola', 'procesando', 'error', 'requiere_revision', 'completado', 'revisado'] as $estado) {
            DB::table('metadatos_documentales')->where('documento_id', $doc->id)->update(['estado' => $estado]);
            $listo = in_array($estado, ['requiere_revision', 'completado', 'revisado'], true);
            $this->getJson($url)->assertOk()
                ->assertJsonPath('documentos.0.listo_revision', $listo)
                ->assertJsonPath('documentos.0.estado_general', $listo ? 'completado' : ($estado === 'error' ? 'error' : 'procesando'));
            $this->get(route('documentos.index'))->assertOk();
        }

        $doc->update(['estado_procesamiento' => 'procesando']);
        $this->getJson($url)->assertJsonPath('documentos.0.listo_revision', false);
    }

    public function test_invitaciones_comparten_secuencia_anual_y_tienen_movimiento_independiente(): void
    {
        $this->postJson('/documentos', ['invitacion' => UploadedFile::fake()->image('evento.png'), 'invitacion_movimiento' => 'Enviado'])->assertCreated();
        $this->postJson('/documentos', ['archivos' => [UploadedFile::fake()->image('oficio.png')], 'invitacion' => UploadedFile::fake()->image('adjunto.png'), 'invitacion_movimiento' => 'Recibido', 'confirmacion_segundo' => 1])->assertCreated();
        $docs = DocumentoPrueba::orderBy('id')->get();
        $servicio = app(MetadatosDocumentales::class);
        $uno = $servicio->exportar($docs[0], 'invitacion');
        $dos = $servicio->exportar($docs[1], 'invitacion');
        $this->assertSame('GADIM-2026-1015-INV-PIN-0001', $uno['codigo_sistema']);
        $this->assertSame('GADIM-2026-1015-INV-PIN-0002', $dos['codigo_sistema']);
        $this->assertSame('Enviado', $uno['tipo_movimiento']);
        $this->assertSame('Invitación', $uno['tipo_documental']);
        $this->assertSame('Invitación', $uno['evaluacion']['automaticos']['tipo_documental']);
        $this->assertSame('Oficio', $dos['tipo_documental']);
        $this->assertSame('Recibido', $dos['tipo_movimiento']);
        $this->assertSame('pendiente_modelo', $servicio->exportar($docs[1])['evaluacion']['estado_clasificacion']);
        $this->travelTo(now()->setDate(2027, 1, 2));
        $this->postJson('/documentos', ['invitacion' => UploadedFile::fake()->image('nuevo.png'), 'invitacion_movimiento' => 'Recibido'])->assertCreated();
        $this->assertSame('GADIM-2027-0102-INV-PIN-0001', $servicio->exportar(DocumentoPrueba::latest('id')->first(), 'invitacion')['codigo_sistema']);
    }

    public function test_revision_preserva_prediccion_aplica_reemplazos_y_detecta_edicion_obsoleta(): void
    {
        $response = $this->postJson('/documentos', ['archivo' => UploadedFile::fake()->image('oficio.png')])->assertCreated();
        $doc = DocumentoPrueba::firstOrFail();
        $response->assertJsonPath('seguimiento_url', route('documentos.index'));
        $this->get(route('documentos.revision', $doc))->assertSee('processing-followup');
        $doc->update(['estado_procesamiento' => 'completado']);
        $doc->extracciones()->create(['numero_pagina' => 1, 'texto_extraido' => 'Texto original', 'metodo_extraccion' => 'ocr', 'duracion_ms' => 1]);
        $automaticos = ['comision' => 'Vialidad'];
        DB::table('metadatos_documentales')->where('documento_id', $doc->id)->update(['automaticos' => json_encode($automaticos)]);
        $datos = ['revision_id' => null, 'comision' => 'Ambiente', 'tipo_movimiento' => 'Recibido'];
        app(\App\Services\TranscripcionDocumento::class)->confirmar($doc,auth()->id());
        $this->post(route('documentos.metadatos.guardar', $doc), $datos)->assertRedirect();
        $json = $this->getJson(route('documentos.metadatos', $doc))->assertOk();
        $json->assertJsonPath('codigo_sistema', 'GADIM-2026-1015-SCO-AMB-0001')
            ->assertJsonPath('evaluacion.automaticos', $automaticos)
            ->assertJsonPath('evaluacion.fecha_utilizada_origen', 'fecha_carga')
            ->assertJsonPath('evaluacion.correccion_humana.comision', 'Ambiente');
        $this->post(route('documentos.metadatos.guardar', $doc), $datos)->assertStatus(409);
        $datos['revision_id'] = $json->json('evaluacion.revision_id');
        $datos['comunidad'] = 'Imantag';
        $datos['fecha_documento'] = '2025-05-14';
        $this->post(route('documentos.metadatos.guardar', $doc), $datos)->assertRedirect();
        $this->getJson(route('documentos.metadatos', $doc))->assertJsonPath('codigo_sistema', 'GADIM-2026-1015-SCO-AMB-0001')->assertJsonPath('comunidad', 'Casco Parroquial');
        $this->assertDatabaseCount('revisiones_metadatos', 2);
        $this->get(route('documentos.revision', $doc))->assertOk()->assertSeeInOrder(['Datos del documento', 'Vista previa']);
        $this->post(route('documentos.metadatos.guardar', $doc), array_merge($datos, ['comision' => 'Otra']))->assertSessionHasErrors('comision');
        $this->post(route('logout'));
        $this->get(route('documentos.metadatos', $doc))->assertRedirect(route('login'));
    }
}
