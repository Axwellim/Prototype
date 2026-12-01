<?php
namespace Tests\Feature;

use App\Jobs\AnalizarInvitacion;
use App\Models\DocumentoPrueba;
use App\Models\User;
use App\Services\AjustesProcesamiento;
use App\Services\AnalisisInvitacionGemini;
use App\Services\MetadatosDocumentales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AnalisisInvitacionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('documentos');Bus::fake();Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['rol' => 'administrador']));
        app(AjustesProcesamiento::class)->guardarProveedor('local', 'gemini-3.5-flash-lite', 'clave-ficticia-de-pruebas');
    }

    private function invitacion(string $movimiento = 'Enviado'): DocumentoPrueba
    {
        $uuid = (string) Str::uuid();$imagen = UploadedFile::fake()->image('invitacion.png');$bytes = file_get_contents($imagen->getRealPath());
        $ruta = 'originales/'.$uuid.'.png';Storage::disk('documentos')->put($ruta, $bytes);
        $doc = DocumentoPrueba::create(['uuid' => $uuid, 'nombre_original' => 'invitacion.png', 'tipo_archivo' => 'png', 'ruta_privada' => $ruta,
            'hash_sha256' => hash('sha256', $bytes), 'tamano_bytes' => strlen($bytes), 'estado_procesamiento' => 'completado',
            'numero_paginas' => 1, 'fecha_carga' => now(), 'tipo_registro' => 'invitacion']);
        app(MetadatosDocumentales::class)->inicializar($doc, $movimiento);
        return $doc;
    }

    private function gemini(int $estadoMetadatos = 200, ?string $texto = null, array $cambios = []): void
    {
        $texto ??= 'Perafán solicita maquinaria para rehabilitar la vía.';
        $valores = ['comision' => 'Vialidad', 'tipo_movimiento' => 'Recibido', 'fecha_documento' => '2026-05-14',
            'comunidad' => 'Perafán', 'tipo_documental' => 'Oficio', 'numero_documento' => null,
            'asunto' => 'Rehabilitación vial', 'resumen' => 'La comunidad solicita maquinaria para rehabilitar la vía.',
            'remitente' => 'Comunidad de Perafán', 'destinatario' => 'GAD Imantag'];
        $valores = array_replace($valores, $cambios);
        Http::fake(['generativelanguage.googleapis.com/*' => function (Request $request) use ($texto, $valores, $estadoMetadatos) {
            $lectura = str_contains($request->body(), 'inlineData');
            if (! $lectura && $estadoMetadatos !== 200) return Http::response(['error' => ['message' => 'cuota']], $estadoMetadatos);
            $contenido = $lectura ? ['paginas' => [['numero' => 1, 'texto' => $texto, 'ilegible' => false]]] : $valores;
            return Http::response(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => json_encode($contenido)]]]]],
                'usageMetadata' => ['totalTokenCount' => 100]]);
        }]);
    }

    private function encolarYEjecutar(DocumentoPrueba $doc): void
    {
        DB::transaction(fn () => $this->assertTrue(app(AnalisisInvitacionGemini::class)->encolar($doc)));
        Bus::assertDispatched(AnalizarInvitacion::class);
        (new AnalizarInvitacion($doc->id))->handle(app(AnalisisInvitacionGemini::class));
    }

    public function test_gemini_transcribe_y_propone_metadatos_conservando_la_regla_de_invitaciones(): void
    {
        $doc = $this->invitacion();$this->gemini();
        $this->encolarYEjecutar($doc);

        $this->assertDatabaseHas('extracciones_documento', ['documento_id' => $doc->id, 'numero_pagina' => 1, 'metodo_extraccion' => 'nube',
            'texto_extraido' => 'Perafán solicita maquinaria para rehabilitar la vía.']);
        $datos = app(MetadatosDocumentales::class)->exportar($doc, 'invitacion');
        $this->assertSame('Político Institucional', $datos['comision']);
        $this->assertSame('Invitación', $datos['tipo_documental']);
        $this->assertSame('Enviado', $datos['tipo_movimiento']);
        $this->assertSame('2026-05-14', $datos['fecha_documento']);
        $this->assertSame('Rehabilitación vial', $datos['asunto']);
        $this->assertSame('Comunidad de Perafán', $datos['remitente']);
        $this->assertStringStartsWith('GADIM-2026-0514-INV-PIN-', $datos['codigo_sistema']);
        $this->assertSame(AnalisisInvitacionGemini::METODO, $datos['evaluacion']['diagnostico']['metodo']);
        $this->assertSame('nube',$doc->fresh()->metodos_extraccion);
        $this->assertSame($datos['evaluacion']['diagnostico']['duracion_ms'],$doc->fresh()->duracion_total_ms);
        $this->getJson(route('documentos.estados',['uuids'=>[$doc->uuid]]))->assertOk()
            ->assertJsonPath('documentos.0.sin_transcripcion',false)
            ->assertJsonPath('documentos.0.metodo_etiqueta','Lectura de Gemini')
            ->assertJsonPath('documentos.0.duracion_ms',$doc->fresh()->duracion_total_ms);
        Http::assertSentCount(2);

        $this->get(route('documentos.revision', $doc))->assertOk()
            ->assertSee('Gemini transcribió la invitación')->assertSee('id="metadata-form"', false)
            ->assertDontSee('id="meta-asunto"', false)->assertDontSee('id="meta-remitente"', false)->assertDontSee('id="meta-destinatario"', false)->assertDontSee('id="meta-numero_documento"', false)
            ->assertSee('Perafán solicita maquinaria para rehabilitar la vía.');

        $this->post(route('documentos.metadatos.guardar', $doc), ['revision_id' => null, 'comision' => 'Político Institucional',
            'tipo_movimiento' => 'Enviado', 'fecha_documento' => '2026-05-14', 'asunto' => 'Rehabilitación vial corregida'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('archivos_documentales', ['documento_id' => $doc->id, 'asunto' => 'Rehabilitación vial corregida']);
    }

    public function test_mientras_gemini_lee_el_documento_no_esta_listo(): void
    {
        $doc = $this->invitacion();
        DB::transaction(fn () => app(AnalisisInvitacionGemini::class)->encolar($doc));
        $estado = $this->getJson(route('documentos.estados', ['uuids' => [$doc->uuid]]))->assertOk()->json('documentos.0');
        $this->assertFalse($estado['listo_revision']);
        $this->assertSame('Preparando datos', $estado['estado_etiqueta']);
        $this->get(route('documentos.revision', $doc))->assertOk()->assertSee('Gemini está leyendo la invitación')->assertDontSee('id="metadata-form"', false);
    }

    public function test_historial_recupera_tiempo_registrado_de_invitaciones_anteriores_y_distingue_ausencia_real_de_texto(): void
    {
        $doc=$this->invitacion();
        $doc->forceFill(['metodos_extraccion'=>'sin_transcripcion','duracion_total_ms'=>0])->save();
        $doc->extracciones()->create(['numero_pagina'=>1,'texto_extraido'=>'Invitación transcrita por Gemini.','metodo_extraccion'=>'nube','duracion_ms'=>0]);
        DB::table('metadatos_documentales')->where('documento_id',$doc->id)->update(['diagnostico'=>json_encode(['metodo'=>AnalisisInvitacionGemini::METODO,'duracion_ms'=>12345])]);
        $this->getJson(route('documentos.estados',['uuids'=>[$doc->uuid]]))->assertOk()
            ->assertJsonPath('documentos.0.sin_transcripcion',false)
            ->assertJsonPath('documentos.0.metodo_etiqueta','Lectura de Gemini')
            ->assertJsonPath('documentos.0.duracion_ms',12345);
        $this->get(route('documentos.index'))->assertOk()->assertSee('Lectura de Gemini')->assertSee('12.35 s')->assertDontSee('Sin transcripción');
        $sinTexto=$this->invitacion();
        $this->getJson(route('documentos.estados',['uuids'=>[$sinTexto->uuid]]))->assertOk()->assertJsonPath('documentos.0.sin_transcripcion',true);
    }

    public function test_error_de_gemini_permite_completar_a_mano_y_reintentar(): void
    {
        $doc = $this->invitacion();$this->gemini(429);
        $this->encolarYEjecutar($doc);
        $registro = DB::table('metadatos_documentales')->where('documento_id', $doc->id)->where('componente', 'invitacion')->first();
        $this->assertSame('error', $registro->estado);
        $this->assertDatabaseMissing('extracciones_documento', ['documento_id' => $doc->id]);
        $this->assertSame('Político Institucional', json_decode($registro->automaticos, true)['comision']);
        $this->get(route('documentos.revision', $doc))->assertOk()->assertSee('No se pudo leer la invitación con Gemini')
            ->assertSee('cuota')->assertSee('Volver a leer con Gemini')->assertSee('id="metadata-form"', false)
            ->assertDontSee('clave-ficticia-de-pruebas');
        $this->post(route('documentos.invitacion.analizar', $doc))->assertRedirect(route('documentos.revision', $doc));
        Bus::assertDispatchedTimes(AnalizarInvitacion::class, 2);
    }

    public function test_sin_clave_de_gemini_se_conserva_la_carga_sin_transcripcion(): void
    {
        DB::table('ajustes_procesamiento')->where('clave', 'clave_gemini')->delete();
        $doc = $this->invitacion();
        DB::transaction(fn () => $this->assertFalse(app(AnalisisInvitacionGemini::class)->encolar($doc)));
        Bus::assertNotDispatched(AnalizarInvitacion::class);
        $this->get(route('documentos.revision', $doc))->assertOk()->assertSee('Configura la clave de Gemini')->assertSee('sin texto transcrito');
        $this->post(route('documentos.invitacion.analizar', $doc))->assertStatus(409);
    }

    public function test_una_invitacion_ya_revisada_no_se_vuelve_a_leer(): void
    {
        $doc = $this->invitacion();
        $this->post(route('documentos.metadatos.guardar', $doc), ['revision_id' => null, 'comision' => 'Político Institucional', 'tipo_movimiento' => 'Enviado'])->assertSessionHasNoErrors();
        DB::transaction(fn () => $this->assertFalse(app(AnalisisInvitacionGemini::class)->encolar($doc)));
        $this->actingAs(User::factory()->create(['rol' => 'consulta']))->post(route('documentos.invitacion.analizar', $doc))->assertForbidden();
    }

    public function test_decodifica_entidades_html_y_usa_la_fecha_del_evento_si_no_hay_fecha_de_emision(): void
    {
        $doc = $this->invitacion('Recibido');
        $this->gemini(200, "Invitaci&oacute;n\nTaller del proyecto BIAN\nFecha: Jueves 04 de abril de 2024\nEco. Richard Calder&oacute;n Saltos",
            ['fecha_documento' => null, 'comunidad' => null, 'resumen' => 'Invitaci&oacute;n al taller.']);
        $this->encolarYEjecutar($doc);
        $texto = $doc->extracciones()->value('texto_extraido');
        $this->assertStringContainsString('Invitación', $texto);
        $this->assertStringContainsString('Calderón', $texto);
        $this->assertStringNotContainsString('&oacute;', $texto);
        $datos = app(MetadatosDocumentales::class)->exportar($doc, 'invitacion');
        $this->assertSame('2024-04-04', $datos['fecha_documento']);
        $this->assertSame('Invitación al taller.', $datos['resumen']);
        $this->assertSame('primera_fecha_del_texto', $datos['evaluacion']['diagnostico']['fecha_origen']);
        $this->assertStringStartsWith('GADIM-2024-0404-INV-PIN-', $datos['codigo_sistema']);
    }

    public function test_fecha_en_texto_reconoce_fechas_en_espanol(): void
    {
        $s = app(AnalisisInvitacionGemini::class);
        $this->assertSame('2024-04-04', $s->fechaEnTexto('Fecha: Jueves 04 de abril de 2024'));
        $this->assertSame('2026-10-08', $s->fechaEnTexto('Imantag, 8 de Octubre del 2026'));
        $this->assertNull($s->fechaEnTexto('Lugar: Edificio Warmi Imbabura'));
        $this->assertNull($s->fechaEnTexto('31 de febrero de 2024'));
    }

    public function test_sin_movimiento_elegido_se_usa_el_que_detecta_gemini(): void
    {
        $doc = $this->invitacion('');$this->gemini();
        $this->assertNull(app(MetadatosDocumentales::class)->exportar($doc, 'invitacion')['tipo_movimiento']);
        $this->encolarYEjecutar($doc);
        $datos = app(MetadatosDocumentales::class)->exportar($doc, 'invitacion');
        $this->assertSame('Recibido', $datos['tipo_movimiento']);
        $this->assertSame('gemini', $datos['evaluacion']['diagnostico']['movimiento_origen']);
        $this->get(route('documentos.revision', $doc))->assertOk()->assertSee('Gemini también detectó si es recibida o enviada');
    }

    public function test_fecha_de_evento_sin_anio_se_fija_con_el_dia_de_la_semana(): void
    {
        $servicio = app(\App\Services\AnalisisInvitacionGemini::class);
        $carga = new \DateTimeImmutable('2026-11-22');
        // Caso real: invitación cargada en noviembre de 2026 para el «Jueves 15 de octubre».
        $this->assertSame('2026-10-15', $servicio->fechaSinAnio("Los invitamos ¡Tu presencia nos honra! Jueves 15 de octubre Hora: 9:00 a.m.", $carga));
        $this->assertSame('2026-10-15', $servicio->fechaSinAnio('el día jueves, 15 de octubre', $carga));
        // Sin día de la semana, o si ningún año cercano coincide, no se supone el año.
        $this->assertNull($servicio->fechaSinAnio('Fecha: 15 de octubre', $carga));
        $this->assertNull($servicio->fechaSinAnio('Lunes 15 de octubre', $carga));
        // Una fecha con año la resuelve la regla de fecha completa, no esta.
        $this->assertNull($servicio->fechaSinAnio('Jueves 15 de octubre de 2026', $carga));
    }

    public function test_la_carga_no_pide_el_movimiento_de_la_invitacion(): void
    {
        $this->get(route('documentos.index'))->assertOk()->assertDontSee('id="invitacion-movimiento"', false)
            ->assertSee('El sistema identificará y separará los documentos independientes.')
            ->assertDontSee('id="tipo-invitacion"', false)->assertDontSee('id="tipo-documento"', false);
        $invitacion = UploadedFile::fake()->createWithContent('invitacion.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $this->post(route('documentos.store'), ['invitacion' => $invitacion])->assertSessionDoesntHaveErrors('invitacion_movimiento');
    }

    public function test_invitacion_adjunta_toma_el_movimiento_del_documento(): void
    {
        $doc = $this->invitacion('');
        $doc->update(['tipo_registro' => 'documento', 'invitacion_nombre' => 'invitacion.pdf']);
        DB::table('metadatos_documentales')->insert(['documento_id' => $doc->id, 'componente' => 'documento', 'estado' => 'completado', 'created_at' => now(), 'updated_at' => now()]);
        $this->post(route('documentos.metadatos.guardar', $doc), ['revision_id' => null, 'comision' => 'Vialidad', 'tipo_movimiento' => 'Enviado'])->assertSessionHasNoErrors();
        $invitacion = app(MetadatosDocumentales::class)->exportar($doc->fresh(), 'invitacion');
        $this->assertSame('Enviado', $invitacion['tipo_movimiento']);
        $this->assertSame('documento', $invitacion['evaluacion']['diagnostico']['movimiento_origen']);
    }
}
