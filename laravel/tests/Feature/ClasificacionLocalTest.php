<?php

namespace Tests\Feature;

use App\Jobs\ClasificarDocumento;
use App\Models\DocumentoPrueba;
use App\Models\User;
use App\Services\ClasificadorLocal;
use App\Services\MetadatosDocumentales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ClasificacionLocalTest extends TestCase
{
    use RefreshDatabase;

    public function test_simulacro_climatico_se_clasifica_por_finalidad_y_no_por_el_coe(): void
    {
        $service=app(ClasificadorLocal::class);
        $clima='El COE invita a participar en la simulación de Preparación ante el Fenómeno de El Niño para responder a inundaciones.';
        $this->assertSame(['Ambiente'],$service->esquema($clima)['properties']['comision']['enum']);
        foreach(['El COE convoca a elegir su directiva y aprobar su reglamento.',
            $clima.' Se solicita prestar equipos y sillas para la actividad.',
            'El municipio invita a un simulacro de seguridad informática.'] as $other){
            $this->assertContains('Político Institucional',$service->esquema($other)['properties']['comision']['enum']);
            $this->assertContains('Bienes',$service->esquema($other)['properties']['comision']['enum']);
        }
    }

    public function test_logotipo_municipal_se_excluye_sin_borrar_fecha_ni_cuerpo(): void
    {
        $cleaner=app(\App\Services\LimpiezaLogotipo::class);
        $body="OFICIO No ABC-2029-001\nCiudad Nueva, 4 de mayo de 2029\nEl MUNICIPIO participa en la actividad.";
        $this->assertSame($body,$cleaner->limpiar("Ciudad Nueva\nMUNICIPIO\n".$body));
        $this->assertSame($body,$cleaner->limpiar($body));
        $legit="MUNICIPIO DE CIUDAD NUEVA\n".$body;
        $this->assertSame($legit,$cleaner->limpiar($legit));
    }

    public function test_logotipo_parroquial_y_banda_de_pie_no_borran_contactos_del_firmante(): void
    {
        $cleaner=app(\App\Services\LimpiezaLogotipo::class);
        $body="OFICIO No ABC-2029-001\nVilla Nueva, 4 de mayo de 2029\nGAD Parroquial participa en el proyecto.\nAtentamente,\nNombre Apellido\nCorreo: persona@ejemplo.org\nTeléfono: 0991234567\n";
        $foot="Administración 2024 - 2028\ncontacto@ejemplo.org Gobierno local 2345 123 - 2345 456 www.ejemplo.org/";
        $this->assertSame($body,$cleaner->limpiar("GAD Parroquial\nVilla Nueva\n- Trabajamos unidos -\n".$body."\n".$foot));
        $this->assertSame($body,$cleaner->limpiar($body));
        $legit=$body."\nAdministración 2024 - 2028\nTexto relevante sobre obligaciones de la entidad.";
        $this->assertSame($legit,$cleaner->limpiar($legit));
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('documentos');
        Queue::fake();
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());
    }

    private function documento(): DocumentoPrueba
    {
        $this->postJson('/documentos', ['archivo' => UploadedFile::fake()->image('oficio.png')])->assertCreated();
        $doc = DocumentoPrueba::latest('id')->first();
        $doc->update(['estado_procesamiento' => 'completado']);
        $doc->extracciones()->create(['numero_pagina' => 1, 'metodo_extraccion' => 'ocr', 'duracion_ms' => 1, 'texto_extraido' => 'Perafán solicita maquinaria para rehabilitar la vía.']);

        app(\App\Services\TranscripcionDocumento::class)->confirmar($doc,auth()->id());
        return $doc;
    }

    private function valores(): array
    {
        return ['comision' => 'Vialidad', 'tipo_movimiento' => 'Recibido', 'fecha_documento' => '2026-05-14', 'comunidad' => 'Perafán', 'tipo_documental' => 'Oficio', 'numero_documento' => '045-2026', 'asunto' => 'Rehabilitación vial', 'resumen' => 'Perafán solicita maquinaria.', 'remitente' => 'Comunidad de Perafán', 'destinatario' => 'GAD Imantag'];
    }

    public function test_resumen_de_prestamo_conserva_listas_horarios_y_compromisos_de_otras_paginas(): void
    {
        $texto = "Comité de padres\n\nOficio Nro. CCPFI-2026\n\nSolicitamos autorizar el uso del Centro Cívico para una reunión escolar.\n\nIngreso a las 15h00; reunión a las 16h00 del 2 de octubre.\n\n- Parlante\n- Micrófono\n- Proyector\n- Sillas\n\nNos comprometemos a cuidar los equipos y dejar el espacio limpio.";
        $motor = app(ClasificadorLocal::class);
        $solicitud = $motor->solicitud($texto, config('clasificacion.modelo'));
        $this->assertStringContainsString('PETICIONES DE APOYO COPIADAS DEL TEXTO', $solicitud['messages'][1]['content']);
        $resumen = $motor->solicitudResumen($solicitud, $this->valores());
        foreach (['15h00', '16h00', '- Parlante', '- Micrófono', '- Proyector', '- Sillas', 'Nos comprometemos'] as $detalle) {
            $this->assertStringContainsString($detalle, $resumen['messages'][1]['content']);
        }
    }

    public function test_emisor_declarado_en_cuerpo_no_se_confunde_con_destinataria(): void
    {
        $texto = "Ingeniera\nErika Bolaños\nPRESIDENTA DEL GAD PARROQUIAL DE IMANTAG\n\nPresente.-\n\nReciba un saludo de quienes conformamos el Comité Central de Padres de Familia saliente de la Unidad Educativa Imantag, período 2025-2026. Solicitamos el préstamo del local.";
        $esquema = app(ClasificadorLocal::class)->esquema($texto);
        $this->assertSame(['Comité Central de Padres de Familia saliente de la Unidad Educativa Imantag'], $esquema['properties']['remitente']['enum']);
    }

    public function test_peticion_conjunta_a_prefecto_separa_roles_y_conserva_compromisos_en_contexto(): void
    {
        $motor = app(ClasificadorLocal::class);
        $texto = file_get_contents(base_path('tests/Fixtures/vialidad-autorizacion-pinan.txt'));
        $solicitud = $motor->solicitud($texto, config('clasificacion.modelo'));
        $this->assertSame(['Gobierno Autónomo Descentralizado Parroquial Rural de Imantag y de la comunidad de Piñán'], $solicitud['format']['properties']['remitente']['enum']);
        $this->assertSame(['Economista Richard Calderón PREFECTO DE LA PROVINCIA DE IMBABURA'], $solicitud['format']['properties']['destinatario']['enum']);
        $this->assertStringContainsString('PETICIONES DE APOYO COPIADAS DEL TEXTO', $solicitud['messages'][1]['content']);
        $decision = $motor->solicitudDecision($solicitud, $this->valores());
        $this->assertStringContainsString('comunidad cofirmante', $decision['messages'][0]['content']);
        $this->assertStringContainsString('Gobierno Autónomo Descentralizado Parroquial Rural de Imantag y de la comunidad de Piñán', $decision['messages'][1]['content']);
        $resumen = $motor->solicitudResumen($solicitud)['messages'][1]['content'];
        $this->assertSame([null], $motor->solicitudTemporal($solicitud, $this->valores())['format']['properties']['fecha_actividad']['enum']);
        foreach (['Richard Calderón', 'a nombre del Gobierno', 'condiciones climáticas', 'informamos', 'hospedaje y alimentación', 'autorización formal'] as $detalle) {
            $this->assertStringContainsString($detalle, $resumen);
        }
    }

    public function test_decision_y_resumen_tienen_consultas_independientes_y_tiempos_propios(): void
    {
        $motor = app(ClasificadorLocal::class);
        $solicitud = $motor->solicitud('Solicitamos apoyo con materiales por falta de recursos.', config('clasificacion.modelo'));
        $componentes = ['solicitud' => 'El comité solicita materiales al GAD.', 'motivo' => 'Carece de recursos.', 'situacion_actual' => null, 'compromisos' => null];
        $decision = ['done' => true, 'message' => ['content' => json_encode([
            'peticion_material_id' => null, 'emisor_tipo' => 'externo', 'destinatario_tipo' => 'gad_imantag', 'evidencia_id' => 1,
            'comision' => 'Bienes', 'tipo_movimiento' => 'Recibido',
        ])]];
        Http::fakeSequence()
            ->push(['done' => true, 'message' => ['content' => json_encode(array_merge($this->valores(), ['comunidad' => null]))]])
            ->push($decision)
            ->push(['done' => true, 'message' => ['content' => json_encode($componentes)]])
            ->push(['done' => true, 'message' => ['content' => json_encode(['fecha_actividad' => null, 'hora_inicio_actividad' => null, 'hora_ingreso_preparacion' => null])]]);
        $respuesta = $motor->consultar($solicitud);
        $datos = $motor->validar($respuesta);
        Http::assertSentCount(4);
        $this->assertSame('El comité solicita materiales al GAD. Dirigido a: GAD Imantag. Carece de recursos.', $datos['resumen']);
        $this->assertSame($decision, $respuesta['etapas'][1]['respuesta']);
        $this->assertSame('resumen', $respuesta['etapas'][2]['fase']);
        $this->assertArrayNotHasKey('componentes_resumen', $respuesta['etapas'][1]['solicitud']['format']['properties']);
        $this->assertSame(['extraccion', 'decision', 'resumen', 'temporal'], array_column($respuesta['tiempos_ia']['consultas'], 'fase'));
    }

    public function test_peticion_material_final_se_destaca_sin_preasignar_comision(): void
    {
        $motor = app(ClasificadorLocal::class);
        $texto = file_get_contents(base_path('tests/Fixtures/invitacion-aporte-material.txt'));
        $solicitud = $motor->solicitud($texto, config('clasificacion.modelo'));
        $fragmentos = $motor->fragmentosDecision($solicitud);
        $id = array_key_first(array_filter($fragmentos, fn ($cita) => str_contains($cita, 'solicitamos su apoyo de un regalo sorpresa')));
        $this->assertNotNull($id);
        $decision = $motor->solicitudDecision($solicitud, []);
        $this->assertContains($id, $decision['format']['properties']['peticion_material_id']['enum']);
        $this->assertStringContainsString($fragmentos[$id], $decision['messages'][1]['content']);
        $this->assertSame([...array_keys(config('clasificacion.comisiones')), null], $decision['format']['properties']['comision']['enum']);
        $this->assertStringContainsString('peticiones distintas', $motor->solicitudResumen($solicitud)['messages'][0]['content']);
        $sinAporte = preg_replace('/De la misma manera solicitamos[^\n]+/u', '', $texto);
        $otra = $motor->solicitudDecision($motor->solicitud($sinAporte, config('clasificacion.modelo')), []);
        $this->assertStringNotContainsString('regalo sorpresa', $otra['messages'][1]['content']);
        $this->assertSame($decision['format']['properties']['comision']['enum'], $otra['format']['properties']['comision']['enum']);
    }

    private function ejecutar(DocumentoPrueba $doc, array $respuesta): void
    {
        Http::fake(['http://127.0.0.1:11434/api/chat' => function ($request) use ($respuesta) {
            if (isset($request['format']['properties']['evidencia_id'])) {
                $valores = json_decode($respuesta['message']['content'], true);

                $datos = array_merge(['peticion_material_id' => null, 'emisor_tipo' => null, 'destinatario_tipo' => null, 'evidencia_id' => $request['format']['properties']['evidencia_id']['enum'][0] ?? null], array_intersect_key($valores, array_flip(['comision', 'tipo_movimiento'])));

                return Http::response(['done' => true, 'message' => ['content' => json_encode($datos)]]);
            }

            return Http::response($respuesta);
        }]);
        $this->post(route('documentos.clasificar', $doc))->assertRedirect();
        $id = DB::table('ejecuciones_clasificacion')->where('documento_id', $doc->id)->where('estado', 'en_cola')->value('id');
        (new ClasificarDocumento($doc->id, $id))->handle(app(ClasificadorLocal::class));
    }

    public function test_json_autocompleta_revision_genera_codigo_y_preserva_respuesta_original(): void
    {
        $doc = $this->documento();
        $respuesta = ['done' => true, 'done_reason' => 'stop', 'message' => ['content' => json_encode($this->valores())]];
        $this->ejecutar($doc, $respuesta);
        $json = $this->getJson(route('documentos.metadatos', $doc))->assertOk();
        $json->assertJsonPath('comision', 'Vialidad')->assertJsonPath('codigo_sistema', 'GADIM-2026-0514-PER-VIA-045-2026-0001')
            ->assertJsonPath('evaluacion.automaticos', $this->valores())->assertJsonPath('evaluacion.correccion_humana', null)
            ->assertJsonPath('evaluacion.ejecuciones.0.respuesta_original.etapas.0.respuesta', $respuesta);
        $this->get(route('documentos.revision', ['documento' => $doc, 'esperar' => 1]))->assertOk()->assertSee('045-2026')->assertSee('Perafán solicita maquinaria.');
        Http::assertSent(fn ($r) => $r['stream'] === false && $r['format']['additionalProperties'] === false && str_contains($r['messages'][1]['content'], 'rehabilitar la vía'));
        $run = DB::table('ejecuciones_clasificacion')->first();
        (new ClasificarDocumento($doc->id, $run->id))->handle(app(ClasificadorLocal::class));
        Http::assertSentCount(2);
    }

    public function test_tiempo_real_incluye_consultas_y_guardado_y_el_panel_usa_el_total(): void
    {
        $doc = $this->documento();
        $valores = $this->valores();
        DB::listen(function ($query) {
            if (str_starts_with(strtolower($query->sql), 'update') && str_contains($query->sql, 'metadatos_documentales') && str_contains($query->sql, 'automaticos')) {
                usleep(60000);
            }
        });
        Http::fake(function ($request) use ($valores) {
            usleep(25000);
            $contenido = isset($request['format']['properties']['evidencia_id'])
                ? ['peticion_material_id' => null, 'emisor_tipo' => 'externo', 'destinatario_tipo' => 'gad_imantag', 'evidencia_id' => 1, 'comision' => 'Vialidad', 'tipo_movimiento' => 'Recibido'] : $valores;

            return Http::response(['done' => true, 'total_duration' => 900000000000, 'message' => ['content' => json_encode($contenido)]]);
        });
        $this->post(route('documentos.clasificar', $doc))->assertRedirect();
        $id = DB::table('ejecuciones_clasificacion')->value('id');
        (new ClasificarDocumento($doc->id, $id))->handle(app(ClasificadorLocal::class));
        $datos = app(MetadatosDocumentales::class)->exportar($doc);
        $diag = $datos['evaluacion']['diagnostico'];
        $this->assertGreaterThanOrEqual(50, $diag['tiempos_ia']['consultas_ms']);
        $this->assertGreaterThanOrEqual($diag['tiempos_ia']['consultas_ms'] + 58, $diag['duracion_total_ms']);
        $this->assertLessThan(900000, $diag['duracion_total_ms']);
        $this->assertSame($diag['duracion_total_ms'], $diag['duracion_ms']);
        $this->assertSame($diag['duracion_total_ms'], DB::table('ejecuciones_clasificacion')->where('id', $id)->value('duracion_ms'));
        $this->assertSame(['extraccion', 'decision'], array_column($diag['tiempos_ia']['consultas'], 'fase'));
        $this->assertNotEmpty($diag['inicio_procesamiento']);
        $this->assertNotEmpty($diag['fin_procesamiento']);
        $diag['duracion_ms'] = 60000;
        $diag['duracion_total_ms'] = 120000;
        DB::table('metadatos_documentales')->where('documento_id', $doc->id)->update(['diagnostico' => json_encode($diag)]);
        $this->get(route('documentos.revision', $doc))->assertOk()->assertSee('Análisis · 2.00 min');
        unset($diag['duracion_total_ms']);
        DB::table('metadatos_documentales')->where('documento_id', $doc->id)->update(['diagnostico' => json_encode($diag)]);
        $this->get(route('documentos.revision', $doc))->assertOk()->assertSee('Análisis · 1.00 min');
    }

    public function test_revision_reutiliza_etapas_completadas_identicas_con_su_origen(): void
    {
        $doc = $this->documento();
        $respuesta = ['done' => true, 'done_reason' => 'stop', 'message' => ['content' => json_encode($this->valores())]];
        $this->ejecutar($doc, $respuesta);
        $origen = DB::table('ejecuciones_clasificacion')->first()->id;
        $this->ejecutar($doc, $respuesta);
        Http::assertNothingSent();
        $run = DB::table('ejecuciones_clasificacion')->where('id', '!=', $origen)->first();
        $this->assertSame('completado', $run->estado);
        $etapas = json_decode($run->respuesta, true)['etapas'];
        $this->assertSame($origen, $etapas[0]['reutilizada_de']);
        $this->assertSame($origen, $etapas[1]['reutilizada_de']);
        $tiempos = json_decode($run->respuesta, true)['tiempos_ia'];
        $this->assertSame(0, $tiempos['consultas_ms']);
        $this->assertSame([], $tiempos['consultas']);
        $this->assertSame(['extraccion', 'decision'], $tiempos['etapas_reutilizadas']);
    }

    public function test_salida_invalida_no_contamina_campos_y_no_pierde_ocr(): void
    {
        $doc = $this->documento();
        $valores = array_merge($this->valores(), ['comision' => 'Inventada', 'fecha_documento' => '2026-02-31']);
        $this->ejecutar($doc, ['done' => true, 'message' => ['content' => json_encode($valores)]]);
        $this->assertDatabaseHas('ejecuciones_clasificacion', ['estado' => 'error']);
        $this->assertSame('completado', $doc->fresh()->estado_procesamiento);
        $this->assertSame(1, $doc->extracciones()->count());
        $this->getJson(route('documentos.metadatos', $doc))->assertJsonPath('evaluacion.automaticos', null);
        $this->get(route('documentos.revision', ['documento' => $doc, 'esperar' => 1]))->assertOk()->assertSee('No se pudo completar el análisis automático');
    }

    public function test_null_aplica_reemplazo_sin_alterar_prediccion_y_reclasificar_conserva_referencia(): void
    {
        $doc = $this->documento();
        $valores = array_merge($this->valores(), ['comunidad' => null, 'fecha_documento' => null]);
        $this->ejecutar($doc, ['done' => true, 'message' => ['content' => json_encode($valores)]]);
        $json = app(MetadatosDocumentales::class)->exportar($doc);
        $this->assertSame('fecha_carga', $json['evaluacion']['fecha_utilizada_origen']);
        $this->assertStringContainsString('-SCO-VIA-', $json['codigo_sistema']);
        $this->assertNull($json['evaluacion']['automaticos']['fecha_documento']);
        $this->post(route('documentos.metadatos.guardar', $doc), array_merge($this->valores(), ['revision_id' => null, 'comision' => 'Ambiente']))->assertRedirect();
        $codigo = app(MetadatosDocumentales::class)->exportar($doc)['codigo_sistema'];
        $this->ejecutar($doc, ['done' => true, 'message' => ['content' => json_encode($this->valores())]]);
        $json = app(MetadatosDocumentales::class)->exportar($doc);
        $this->assertSame('Ambiente', $json['comision']);
        $this->assertSame('Vialidad', $json['evaluacion']['automaticos']['comision']);
        $this->assertSame($codigo, $json['codigo_sistema']);
        $this->assertCount(2, $json['evaluacion']['ejecuciones']);
    }

    public function test_cola_evade_duplicados_y_seguimiento_espera_metadatos(): void
    {
        $doc = $this->documento();
        $this->post(route('documentos.clasificar', $doc))->assertRedirect();
        $this->post(route('documentos.clasificar', $doc))->assertStatus(409);
        $this->get(route('documentos.revision', ['documento' => $doc, 'esperar' => 1]))->assertSee('processing-followup')->assertDontSee('metadata-heading');
        Queue::assertPushed(ClasificarDocumento::class, 1);
        Http::assertNothingSent();
    }

    public function test_rechaza_entrada_larga_sin_truncar_y_no_envia_a_servidor_externo(): void
    {
        $modelo = app(ClasificadorLocal::class);
        try {
            $modelo->solicitud(str_repeat('a', 14001), 'qwen2.5:1.5b');
            $this->fail('Debió rechazar el texto largo.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('no se ha truncado', $e->getMessage());
        }
        config(['clasificacion.url' => 'https://example.com']);
        $this->expectException(\RuntimeException::class);
        $modelo->validar($modelo->consultar($modelo->solicitud('Texto', 'modelo')));
    }

    public function test_fallo_del_motor_permite_reintentar_sin_reprocesar_ocr(): void
    {
        $doc = $this->documento();
        $doc->update(['ruta_pdf' => 'pdf/conservado.pdf', 'hash_pdf' => str_repeat('a', 64)]);
        $pdfOriginal = $doc->fresh()->ruta_pdf;
        $ocrOriginal = $doc->extracciones()->first()->toArray();
        Http::fake(['*' => Http::response(['error' => 'model not found'], 404)]);
        $this->post(route('documentos.clasificar', $doc))->assertRedirect(route('documentos.index'));
        $run = DB::table('ejecuciones_clasificacion')->first();
        (new ClasificarDocumento($doc->id, $run->id))->handle(app(ClasificadorLocal::class));
        $this->assertDatabaseHas('ejecuciones_clasificacion', ['id' => $run->id, 'estado' => 'error']);
        $this->assertSame('completado', $doc->fresh()->estado_procesamiento);
        $this->getJson(route('documentos.estados', ['uuids' => [$doc->uuid]]))->assertOk()
            ->assertJsonPath('documentos.0.estado_etiqueta', 'Error en clasificación')
            ->assertJsonPath('documentos.0.puede_reintentar_clasificacion', true)
            ->assertJsonPath('documentos.0.listo_revision', false)
            ->assertJsonPath('documentos.0.pdf_disponible', true);
        $pagina = $this->get(route('documentos.index'))->assertOk()->assertSee('Error en clasificación')->assertSee('Reintentar clasificación')->assertSee('Etapa extraccion');
        $dom = new \DOMDocument();
        @$dom->loadHTML($pagina->getContent());
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1, $xpath->query('//form[@data-retry-classification and not(@hidden)]')->length);
        $this->assertSame(0, $xpath->query('//a[@data-review and not(@hidden)]')->length);
        $this->post(route('documentos.clasificar', $doc))->assertRedirect(route('documentos.index'));
        $this->assertDatabaseCount('ejecuciones_clasificacion', 2);
        $this->assertSame(1, $doc->extracciones()->count());
        $this->assertSame($pdfOriginal, $doc->fresh()->ruta_pdf);
        $this->assertSame($ocrOriginal, $doc->extracciones()->first()->toArray());
        $this->getJson(route('documentos.estados', ['uuids' => [$doc->uuid]]))->assertJsonPath('documentos.0.puede_reintentar_clasificacion', false)->assertJsonPath('documentos.0.listo_revision', false);
    }

    public function test_rechaza_json_incompleto_truncado_o_con_valores_vacios(): void
    {
        $modelo = app(ClasificadorLocal::class);
        $casos = [
            ['done' => true, 'message' => ['content' => '{malformado']],
            ['done' => true, 'message' => ['content' => '{}']],
            ['done' => true, 'done_reason' => 'length', 'message' => ['content' => json_encode($this->valores())]],
            ['done' => true, 'message' => ['content' => json_encode(array_merge($this->valores(), ['comision' => '']))]],
        ];
        foreach ($casos as $respuesta) {
            try {
                $modelo->validar($respuesta);
                $this->fail('No se debe aceptar una respuesta inválida.');
            } catch (\RuntimeException|\JsonException|ValidationException $error) {
                $this->assertNotEmpty($error->getMessage());
            }
        }
    }

    public function test_pistas_copian_numero_del_encabezado_sin_confundir_codigo_del_cuerpo(): void
    {
        $modelo = app(ClasificadorLocal::class);
        foreach (['OFICIO CIRCULAR N° ABC-018-2025', 'Oficio No. ENT-009-2024', 'MEMORANDO Nº DEP/012/2026'] as $encabezado) {
            $pistas = $modelo->pistasEncabezado("[Página 1]\n".$encabezado."\nTexto del documento");
            $this->assertStringContainsString(explode(' ', $encabezado)[count(explode(' ', $encabezado)) - 1], $pistas);
        }
        $this->assertSame('', $modelo->pistasEncabezado("Documento sin número\nSe hace referencia al expediente ABC-002-2026."));
        $this->assertSame('', $modelo->pistasEncabezado(str_repeat("Línea del cuerpo\n", 15).'OFICIO N° ABC-018-2025'));
    }

    public function test_esquema_restringe_datos_literales_sin_inventar_comunidad(): void
    {
        $modelo = app(ClasificadorLocal::class);
        $schema = $modelo->esquema("OFICIO CIRCULAR N° ABC-018-2025\nImantag, 2 de octubre de 2025\nInvitación institucional del GAD Imantag.");
        $this->assertSame(['Oficio'], $schema['properties']['tipo_documental']['enum']);
        $this->assertSame(['ABC-018-2025'], $schema['properties']['numero_documento']['enum']);
        $this->assertSame([null], $schema['properties']['comunidad']['enum']);
        $schema = $modelo->esquema("Se dirige a la comunidad de Perafan y San Luis de la\nCarbonería.");
        $this->assertSame(['San Luis de la Carbonería', 'Perafán', null], $schema['properties']['comunidad']['enum']);
        $this->assertSame(['Oficio'], $schema['properties']['tipo_documental']['enum']);
        $schema = $modelo->esquema('La comunidad de Imantag solicita una reunión.');
        $this->assertSame(['Casco Parroquial', null], $schema['properties']['comunidad']['enum']);
    }

    public function test_casco_parroquial_es_candidato_para_actividad_local_pero_no_por_membrete(): void
    {
        $motor = app(ClasificadorLocal::class);
        foreach (['Feria de Salud y Nutrición Imantag.', 'Actividad en la cabecera parroquial.', 'Encuentro en el centro de Imantag.'] as $texto) {
            $this->assertSame(['Casco Parroquial', null], $motor->esquema($texto)['properties']['comunidad']['enum']);
        }
        foreach (['GAD Parroquial Rural de Imantag. Imantag, 12 de octubre de 2026. Se solicita un informe.',
            'Convenio para productores de toda la parroquia de Imantag.'] as $texto) {
            $this->assertSame([null], $motor->esquema($texto)['properties']['comunidad']['enum']);
        }
        $this->assertSame(['Perafán', null], $motor->esquema('GAD Imantag. Se realizará una feria para la comunidad de Perafán.')['properties']['comunidad']['enum']);
    }

    public function test_lugar_catalogado_habilita_comunidad_sin_confundir_otros_centros_civicos(): void
    {
        $motor = app(ClasificadorLocal::class);
        foreach (['Solicitamos usar el Centro Cívico de la parroquia de Imantag para la reunión.',
            "Solicitamos el CENTRO CIVICO DE\nIMANTAG para reunir a las familias."] as $texto) {
            $this->assertSame(['Casco Parroquial', null], $motor->esquema($texto)['properties']['comunidad']['enum']);
        }
        $this->assertSame(['Pucalpa', null], $motor->esquema('GAD Imantag. Solicitamos usar el Centro Cívico de Pucalpa.')['properties']['comunidad']['enum']);
        $this->assertSame([null], $motor->esquema('Unidad Educativa Imantag. Solicitamos apoyo administrativo.')['properties']['comunidad']['enum']);
        $this->assertSame([null], $motor->esquema('GAD Imantag. Se informa del Centro Cívico de otra parroquia.')['properties']['comunidad']['enum']);
    }

    public function test_convocatoria_en_sede_del_gad_imantag_habilita_casco_sin_confundir_membretes_o_otras_sedes(): void
    {
        $motor = app(ClasificadorLocal::class);
        $contexto = 'El GAD Parroquial Rural de Imantag delega al vocal. ';
        foreach (['Solicito su presencia en las instalaciones del GAD Parroquial el día jueves, para visitar distintas comunidades.',
            'Se requiere asistencia a las oficinas del GAD Parroquial de Imantag para organizar la campaña.'] as $convocatoria) {
            $this->assertSame(['Casco Parroquial', null], $motor->esquema($contexto.$convocatoria)['properties']['comunidad']['enum']);
        }
        foreach (['Dirección de contacto: instalaciones del GAD Parroquial.',
            'Solicito su presencia en las instalaciones del GAD Parroquial de Quiroga el día jueves.',
            'La campaña recorrerá distintas comunidades de toda la parroquia.'] as $texto) {
            $this->assertSame([null], $motor->esquema($contexto.$texto)['properties']['comunidad']['enum']);
        }
        $this->assertSame([null], $motor->esquema('GAD Parroquial de Quiroga. Solicito su presencia en las instalaciones del GAD Parroquial el día jueves.')['properties']['comunidad']['enum']);
    }

    public function test_convocatoria_con_fecha_larga_y_hora_no_pierde_la_sede(): void
    {
        $motor = app(ClasificadorLocal::class);
        $contexto = "El GAD Parroquial Rural de Imantag invita a la actividad.\n\n";
        foreach (['en las instalaciones del GAD Parroquial de Imantag.', 'en las instalaciones del GAD Parroquial.'] as $lugar) {
            $texto = $contexto.'La reunión se llevará a cabo para '.str_repeat('coordinar el seguimiento de las actividades, ', 6)
                .'el viernes 4 de septiembre de 2026, a las 11:00 a.m., '.$lugar;
            $this->assertSame(['Casco Parroquial', null], $motor->esquema($texto)['properties']['comunidad']['enum']);
        }
        $this->assertSame([null], $motor->esquema($contexto."Se convoca a una reunión para coordinar actividades.\n\nDirección de contacto: oficinas del GAD Parroquial.")['properties']['comunidad']['enum']);
        $this->assertSame([null], $motor->esquema($contexto.'La reunión tendrá lugar en las instalaciones del GAD Parroquial de Quiroga.')['properties']['comunidad']['enum']);
    }

    public function test_gestion_interna_habilita_casco_sin_convertirlo_en_valor_por_defecto(): void
    {
        $motor = app(ClasificadorLocal::class);
        $texto = "Oficio N° INT-2026\n\nIngeniero Luis\nVOCAL GAD PARROQUIAL IMANTAG – COMISIÓN SOCIO CULTURAL\n\nPresente.\n\nA nombre del Gobierno Autónomo Descentralizado Parroquial Rural de Imantag, reciba un saludo.\n\nInformamos la disponibilidad presupuestaria y solicitamos presentar un proyecto sostenible.";
        $this->assertSame(['Casco Parroquial', null], $motor->esquema($texto)['properties']['comunidad']['enum']);
        $externo = str_replace('VOCAL GAD PARROQUIAL IMANTAG – COMISIÓN SOCIO CULTURAL', 'DIRECTOR DE LA ASOCIACIÓN PROVINCIAL', $texto);
        $this->assertSame([null], $motor->esquema($externo)['properties']['comunidad']['enum']);
        $recibido = str_replace('Gobierno Autónomo Descentralizado Parroquial Rural de Imantag, reciba', 'Comité de Vecinos, reciba', $texto);
        $this->assertSame([null], $motor->esquema($recibido)['properties']['comunidad']['enum']);
        $rural = $texto.' El proyecto se destina específicamente a la comunidad de Perafán.';
        $this->assertSame(['Perafán', 'Casco Parroquial', null], $motor->esquema($rural)['properties']['comunidad']['enum']);
    }

    public function test_revision_de_comunidad_conserva_todos_los_demas_campos_y_la_respuesta_original(): void
    {
        $motor = app(ClasificadorLocal::class);
        $solicitud = $motor->solicitud('Feria de Salud y Nutrición Imantag.', config('clasificacion.modelo'));
        $solicitud['revision_parcial'] = ['campo' => 'comunidad'];
        $previos = array_merge($this->valores(), ['comunidad' => null]);
        $original = ['done' => true, 'message' => ['content' => json_encode(['evidencia_id' => 1, 'comunidad' => 'Casco Parroquial', 'comision' => 'Ambiente'])]];
        Http::fakeSequence()->push($original);
        $respuesta = $motor->consultar($solicitud, $previos);
        $this->assertSame(array_merge($previos, ['comunidad' => 'Casco Parroquial']), $motor->validar($respuesta, $solicitud['format']));
        $this->assertSame($original, $respuesta['etapas'][0]['respuesta']);
        $this->assertSame('Feria de Salud y Nutrición Imantag.', $respuesta['etapas'][0]['evidencia_comunidad']);
        $this->assertSame(['comunidad'], array_column($respuesta['tiempos_ia']['consultas'], 'fase'));
        Http::assertSentCount(1);
    }

    public function test_revision_de_comunidad_rechaza_valor_sin_evidencia(): void
    {
        $motor = app(ClasificadorLocal::class);
        $solicitud = $motor->solicitud('Feria local de Imantag.', config('clasificacion.modelo'));
        $solicitud['revision_parcial'] = ['campo' => 'comunidad'];
        Http::fakeSequence()->push(['done' => true, 'message' => ['content' => json_encode(['evidencia_id' => null, 'comunidad' => 'Casco Parroquial'])]]);
        $respuesta = $motor->consultar($solicitud, array_merge($this->valores(), ['comunidad' => null]));
        $this->assertFalse($respuesta['done']);
        $this->assertStringContainsString('pasaje de evidencia', $respuesta['error_composicion']);
    }

    public function test_roles_separan_la_institucion_emisora_del_encabezado_destinatario(): void
    {
        $modelo = app(ClasificadorLocal::class);
        $texto = "OFICIO N° ABC-018-2025\nCiudad, 2 de octubre de 2025\n\nSeñora\nAna Pérez\nDIRECTORA\nPresente.\n\nA nombre de la Asociación de Productores reciba un cordial saludo.";
        $schema = $modelo->esquema($texto);
        $this->assertSame(['Asociación de Productores'], $schema['properties']['remitente']['enum']);
        $this->assertSame(['Señora Ana Pérez DIRECTORA'], $schema['properties']['destinatario']['enum']);
    }

    public static function cronologiasResumen(): array
    {
        return [
            'evento con ingreso previo' => [['fecha_actividad' => '2025-10-02', 'hora_inicio_actividad' => '16:00', 'hora_ingreso_preparacion' => '15:00'], 'Se solicita apoyo con materiales. Dirigido a: GAD Imantag. Fecha de la actividad: 2025-10-02. Inicio: 16:00. Ingreso o preparación: 15:00.'],
            'sin datos temporales conocidos' => [['fecha_actividad' => null, 'hora_inicio_actividad' => null, 'hora_ingreso_preparacion' => null], 'Se solicita apoyo con materiales. Dirigido a: GAD Imantag.'],
            'componentes completos sin texto añadido' => [
                ['fecha_actividad' => null, 'hora_inicio_actividad' => null, 'hora_ingreso_preparacion' => null],
                'Se solicita apoyo con materiales. Dirigido a: GAD Imantag. El deterioro se debe al clima y al tránsito. La maquinaria ya trabaja en la vía. La comunidad proporcionará alimentación.',
                ['motivo' => 'El deterioro se debe al clima y al tránsito', 'situacion_actual' => 'La maquinaria ya trabaja en la vía.', 'compromisos' => 'La comunidad proporcionará alimentación.'],
            ],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('cronologiasResumen')]
    public function test_resumen_por_etapas_preserva_las_respuestas_y_los_metadatos(array $cronologia, string $esperado, array $componentes = []): void
    {
        $modelo = app(ClasificadorLocal::class);
        $texto = "OFICIO N° ABC-018-2025\n\nSolicitamos su apoyo con materiales para la actividad.\n\nLa reunión será el 2 de octubre a las 16h00; ingreso desde las 15h00.";
        $solicitud = $modelo->solicitud($texto, config('clasificacion.modelo'));
        $valores = array_merge($this->valores(), ['numero_documento' => 'ABC-018-2025', 'comunidad' => null]);
        $primera = ['done' => true, 'message' => ['content' => json_encode($valores)]];
        $temporal = ['done' => true, 'message' => ['content' => json_encode($cronologia)]];
        $segunda = ['done' => true, 'message' => ['content' => json_encode(array_merge(['solicitud' => 'Se solicita apoyo con materiales.', 'motivo' => null, 'situacion_actual' => null, 'compromisos' => null], $componentes))]];
        $decision = ['done' => true, 'message' => ['content' => json_encode(['peticion_material_id' => null, 'emisor_tipo' => null, 'destinatario_tipo' => null, 'evidencia_id' => 2, 'comision' => 'Vialidad', 'tipo_movimiento' => 'Recibido'])]];
        Http::fakeSequence()->push($primera)->push($decision)->push($segunda)->push($temporal);
        $respuesta = $modelo->consultar($solicitud);
        $resultado = $modelo->validar($respuesta, $solicitud['format']);
        $this->assertSame($esperado, $resultado['resumen']);
        $this->assertSame($valores['comision'], $resultado['comision']);
        $this->assertSame($primera, $respuesta['etapas'][0]['respuesta']);
        $this->assertSame($segunda, $respuesta['etapas'][2]['respuesta']);
        Http::assertSentCount(4);
    }

    public function test_resumen_incompleto_se_archiva_sin_publicar_datos_parciales(): void
    {
        $modelo = app(ClasificadorLocal::class);
        $texto = 'Solicitamos su apoyo con materiales.';
        $solicitud = $modelo->solicitud($texto, config('clasificacion.modelo'));
        $valores = array_merge($this->valores(), ['comunidad' => null]);
        $primera = ['done' => true, 'message' => ['content' => json_encode($valores)]];
        $segunda = ['done' => true, 'done_reason' => 'length', 'message' => ['content' => '{']];
        $temporal = ['done' => true, 'message' => ['content' => json_encode(['fecha_actividad' => null, 'hora_inicio_actividad' => null, 'hora_ingreso_preparacion' => null])]];
        $decision = ['done' => true, 'message' => ['content' => json_encode(['peticion_material_id' => null, 'emisor_tipo' => null, 'destinatario_tipo' => null, 'evidencia_id' => 1, 'comision' => 'Vialidad', 'tipo_movimiento' => 'Recibido'])]];
        Http::fakeSequence()->push($primera)->push($decision)->push($segunda)->push($temporal);
        $respuesta = $modelo->consultar($solicitud);
        $this->assertFalse($respuesta['done']);
        $this->assertSame($primera, $respuesta['etapas'][0]['respuesta']);
        $this->assertSame($segunda, $respuesta['etapas'][2]['respuesta']);
        $this->expectException(\RuntimeException::class);
        $modelo->validar($respuesta, $solicitud['format']);
    }

    public function test_movimiento_se_apoya_en_header_y_firma_no_solo_en_membrete(): void
    {
        $modelo = app(ClasificadorLocal::class);
        $texto = "Señora Presidenta del GAD Imantag\nAsunto: Apoyo vial\nSolicitamos maquinaria.\nAtentamente,\nComunidad de Perafán";
        $solicitud = $modelo->solicitud($texto, config('clasificacion.modelo'));
        $roles = ['remitente' => 'Comunidad de Perafán', 'destinatario' => 'Señora Presidenta del GAD Imantag'];
        $decision = $modelo->solicitudDecision($solicitud, $roles);
        $this->assertSame(['Recibido'], $decision['format']['properties']['tipo_movimiento']['enum']);
        $solicitud = $modelo->solicitud('GAD Imantag: documento sin autor ni destinatario demostrables.', config('clasificacion.modelo'));
        $decision = $modelo->solicitudDecision($solicitud, $roles);
        $this->assertSame(['Recibido', 'Enviado'], $decision['format']['properties']['tipo_movimiento']['enum']);
    }

    public function test_modelos_por_etapa_liberan_memoria_y_desactivan_pensamiento_del_clasificador(): void
    {
        config(['clasificacion.modelo_decision' => 'qwen3.5:4b']);
        $motor = app(ClasificadorLocal::class);
        $solicitud = $motor->solicitud('Texto de prueba.', 'qwen2.5:1.5b');
        $decision = $motor->solicitudDecision($solicitud, []);
        $this->assertSame('0', $solicitud['keep_alive']);
        $this->assertSame('qwen3.5:4b', $decision['model']);
        $this->assertFalse($decision['think']);
        $this->assertSame('0', $decision['keep_alive']);
    }

    public function test_oficio_sin_numero_activa_revision_sin_ser_invitacion_y_reconoce_junta_externa(): void
    {
        $motor = app(ClasificadorLocal::class);
        $texto = file_get_contents(base_path('tests/Fixtures/agua-retroexcavadora.txt'));
        $solicitud = $motor->solicitud($texto, config('clasificacion.modelo'));
        $this->assertStringNotContainsString('invitación', mb_strtolower($texto));
        $this->assertTrue($motor->requiereRevisionDocumental($solicitud, $this->valores()));
        $this->assertTrue($motor->requiereRevisionDocumental($solicitud, array_merge($this->valores(), ['numero_documento' => null])));
        $propiedades = $motor->solicitudRevisionDocumental($solicitud, [])['format']['properties'];
        $this->assertSame(['Junta de Agua Potable de Imantag'], $propiedades['remitente']['enum']);
        $this->assertSame(['externo'], $propiedades['emisor_tipo']['enum']);
        $this->assertSame(['gad_imantag'], $propiedades['destinatario_tipo']['enum']);
        $this->assertSame([null], $propiedades['numero_documento']['enum']);
        $this->assertStringContainsString('PRESIDENTA DEL GAD PARROQUIAL DE IMANTAG', $propiedades['destinatario']['enum'][0]);
    }

    public function test_junta_parroquial_no_se_confunde_con_junta_de_agua_por_la_palabra_junta(): void
    {
        $motor = app(ClasificadorLocal::class);
        $texto = "Señora Directora\n\nPresente\n\nSolicitamos apoyo.\n\nAtentamente,\nJunta Parroquial de Otra Localidad";
        $solicitud = $motor->solicitud($texto, config('clasificacion.modelo'));
        $propiedades = $motor->solicitudRevisionDocumental($solicitud, [])['format']['properties'];
        $this->assertSame(['Junta Parroquial de Otra Localidad'], $propiedades['remitente']['enum']);
        $this->assertSame(['gad_imantag', 'externo', null], $propiedades['emisor_tipo']['enum']);
    }

    public function test_solicitud_de_junta_revisa_movimiento_numero_y_representacion_institucional(): void
    {
        $motor = app(ClasificadorLocal::class);
        $solicitud = $motor->solicitud(file_get_contents(base_path('tests/Fixtures/agua-retroexcavadora.txt')), config('clasificacion.modelo'));
        $propiedades = $motor->solicitudRevisionDocumental($solicitud, [])['format']['properties'];
        $inicial = array_merge($this->valores(), ['comunidad' => null, 'fecha_documento' => '2026-06-01',
            'numero_documento' => 'N° 12345', 'tipo_movimiento' => 'Enviado', 'remitente' => 'Mariano Tambaco',
            'destinatario' => $propiedades['destinatario']['enum'][0]]);
        $revision = array_merge($inicial, ['remitente' => $propiedades['remitente']['enum'][0], 'numero_documento' => null,
            'emisor_tipo' => 'externo', 'destinatario_tipo' => 'gad_imantag',
            'evidencia_remitente_id' => $propiedades['evidencia_remitente_id']['enum'][0],
            'evidencia_destinatario_id' => $propiedades['evidencia_destinatario_id']['enum'][0],
            'evidencia_tipo_documental_id' => $propiedades['evidencia_destinatario_id']['enum'][0],
            'evidencia_numero_documento_id' => null]);
        $referencia = json_decode(file_get_contents(base_path('tests/Fixtures/agua-retroexcavadora.referencia.json')), true, 512, JSON_THROW_ON_ERROR);
        Http::fakeSequence()->push(['done' => true, 'message' => ['content' => json_encode($inicial)]])
            ->push(['done' => true, 'message' => ['content' => json_encode($revision)]])
            ->push(['done' => true, 'message' => ['content' => json_encode(['comision' => 'Ambiente', 'resumen' => $referencia['resumen']])]])
            ->push(['done' => true, 'message' => ['content' => json_encode(['comision' => 'Vialidad'])]]);
        $respuesta = $motor->consultar($solicitud);
        $salida = $motor->validar($respuesta, $solicitud['format']);
        foreach (['comision', 'tipo_movimiento', 'fecha_documento', 'comunidad', 'tipo_documental', 'numero_documento'] as $campo) {
            $this->assertSame($referencia[$campo], $salida[$campo], $campo);
        }
        $this->assertSame('Junta de Agua Potable de Imantag', $salida['remitente']);
        $this->assertStringContainsString('Mariano Tambaco', $salida['resumen']);
        $this->assertSame(['extraccion', 'revision_documental', 'contenido_documental', 'comision_documental'], array_column($respuesta['etapas'], 'fase'));
        $this->assertStringNotContainsString('12345', $respuesta['etapas'][1]['solicitud']['messages'][1]['content']);
        Http::assertSentCount(4);
    }

    public function test_seguimiento_de_proyecto_activa_revision_aunque_el_oficio_este_numerado(): void
    {
        $motor = app(ClasificadorLocal::class);
        $texto = file_get_contents(base_path('tests/Fixtures/seguimiento-riego.txt'));
        $solicitud = $motor->solicitud($texto, config('clasificacion.modelo'));
        $this->assertSame(['GADPRI-288-2026'], $solicitud['format']['properties']['numero_documento']['enum']);
        $this->assertSame(['Oficio'], $solicitud['format']['properties']['tipo_documental']['enum']);
        $this->assertTrue($motor->requiereRevisionDocumental($solicitud, $this->valores()));
        $this->assertStringNotContainsString(',', $solicitud['format']['properties']['remitente']['enum'][0]);
        $contenido = $motor->solicitudContenidoDocumental($solicitud, $this->valores())['messages'][1]['content'];
        foreach (['ECONOMÍA FAMILIAR', 'RIEGO PARCELARIO', '04 de septiembre', '11h00', 'instalaciones del GAD'] as $detalle) {
            $this->assertStringContainsString($detalle, $contenido);
        }
        $otra = $motor->solicitud("OFICIO N° ABC-2027\n\nReunión para revisar el proyecto de vacunación comunitaria.", config('clasificacion.modelo'));
        $this->assertTrue($motor->requiereRevisionDocumental($otra, $this->valores()));
        $this->assertSame([...array_keys(config('clasificacion.comisiones')), null], $motor->solicitudComisionDocumental($otra)['format']['properties']['comision']['enum']);
    }

    public function test_reunion_productiva_revisa_comision_y_amplia_resumen_sin_cambiar_identidad_documental(): void
    {
        $motor = app(ClasificadorLocal::class);
        $solicitud = $motor->solicitud(file_get_contents(base_path('tests/Fixtures/seguimiento-riego.txt')), config('clasificacion.modelo'));
        $propiedades = $motor->solicitudRevisionDocumental($solicitud, [])['format']['properties'];
        $inicial = array_merge($this->valores(), ['comision' => 'Sociocultura', 'tipo_movimiento' => 'Enviado', 'fecha_documento' => '2026-09-01',
            'comunidad' => null, 'numero_documento' => 'GADPRI-288-2026', 'remitente' => $propiedades['remitente']['enum'][0],
            'destinatario' => $propiedades['destinatario']['enum'][0]]);
        $pasajes = $motor->pasajesRevisionDocumental($solicitud);
        $numeroId = array_key_first(array_filter($pasajes, fn ($pasaje) => str_contains($pasaje, 'GADPRI-288-2026')));
        $revision = array_merge($inicial, ['emisor_tipo' => 'gad_imantag', 'destinatario_tipo' => 'externo',
            'evidencia_remitente_id' => $propiedades['evidencia_remitente_id']['enum'][0],
            'evidencia_destinatario_id' => $propiedades['evidencia_destinatario_id']['enum'][0],
            'evidencia_tipo_documental_id' => $numeroId, 'evidencia_numero_documento_id' => $numeroId]);
        $referencia = json_decode(file_get_contents(base_path('tests/Fixtures/seguimiento-riego.referencia.json')), true, 512, JSON_THROW_ON_ERROR);
        Http::fakeSequence()->push(['done' => true, 'message' => ['content' => json_encode($inicial)]])
            ->push(['done' => true, 'message' => ['content' => json_encode($revision)]])
            ->push(['done' => true, 'message' => ['content' => json_encode(['comision' => 'Sociocultura', 'resumen' => $referencia['resumen']])]])
            ->push(['done' => true, 'message' => ['content' => json_encode(['comision' => 'Económico-Productiva'])]]);
        $respuesta = $motor->consultar($solicitud);
        $salida = $motor->validar($respuesta, $solicitud['format']);
        foreach (['comision', 'tipo_movimiento', 'fecha_documento', 'comunidad', 'tipo_documental', 'numero_documento'] as $campo) {
            $this->assertSame($referencia[$campo], $salida[$campo], $campo);
        }
        $this->assertStringContainsString('11h00', $salida['resumen']);
        $this->assertStringContainsString('riego parcelario', $salida['resumen']);
        $this->assertSame('comision_documental', $respuesta['etapas'][3]['fase']);
        Http::assertSentCount(4);
    }

    public function test_politica_de_registro_exige_oficio_y_movimiento_binario(): void
    {
        $motor = app(ClasificadorLocal::class);
        foreach (['ACTA N° ACT-2026-12', 'INVITACIÓN A UN EVENTO', 'CONVENIO DE COOPERACIÓN'] as $texto) {
            $schema = $motor->esquema($texto);
            $this->assertSame(['Oficio'], $schema['properties']['tipo_documental']['enum']);
            $this->assertSame(['Recibido', 'Enviado'], $schema['properties']['tipo_movimiento']['enum']);
        }
        foreach ([['tipo_documental' => 'Convenio'], ['tipo_movimiento' => null]] as $invalido) {
            try {
                $motor->validar(['done' => true, 'message' => ['content' => json_encode(array_merge($this->valores(), $invalido))]]);
                $this->fail('No debe publicarse un registro incompatible con la política institucional.');
            } catch (\Illuminate\Validation\ValidationException $error) {
                $this->assertArrayHasKey(array_key_first($invalido), $error->errors());
            }
        }
    }

    public function test_documento_extenso_separa_finalidad_y_verifica_resumen_y_horarios_sin_consultas_adicionales(): void
    {
        $motor = app(ClasificadorLocal::class);
        $texto = "[Página 1]\nOficio N° EXT-2026\n\nAsociación de Productores\n\n[Página 2]\nInvitamos a las juntas parroquiales a una jornada productiva el 10 de mayo de 2026, de 09h00 a 13h00. Confirmar hasta el 7 de mayo.";
        $solicitud = $motor->solicitud($texto, config('clasificacion.modelo'));
        $valores = array_merge($this->valores(), ['numero_documento' => 'EXT-2026', 'comunidad' => null,
            'comision' => 'Económico-Productiva', 'resumen' => 'La Asociación invita a las juntas a la jornada productiva del 10 de mayo de 2026, de 09h00 a 13h00. Confirmar hasta el 7 de mayo.']);
        $original = ['done' => true, 'message' => ['content' => json_encode($valores)]];
        Http::fakeSequence()->push(['done' => true, 'message' => ['content' => json_encode(['evidencia_id' => 1, 'comision' => 'Económico-Productiva'])]])->push($original);
        $respuesta = $motor->consultar($solicitud);
        $this->assertSame($valores, $motor->validar($respuesta, $solicitud['format']));
        $this->assertSame(['finalidad_documental', 'analisis_integral'], array_column($respuesta['etapas'], 'fase'));
        $this->assertSame($original, $respuesta['etapas'][1]['respuesta']);
        $this->assertSame(config('clasificacion.modelo_decision'), $respuesta['etapas'][1]['solicitud']['model']);
        $this->assertSame(['Económico-Productiva'], $respuesta['etapas'][1]['solicitud']['format']['properties']['comision']['enum']);
        $this->assertStringContainsString('13h00', $respuesta['etapas'][1]['solicitud']['messages'][1]['content']);
        $this->assertCount(2, $respuesta['tiempos_ia']['consultas']);
        $this->assertTrue($motor->requiereAnalisisIntegral($motor->solicitud(str_repeat('Antecedente. ', 350), config('clasificacion.modelo'))));
        $this->assertFalse($motor->requiereAnalisisIntegral($motor->solicitud('Solicitud breve.', config('clasificacion.modelo'))));
        Http::assertSentCount(2);
    }

    public function test_circular_externa_conserva_emisor_multilinea_y_destinatarios_colectivos(): void
    {
        $motor = app(ClasificadorLocal::class);
        $texto = "[Página 1]\nOficio N° CIRC-2026\n\nIngeniera Ana\nPRESIDENTA DE LA ASOCIACIÓN NORTE\nPresente\n\nIngeniero Luis\nPRESIDENTE DE LA ASOCIACIÓN SUR\nPresente\n\n[Página 2]\nReciba un saludo de quienes conformamos el Consejo de Organizaciones\nProductivas del Ecuador – COPE, entidad asociativa. Invitamos a un encuentro de fomento productivo.";
        $solicitud = $motor->solicitud($texto, config('clasificacion.modelo'));
        $this->assertSame(['Consejo de Organizaciones Productivas del Ecuador – COPE'], $solicitud['format']['properties']['remitente']['enum']);
        $this->assertArrayNotHasKey('enum', $solicitud['format']['properties']['destinatario']);
        $integral = $motor->solicitudIntegral($solicitud);
        $this->assertSame(['Recibido'], $integral['format']['properties']['tipo_movimiento']['enum']);
        $this->assertStringContainsString('Económico-Productiva para fomento productivo', $integral['messages'][0]['content']);
        $this->assertStringContainsString('describe el colectivo', $integral['messages'][0]['content']);
    }

    public function test_analisis_por_etapas_reanuda_con_modelo_nuevo_sin_repetir_consultas(): void
    {
        $motor = new ClasificadorLocal();
        $solicitud = $motor->solicitud("[Página 1]\nOficio N° EXT-2026\n[Página 2]\nInvitamos a una jornada productiva.", config('clasificacion.modelo'));
        $valores = array_merge($this->valores(), ['comunidad' => null, 'numero_documento' => 'EXT-2026', 'comision' => 'Económico-Productiva']);
        $finalidad = ['done' => true, 'message' => ['content' => json_encode(['evidencia_id' => 1, 'comision' => 'Económico-Productiva'])]];
        $integral = ['done' => true, 'message' => ['content' => json_encode($valores)]];
        Http::fakeSequence()->push($finalidad)->push($integral);
        $primera = $motor->consultar($solicitud, null, [], true);
        $this->assertTrue($primera['continuacion']);
        $this->assertFalse($primera['done']);
        $this->assertSame('analisis_integral', $primera['fase_siguiente']);
        Http::assertSentCount(1);
        $etapas = array_map(fn ($e) => $e + ['ejecucion_origen' => 'persistida'], $primera['etapas']);
        $segunda = (new ClasificadorLocal())->consultar($solicitud, null, $etapas, true);
        $this->assertSame($valores, $motor->validar($segunda, $solicitud['format']));
        $this->assertSame($finalidad, $segunda['etapas'][0]['respuesta']);
        $this->assertSame($integral, $segunda['etapas'][1]['respuesta']);
        $this->assertSame('persistida', $segunda['etapas'][0]['reutilizada_de']);
        $this->assertSame(['analisis_integral'], array_column($segunda['tiempos_ia']['consultas'], 'fase'));
        Http::assertSentCount(2);
    }

    public function test_trabajador_guarda_checkpoint_y_solo_publica_al_completar(): void
    {
        $doc = $this->documento();
        DB::transaction(fn () => app(\App\Services\ColaClasificacion::class)->encolar($doc));
        $run = DB::table('ejecuciones_clasificacion')->where('documento_id', $doc->id)->first();
        Http::fakeSequence()->push(['done' => true, 'message' => ['content' => json_encode($this->valores())]])
            ->push(['done' => true, 'message' => ['content' => json_encode(['peticion_material_id' => null,
                'emisor_tipo' => 'externo', 'destinatario_tipo' => 'gad_imantag', 'evidencia_id' => 1,
                'comision' => 'Vialidad', 'tipo_movimiento' => 'Recibido'])]]);
        $primero = new ClasificarDocumento($doc->id, $run->id);
        $cola = \Mockery::mock(\Illuminate\Contracts\Queue\Job::class);
        $cola->shouldReceive('release')->once()->with(1);
        $primero->setJob($cola);
        $primero->handle(new ClasificadorLocal());
        $guardado = DB::table('ejecuciones_clasificacion')->where('id', $run->id)->first();
        $this->assertSame('en_cola', $guardado->estado);
        $this->assertNull(DB::table('metadatos_documentales')->where('documento_id', $doc->id)->value('automaticos'));
        $this->assertTrue(json_decode($guardado->respuesta, true)['continuacion']);
        Http::assertSentCount(1);
        $segundo = new ClasificarDocumento($doc->id, $run->id);
        // Simular un trabajador interrumpido con la etapa anterior ya persistida.
        DB::table('ejecuciones_clasificacion')->where('id', $run->id)->update(['estado' => 'procesando']);
        $colaReanudada = \Mockery::mock(\Illuminate\Contracts\Queue\Job::class);
        $colaReanudada->shouldReceive('attempts')->once()->andReturn(2);
        $segundo->setJob($colaReanudada);
        $segundo->handle(new ClasificadorLocal());
        $terminado = DB::table('ejecuciones_clasificacion')->where('id', $run->id)->first();
        $this->assertSame('completado', $terminado->estado, $terminado->error ?? '');
        $this->assertSame($this->valores(), json_decode($terminado->metadatos, true));
        $this->assertSame(['extraccion', 'decision'], array_column(json_decode($terminado->respuesta, true)['tiempos_ia']['consultas'], 'fase'));
        Http::assertSentCount(2);
    }

    public function test_checkpoint_no_se_reutiliza_si_cambian_fuente_u_opciones(): void
    {
        $motor = new ClasificadorLocal();
        $solicitud = $motor->solicitud("[Página 1]\nOficio.\n[Página 2]\nEncuentro productivo.", config('clasificacion.modelo'));
        $finalidad = ['done' => true, 'message' => ['content' => json_encode(['evidencia_id' => 1, 'comision' => 'Económico-Productiva'])]];
        Http::fakeSequence()->push($finalidad)->push($finalidad)->push($finalidad);
        $primera = $motor->consultar($solicitud, null, [], true);
        $etapas = array_map(fn ($e) => $e + ['ejecucion_origen' => 'persistida'], $primera['etapas']);
        $otraFuente = $solicitud;
        $otraFuente['messages'][1]['content'] .= "\nOtra petición distinta.";
        $segunda = (new ClasificadorLocal())->consultar($otraFuente, null, $etapas, true);
        $this->assertTrue($segunda['continuacion']);
        $this->assertArrayNotHasKey('reutilizada_de', $segunda['etapas'][0]);
        $otrasOpciones = $solicitud;
        $otrasOpciones['options']['seed']++;
        $tercera = (new ClasificadorLocal())->consultar($otrasOpciones, null, $etapas, true);
        $this->assertTrue($tercera['continuacion']);
        $this->assertArrayNotHasKey('reutilizada_de', $tercera['etapas'][0]);
        Http::assertSentCount(3);
    }

    public function test_emision_literal_del_gad_hacia_vocal_interno_solo_admite_enviado(): void
    {
        $motor = app(ClasificadorLocal::class);
        $texto = "[Página 1]\nOFICIO N° INT-2026\n\nSeñor vocal\nCOMISIÓN DEPORTIVA DEL GAD IMANTAG\nPresente\n\nA nombre del Gobierno Autónomo Descentralizado Parroquial Rural de Imantag, reciba un saludo.\n\n[Página 2]\nSe informa disponibilidad para deporte y se solicita un proyecto sostenible.\nAtentamente,\nPresidenta del GAD Imantag";
        $solicitud = $motor->solicitud($texto, config('clasificacion.modelo'));
        $integral = $motor->solicitudIntegral($solicitud);
        $this->assertSame(['Enviado'], $integral['format']['properties']['tipo_movimiento']['enum']);
        $this->assertStringContainsString('incluso si se dirige a sus propios vocales', $integral['messages'][0]['content']);
        $this->assertStringContainsString('no amplíes el destino a cultura', $integral['messages'][0]['content']);
        $valores = array_merge($this->valores(), ['remitente' => 'Gobierno Autónomo Descentralizado Parroquial Rural de Imantag',
            'destinatario' => $solicitud['format']['properties']['destinatario']['enum'][0], 'numero_documento' => 'INT-2026', 'comunidad' => null]);
        Http::fakeSequence()->push(['done' => true, 'message' => ['content' => json_encode(['evidencia_id' => 1, 'comision' => 'Vialidad'])]])
            ->push(['done' => true, 'message' => ['content' => json_encode($valores)]]);
        $respuesta = $motor->consultar($solicitud);
        $this->assertFalse($respuesta['done']);
        $this->assertStringContainsString('tipo_movimiento', $respuesta['error_composicion']);
        Http::assertSentCount(2);
    }

    public function test_analisis_integral_rechaza_una_finalidad_inventada(): void
    {
        $motor = app(ClasificadorLocal::class);
        $solicitud = $motor->solicitud("[Página 1]\nOficio.\n[Página 2]\nSolicitamos un taller de producción agrícola.", config('clasificacion.modelo'));
        Http::fakeSequence()->push(['done' => true, 'message' => ['content' => json_encode(['evidencia_id' => 999999, 'comision' => 'Político Institucional'])]]);
        $respuesta = $motor->consultar($solicitud);
        $this->assertFalse($respuesta['done']);
        $this->assertStringContainsString('evidencia literal', $respuesta['error_composicion']);
        Http::assertSentCount(1);
    }

    public function test_documento_extenso_incompleto_no_publica_y_conserva_el_fallo_integral(): void
    {
        $motor = app(ClasificadorLocal::class);
        $solicitud = $motor->solicitud("[Página 1]\nTexto.\n[Página 2]\nContinuación.", config('clasificacion.modelo'));
        Http::fakeSequence()->push(['done' => true, 'message' => ['content' => json_encode(['evidencia_id' => null, 'comision' => null])]])
            ->push(['done' => true, 'done_reason' => 'length', 'message' => ['content' => '{']]);
        $respuesta = $motor->consultar($solicitud);
        $this->assertFalse($respuesta['done']);
        $this->assertSame('analisis_integral', $respuesta['etapas'][1]['fase']);
        Http::assertSentCount(2);
        $this->expectException(\RuntimeException::class);
        $motor->validar($respuesta, $solicitud['format']);
    }

    private function textoConvenio(): string
    {
        return "[Página 1]\nCONVENIO DE COOPERACIÓN PARA LA PRODUCCIÓN AGROPECUARIA\n\nComparecen el GAD Parroquial Rural de Imantag y la Asociación Productiva del Norte. Las partes acuerdan capacitación y comercialización para el proyecto agrícola. Se realizarán reuniones de seguimiento.\n\nSe cita el Decreto N° 3054 del año 2008.\n\n[Página 2]\nPara constancia de lo acordado, las partes firman en dos ejemplares a los 25 días del mes de abril del año dos mil veinte y seis.\n\nPor el GAD Parroquial y por la Asociación.";
    }

    public function test_convenio_no_activa_revision_de_carta_por_mencionar_reuniones_o_proyectos(): void
    {
        $motor = app(ClasificadorLocal::class);
        $solicitud = $motor->solicitud($this->textoConvenio(), config('clasificacion.modelo'));
        $this->assertTrue($motor->esConvenio($this->textoConvenio()));
        $this->assertFalse($motor->requiereRevisionDocumental($solicitud, $this->valores()));
        $this->assertSame(['Oficio'], $solicitud['format']['properties']['tipo_documental']['enum']);
        $this->assertSame([null], $solicitud['format']['properties']['numero_documento']['enum']);
        $this->assertSame(['Recibido', 'Enviado'], $solicitud['format']['properties']['tipo_movimiento']['enum']);
        $this->assertSame(['2026-04-25'], $solicitud['format']['properties']['fecha_documento']['enum']);
        $this->assertFalse($motor->esConvenio("[Página 1]\nOFICIO N° ABC-2027\nSe adjunta el convenio de cooperación."));
    }

    public function test_fecha_del_convenio_se_normaliza_desde_la_suscripcion_sin_usar_fecha_actual(): void
    {
        $motor = app(ClasificadorLocal::class);
        $texto = str_replace('dos mil veinte y seis', 'dos mil treinta y tres', $this->textoConvenio());
        $this->assertSame(['2033-04-25'], $motor->esquema($texto)['properties']['fecha_documento']['enum']);
        $texto = str_replace('25 días', '31 días', $texto);
        $this->assertArrayNotHasKey('enum', $motor->esquema($texto)['properties']['fecha_documento']);
    }

    public function test_convenio_usa_una_sola_consulta_y_conserva_respuesta_y_tiempo(): void
    {
        $motor = app(ClasificadorLocal::class);
        $solicitud = $motor->solicitud($this->textoConvenio(), config('clasificacion.modelo'));
        $valores = array_merge($this->valores(), ['comision' => 'Económico-Productiva', 'tipo_movimiento' => 'Recibido',
            'fecha_documento' => '2026-04-25', 'comunidad' => null, 'tipo_documental' => 'Oficio', 'numero_documento' => null,
            'remitente' => null, 'destinatario' => null]);
        $original = ['done' => true, 'message' => ['content' => json_encode($valores)]];
        Http::fakeSequence()->push($original);
        $respuesta = $motor->consultar($solicitud);
        $this->assertSame($valores, $motor->validar($respuesta, $solicitud['format']));
        $this->assertSame(['convenio'], array_column($respuesta['etapas'], 'fase'));
        $this->assertSame($original, $respuesta['etapas'][0]['respuesta']);
        $this->assertSame(config('clasificacion.modelo_decision'), $respuesta['etapas'][0]['solicitud']['model']);
        $this->assertCount(1, $respuesta['tiempos_ia']['consultas']);
        Http::assertSentCount(1);
    }

    public function test_no_inicia_otra_revision_si_no_queda_presupuesto_para_completar_el_flujo(): void
    {
        config(['clasificacion.timeout' => 45]);
        $motor = app(ClasificadorLocal::class);
        $solicitud = $motor->solicitud(file_get_contents(base_path('tests/Fixtures/ambiente-taller.txt')), config('clasificacion.modelo'));
        $valores = array_merge($this->valores(), ['comunidad' => null]);
        $valores['destinatario'] = $solicitud['format']['properties']['destinatario']['enum'][0];
        Http::fakeSequence()->push(['done' => true, 'message' => ['content' => json_encode($valores)]])
            ->push(['done' => true, 'done_reason' => 'length', 'message' => ['content' => '{']]);
        $respuesta = $motor->consultar($solicitud);
        $this->assertFalse($respuesta['done']);
        $this->assertSame('revision_documental', $respuesta['fallo']['fase']);
        $this->assertStringContainsString('No quedó tiempo suficiente', $respuesta['error_composicion']);
        $this->assertStringContainsString('Causa:', $respuesta['error_composicion']);
        Http::assertSentCount(2);
    }

    public function test_timeout_de_reparacion_conserva_la_causa_de_validacion_original(): void
    {
        $motor = app(ClasificadorLocal::class);
        $solicitud = $motor->solicitud(file_get_contents(base_path('tests/Fixtures/ambiente-taller.txt')), config('clasificacion.modelo'));
        $valores = array_merge($this->valores(), ['comunidad' => null]);
        $valores['destinatario'] = $solicitud['format']['properties']['destinatario']['enum'][0];
        $llamadas = 0;
        Http::fake(function () use (&$llamadas, $valores) {
            $llamadas++;
            if ($llamadas === 1) return Http::response(['done' => true, 'message' => ['content' => json_encode($valores)]]);
            if ($llamadas === 2) return Http::response(['done' => true, 'done_reason' => 'length', 'message' => ['content' => '{']]);
            throw new \Illuminate\Http\Client\ConnectionException('cURL error 28: Operation timed out');
        });
        $respuesta = $motor->consultar($solicitud);
        $this->assertSame('reparacion_documental', $respuesta['fallo']['fase']);
        $this->assertSame('limite_tiempo', $respuesta['fallo']['tipo']);
        $this->assertStringContainsString('no se completó', $respuesta['etapas'][2]['error_previo']);
        $this->assertNull($respuesta['etapas'][2]['respuesta']);
    }

    private function revisionTaller(): array
    {
        $metadatos = array_merge($this->valores(), [
            'comision' => 'Ambiente', 'fecha_documento' => '2026-05-05', 'comunidad' => null, 'tipo_documental' => 'Oficio', 'numero_documento' => null,
            'remitente' => 'Gobierno Autónomo Descentralizado Provincial de Imbabura',
            'destinatario' => 'Ing. Erika Cristina Bolaños Escudero Presidenta Gobierno Autónomo Descentralizado Parroquial Rural de Imantag',
            'resumen' => 'El GAD Provincial de Imbabura y CONDESAN invitan al taller del 13 de mayo de 2026, de 9h00 a 15h30, en Ibarra. Se sugiere una persona delegada para dar seguimiento al proceso.',
        ]);

        $motor = app(ClasificadorLocal::class);
        $pasajes = $motor->pasajesRevisionDocumental($motor->solicitud(file_get_contents(base_path('tests/Fixtures/ambiente-taller.txt')), config('clasificacion.modelo')));
        $id = fn ($texto) => array_key_first(array_filter($pasajes, fn ($pasaje) => str_contains($pasaje, $texto)));

        return ['done' => true, 'message' => ['content' => json_encode(array_merge($metadatos, [
            'emisor_tipo' => 'externo', 'destinatario_tipo' => 'gad_imantag',
            'evidencia_remitente_id' => $id('Gobierno Autónomo Descentralizado Provincial de Imbabura'),
            'evidencia_destinatario_id' => $id('Ing. Erika Cristina Bolaños Escudero'),
            'evidencia_tipo_documental_id' => $id('Ing. Erika Cristina Bolaños Escudero'),
            'evidencia_numero_documento_id' => null,
        ]), JSON_UNESCAPED_UNICODE)]];
    }

    public function test_tipo_fijo_oficio_no_exige_evidencia_pero_actores_y_numero_si(): void
    {
        $motor = app(ClasificadorLocal::class);
        $solicitud = $motor->solicitud(file_get_contents(base_path('tests/Fixtures/ambiente-taller.txt')), config('clasificacion.modelo'));
        $revision = json_decode($this->revisionTaller()['message']['content'], true);
        unset($revision['evidencia_tipo_documental_id']);
        $respuesta = fn (array $datos) => ['done' => true, 'message' => ['content' => json_encode($datos)]];
        $this->assertArrayNotHasKey('evidencia_tipo_documental_id', $motor->solicitudRevisionDocumental($solicitud, [])['format']['properties']);
        $this->assertSame('Oficio', $motor->validarRevisionDocumental($respuesta($revision), $solicitud)['tipo_documental']);
        $revision['evidencia_tipo_documental_id'] = null; // Ejecución antigua que produjo el fallo real.
        $this->assertSame('Oficio', $motor->validarRevisionDocumental($respuesta($revision), $solicitud)['tipo_documental']);
        foreach (['evidencia_remitente_id', 'evidencia_destinatario_id'] as $campo) {
            try {
                $motor->validarRevisionDocumental($respuesta(array_merge($revision, [$campo => null])), $solicitud);
                $this->fail('La política del tipo no elimina los controles de actores.');
            } catch (\RuntimeException $error) {
                $this->assertStringContainsString('evidencia', $error->getMessage());
            }
        }
    }

    private function contenidoTaller(): array
    {
        $revision = json_decode($this->revisionTaller()['message']['content'], true);

        return ['done' => true, 'message' => ['content' => json_encode(array_intersect_key($revision, array_flip(['comision', 'resumen'])))]];
    }

    public function test_etapa_semantica_recibe_fuente_y_actores_sin_comision_o_resumen_previos(): void
    {
        $motor = app(ClasificadorLocal::class);
        $solicitud = $motor->solicitud(file_get_contents(base_path('tests/Fixtures/ambiente-taller.txt')), config('clasificacion.modelo'));
        $valores = array_merge($this->valores(), ['comision' => 'Sociocultura', 'resumen' => 'Predicción anterior inventada']);
        $peticion = $motor->solicitudContenidoDocumental($solicitud, $valores);
        $this->assertSame(['resumen'], array_keys($peticion['format']['properties']));
        $this->assertStringNotContainsString('Sociocultura', $peticion['messages'][1]['content']);
        $this->assertStringNotContainsString('Predicción anterior inventada', $peticion['messages'][1]['content']);
        $this->assertStringContainsString('CONDESAN', $peticion['messages'][1]['content']);
        $this->assertStringContainsString('15h30', $peticion['messages'][1]['content']);
    }

    public function test_resumen_no_puede_sobrescribir_comision_ni_actores(): void
    {
        $motor = app(ClasificadorLocal::class);
        $valores = array_merge($this->valores(), ['comision' => 'Económico-Productiva']);
        $respuesta = ['done' => true, 'message' => ['content' => json_encode([
            'resumen' => 'La reunión revisará los avances del proyecto.',
            'comision' => 'Sociocultura', 'remitente' => 'Actor inventado',
        ])]];
        $salida = $motor->validarContenidoDocumental($respuesta, $valores);
        $this->assertSame('Económico-Productiva', $salida['comision']);
        $this->assertSame($valores['remitente'], $salida['remitente']);
        $this->assertSame('La reunión revisará los avances del proyecto.', $salida['resumen']);
    }

    public function test_fallo_semantico_no_publica_solo_la_identidad_verificada(): void
    {
        $motor = app(ClasificadorLocal::class);
        $solicitud = $motor->solicitud(file_get_contents(base_path('tests/Fixtures/ambiente-taller.txt')), config('clasificacion.modelo'));
        $valores = array_merge($this->valores(), ['comunidad' => null]);
        $valores['destinatario'] = $solicitud['format']['properties']['destinatario']['enum'][0];
        Http::fakeSequence()->push(['done' => true, 'message' => ['content' => json_encode($valores)]])
            ->push($this->revisionTaller())->push(['done' => true, 'done_reason' => 'length', 'message' => ['content' => '{']]);
        $respuesta = $motor->consultar($solicitud);
        $this->assertFalse($respuesta['done']);
        $this->assertSame('contenido_documental', $respuesta['fallo']['fase']);
        $this->assertCount(3, $respuesta['etapas']);
    }

    public function test_invitacion_se_revisa_con_citas_y_corrige_prediccion_sin_referencia_humana(): void
    {
        $motor = app(ClasificadorLocal::class);
        $texto = file_get_contents(base_path('tests/Fixtures/ambiente-taller.txt'));
        $solicitud = $motor->solicitud($texto, config('clasificacion.modelo'));
        $fragmentos = $motor->fragmentosDecision($solicitud);
        $id = null;
        foreach ($fragmentos as $clave => $cita) {
            $this->assertLessThanOrEqual(400, mb_strlen($cita));
            $this->assertStringContainsString($cita, $texto);
            if (str_contains($cita, 'invitarle al taller')) $id = $clave;
        }
        $this->assertNotNull($id);
        $valores = array_merge($this->valores(), ['comunidad' => null, 'numero_documento' => 'N° 123456', 'tipo_movimiento' => 'Enviado']);
        $valores['destinatario'] = $solicitud['format']['properties']['destinatario']['enum'][0] ?? $valores['destinatario'];
        $peticion = $motor->solicitudDecision($solicitud, $valores);
        $this->assertArrayNotHasKey('evidencia', $peticion['format']['properties']);
        $this->assertContains($id, $peticion['format']['properties']['evidencia_id']['enum']);
        $original = $this->revisionTaller();
        Http::fakeSequence()->push(['done' => true, 'message' => ['content' => json_encode($valores)]])->push($original)->push($this->contenidoTaller())->push($this->contenidoTaller());
        $respuesta = $motor->consultar($solicitud);
        $salida = $motor->validar($respuesta, $solicitud['format']);
        $this->assertSame('Ambiente', $salida['comision']);
        $this->assertSame('Recibido', $salida['tipo_movimiento']);
        $this->assertSame($original, $respuesta['etapas'][1]['respuesta']);
        $this->assertSame('Oficio', $salida['tipo_documental']);
        $this->assertSame('2026-05-05', $salida['fecha_documento']);
        $this->assertNull($salida['numero_documento']);
        $this->assertSame('revision_documental', $respuesta['etapas'][1]['fase']);
        $this->assertStringContainsString('CONDESAN', $salida['resumen']);
        $this->assertStringContainsString('15h30', $salida['resumen']);
        $this->assertStringNotContainsString('123456', $respuesta['etapas'][1]['solicitud']['messages'][0]['content']);
        $this->assertStringNotContainsString('123456', $respuesta['etapas'][1]['solicitud']['messages'][1]['content']);
        $this->assertStringNotContainsString('prediccion_no_verificada', $respuesta['etapas'][1]['solicitud']['messages'][1]['content']);
        $this->assertSame([null], $respuesta['etapas'][1]['solicitud']['format']['properties']['numero_documento']['enum']);
        $this->assertSame(array_keys(config('clasificacion.campos')), array_keys($salida));
        Http::assertSentCount(4);
    }

    public function test_revision_rechaza_numero_y_cita_inventados_aunque_el_json_sea_valido(): void
    {
        $motor = app(ClasificadorLocal::class);
        $solicitud = $motor->solicitud(file_get_contents(base_path('tests/Fixtures/ambiente-taller.txt')), config('clasificacion.modelo'));
        $respuesta = $this->revisionTaller();
        $revision = json_decode($respuesta['message']['content'], true);
        $revision['numero_documento'] = '123456';
        $revision['evidencia_numero_documento_id'] = 99999;
        $respuesta['message']['content'] = json_encode($revision);
        $this->expectException(\RuntimeException::class);
        $motor->validarRevisionDocumental($respuesta, $solicitud);
    }

    public function test_pasajes_preservan_lineas_y_validan_nombre_normalizado(): void
    {
        $motor = app(ClasificadorLocal::class);
        $solicitud = $motor->solicitud(file_get_contents(base_path('tests/Fixtures/ambiente-taller.txt')), config('clasificacion.modelo'));
        $respuesta = $this->revisionTaller();
        $pasajes = $motor->pasajesRevisionDocumental($solicitud);
        $this->assertStringContainsString("Escudero\nPresidenta", implode("\n\n", $pasajes));
        $this->assertSame('Recibido', $motor->validarRevisionDocumental($respuesta, $solicitud)['tipo_movimiento']);
    }

    public function test_revision_rechaza_identificador_de_evidencia_inexistente(): void
    {
        $motor = app(ClasificadorLocal::class);
        $solicitud = $motor->solicitud(file_get_contents(base_path('tests/Fixtures/ambiente-taller.txt')), config('clasificacion.modelo'));
        $respuesta = $this->revisionTaller();
        $revision = json_decode($respuesta['message']['content'], true);
        $revision['evidencia_remitente_id'] = 99999;
        $respuesta['message']['content'] = json_encode($revision);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('no identifica un pasaje');
        $motor->validarRevisionDocumental($respuesta, $solicitud);
    }

    public function test_evaluador_conserva_diagnostico_de_una_respuesta_fallida(): void
    {
        Http::fakeSequence()->push(['done' => false, 'message' => ['content' => '{']]);
        $archivo = tempnam(sys_get_temp_dir(), 'clasificacion-diagnostico-');
        try {
            $this->artisan('clasificacion:probar', [
                'archivo' => base_path('tests/Fixtures/ambiente-taller.txt'), '--salida' => $archivo,
            ])->assertFailed();
            $diagnostico = json_decode(file_get_contents($archivo), true, 512, JSON_THROW_ON_ERROR);
            $this->assertNull($diagnostico['metadatos']);
            $this->assertNotEmpty($diagnostico['error']);
            $this->assertFalse($diagnostico['respuesta']['done']);
            $this->assertSame('extraccion', $diagnostico['respuesta']['fallo']['fase']);
        } finally {
            unlink($archivo);
        }
    }

    public function test_revision_deriva_movimiento_de_roles_y_no_de_otra_prediccion(): void
    {
        $motor = app(ClasificadorLocal::class);
        $solicitud = $motor->solicitud(file_get_contents(base_path('tests/Fixtures/ambiente-taller.txt')), config('clasificacion.modelo'));
        $respuesta = $this->revisionTaller();
        $revision = json_decode($respuesta['message']['content'], true);
        $revision['tipo_movimiento'] = 'Enviado';
        $respuesta['message']['content'] = json_encode($revision);
        $this->assertSame('Recibido', $motor->validarRevisionDocumental($respuesta, $solicitud)['tipo_movimiento']);
        $this->assertArrayNotHasKey('tipo_movimiento', $motor->solicitudRevisionDocumental($solicitud, [])['format']['properties']);
        $this->assertSame('Enviado', $motor->movimientoDesdeRoles('gad_imantag', 'externo'));
        $this->assertNull($motor->movimientoDesdeRoles(null, 'externo'));
    }

    public function test_oficio_numerado_que_invita_conserva_tipo_formal_y_roles_confundidos_activan_revision(): void
    {
        $motor = app(ClasificadorLocal::class);
        $texto = "OFICIO CIRCULAR N° ABC-2027\n\nInvitamos a participar en la feria.";
        $solicitud = $motor->solicitud($texto, config('clasificacion.modelo'));
        $this->assertFalse($motor->requiereRevisionDocumental($solicitud, $this->valores()));
        $this->assertSame(['Oficio'], $solicitud['format']['properties']['tipo_documental']['enum']);
        $confundidos = array_merge($this->valores(), ['remitente' => 'Autoridad externa', 'destinatario' => 'Autoridad externa Presidenta']);
        $this->assertTrue($motor->requiereRevisionDocumental($solicitud, $confundidos));
        $this->assertSame(['Oficio'], $motor->solicitudRevisionDocumental($solicitud, $confundidos)['format']['properties']['tipo_documental']['enum']);
    }

    public function test_candidatos_de_actores_proceden_de_firma_y_destino_de_otro_documento(): void
    {
        $motor = app(ClasificadorLocal::class);
        $texto = "Puerto Azul, 4 de abril de 2027\n\nSeñora Ana Pérez\nPresidenta del Gobierno Autónomo Descentralizado Parroquial Rural de Imantag\nPresente\n\nInvitamos a participar en una jornada.\n\nAtentamente,\nGobierno Autónomo Descentralizado Provincial de Sierra Verde";
        $solicitud = $motor->solicitud($texto, config('clasificacion.modelo'));
        $propiedades = $motor->solicitudRevisionDocumental($solicitud, [])['format']['properties'];
        $this->assertSame(['Gobierno Autónomo Descentralizado Provincial de Sierra Verde'], $propiedades['remitente']['enum']);
        $this->assertSame(['externo'], $propiedades['emisor_tipo']['enum']);
        $this->assertSame(['gad_imantag'], $propiedades['destinatario_tipo']['enum']);
        $this->assertCount(1, $propiedades['evidencia_remitente_id']['enum']);
        $incierta = $motor->solicitudRevisionDocumental($motor->solicitud('Invitamos a una jornada sin firmante identificado.', config('clasificacion.modelo')), []);
        $this->assertArrayNotHasKey('enum', $incierta['format']['properties']['remitente']);
        $this->assertSame(['gad_imantag', 'externo', null], $incierta['format']['properties']['emisor_tipo']['enum']);
    }

    public function test_revision_incompleta_no_publica_la_prediccion_erronea_como_exito(): void
    {
        $motor = app(ClasificadorLocal::class);
        $solicitud = $motor->solicitud(file_get_contents(base_path('tests/Fixtures/ambiente-taller.txt')), config('clasificacion.modelo'));
        $valores = array_merge($this->valores(), ['comunidad' => null]);
        $valores['destinatario'] = $solicitud['format']['properties']['destinatario']['enum'][0];
        Http::fakeSequence()->push(['done' => true, 'message' => ['content' => json_encode($valores)]])
            ->push(['done' => true, 'done_reason' => 'length', 'message' => ['content' => '{']])
            ->push(['done' => true, 'done_reason' => 'length', 'message' => ['content' => '{']]);
        $respuesta = $motor->consultar($solicitud);
        $this->assertFalse($respuesta['done']);
        $this->assertSame('reparacion_documental', $respuesta['fallo']['fase']);
        $this->assertSame('limite_tokens', $respuesta['fallo']['tipo']);
        $this->assertCount(3, $respuesta['etapas']);
        Http::assertSentCount(3);
    }

    public function test_ia_repara_una_evidencia_invalida_con_feedback_sin_recibir_la_referencia(): void
    {
        $motor = app(ClasificadorLocal::class);
        $solicitud = $motor->solicitud(file_get_contents(base_path('tests/Fixtures/ambiente-taller.txt')), config('clasificacion.modelo'));
        $valores = array_merge($this->valores(), ['comunidad' => null]);
        $valores['destinatario'] = $solicitud['format']['properties']['destinatario']['enum'][0];
        $invalida = $this->revisionTaller();
        $revision = json_decode($invalida['message']['content'], true);
        $revision['evidencia_remitente_id'] = 99999;
        $invalida['message']['content'] = json_encode($revision);
        Http::fakeSequence()->push(['done' => true, 'message' => ['content' => json_encode($valores)]])
            ->push($invalida)->push($this->revisionTaller())->push($this->contenidoTaller())->push($this->contenidoTaller());
        $respuesta = $motor->consultar($solicitud);
        $this->assertSame('Recibido', $motor->validar($respuesta)['tipo_movimiento']);
        $this->assertSame('reparacion_documental', $respuesta['etapas'][2]['fase']);
        $this->assertSame($invalida, $respuesta['etapas'][1]['respuesta']);
        $this->assertStringContainsString('no identifica un pasaje', $respuesta['etapas'][2]['solicitud']['messages'][1]['content']);
        $this->assertStringNotContainsString('prediccion_no_verificada', $respuesta['etapas'][2]['solicitud']['messages'][1]['content']);
        Http::assertSentCount(5);
    }

    public static function fallosDecision(): array
    {
        return [
            'tokens agotados' => [['done' => true, 'done_reason' => 'length', 'message' => ['content' => '{"evidencia_id":']], 'limite_tokens'],
            'identificador inexistente' => [['done' => true, 'message' => ['content' => '{"peticion_material_id":null,"emisor_tipo":null,"destinatario_tipo":null,"evidencia_id":99999,"comision":"Bienes","tipo_movimiento":"Recibido"}']], 'respuesta_invalida'],
            'json inválido' => [['done' => true, 'message' => ['content' => '{malformado']], 'json_invalido'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('fallosDecision')]
    public function test_fallo_de_decision_conserva_respuesta_y_explica_la_causa(array $original, string $tipo): void
    {
        $motor = app(ClasificadorLocal::class);
        $solicitud = $motor->solicitud('Perafán solicita maquinaria para rehabilitar la vía.', config('clasificacion.modelo'));
        Http::fakeSequence()->push(['done' => true, 'message' => ['content' => json_encode($this->valores())]])->push($original);
        $respuesta = $motor->consultar($solicitud);
        $this->assertFalse($respuesta['done']);
        $this->assertSame(['fase' => 'decision', 'tipo' => $tipo], $respuesta['fallo']);
        $this->assertSame($original, $respuesta['etapas'][1]['respuesta']);
        $this->assertStringContainsString('Etapa decision', $respuesta['error_composicion']);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage($tipo);
        $motor->validar($respuesta);
    }

    public function test_timeout_registra_etapa_sin_perder_la_extraccion_previa(): void
    {
        $motor = app(ClasificadorLocal::class);
        $contador = 0;
        Http::fake(function () use (&$contador) {
            if (++$contador === 1) return Http::response(['done' => true, 'message' => ['content' => json_encode($this->valores())]]);
            throw new \Illuminate\Http\Client\ConnectionException('cURL error 28: Operation timed out');
        });
        $respuesta = $motor->consultar($motor->solicitud('Perafán solicita maquinaria para rehabilitar la vía.', config('clasificacion.modelo')));
        $this->assertSame(['fase' => 'decision', 'tipo' => 'limite_tiempo'], $respuesta['fallo']);
        $this->assertTrue($respuesta['etapas'][0]['respuesta']['done']);
        $this->assertNull($respuesta['etapas'][1]['respuesta']);
    }

    public function test_job_de_revision_de_comunidad_conserva_ocr_y_otros_metadatos(): void
    {
        $doc = $this->documento();
        $doc->extracciones()->update(['texto_extraido' => 'Feria de Salud y Nutrición Imantag.']);
        $anteriores = array_merge($this->valores(), ['comunidad' => null]);
        $this->ejecutar($doc, ['done' => true, 'message' => ['content' => json_encode($anteriores)]]);
        $ocr = $doc->extracciones()->first()->toArray();
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fakeSequence()->push(['done' => true, 'message' => ['content' => json_encode(['evidencia_id' => 1, 'comunidad' => 'Casco Parroquial'])]]);
        DB::transaction(fn () => app(\App\Services\ColaClasificacion::class)->encolar($doc, false, true));
        $run = DB::table('ejecuciones_clasificacion')->where('documento_id', $doc->id)->where('estado', 'en_cola')->first();
        (new ClasificarDocumento($doc->id, $run->id, false, true))->handle(app(ClasificadorLocal::class));
        $actual = DB::table('ejecuciones_clasificacion')->where('id', $run->id)->first();
        $this->assertSame('completado', $actual->estado, $actual->error ?? '');
        $datos = app(MetadatosDocumentales::class)->exportar($doc);
        $this->assertSame(array_merge($anteriores, ['comunidad' => 'Casco Parroquial']), $datos['evaluacion']['automaticos']);
        $this->assertSame('solo_comunidad', $datos['evaluacion']['diagnostico']['alcance']);
        $this->assertSame($ocr, $doc->extracciones()->first()->toArray());
        Http::assertSentCount(1);
    }

    public function test_revision_ia_solo_movimiento_conserva_los_otros_campos(): void
    {
        $doc = $this->documento();
        $anteriores = array_merge($this->valores(), ['tipo_movimiento' => 'Enviado']);
        $this->ejecutar($doc, ['done' => true, 'message' => ['content' => json_encode($anteriores)]]);
        $ocr = $doc->extracciones()->first()->toArray();
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(['done' => true, 'message' => ['content' => json_encode([
            'peticion_material_id' => null, 'emisor_tipo' => 'externo', 'destinatario_tipo' => 'gad_imantag', 'evidencia_id' => 1,
            'comision' => 'Ambiente', 'tipo_movimiento' => 'Recibido',
        ])]])]);
        DB::transaction(fn () => app(\App\Services\ColaClasificacion::class)->encolar($doc, true));
        $run = DB::table('ejecuciones_clasificacion')->where('documento_id', $doc->id)->where('estado', 'en_cola')->first();
        (new ClasificarDocumento($doc->id, $run->id, true))->handle(app(ClasificadorLocal::class));
        $actual = DB::table('ejecuciones_clasificacion')->where('id', $run->id)->first();
        $this->assertSame('completado', $actual->estado, $actual->error ?? '');
        $datos = app(MetadatosDocumentales::class)->exportar($doc);
        $this->assertSame(array_merge($anteriores, ['tipo_movimiento' => 'Recibido']), $datos['evaluacion']['automaticos']);
        $this->assertSame('solo_movimiento', $datos['evaluacion']['diagnostico']['alcance']);
        $this->assertSame($ocr, $doc->extracciones()->first()->toArray());
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r['model'] === config('clasificacion.modelo_decision'));
    }

    public function test_movimiento_se_deriva_de_roles_tambien_en_flujo_anterior_y_conserva_respuesta_original(): void
    {
        Http::fake(['*' => Http::response(['done' => true, 'message' => ['content' => json_encode([
            'peticion_material_id' => null, 'emisor_tipo' => 'externo', 'destinatario_tipo' => 'gad_imantag', 'evidencia_id' => 1,
            'comision' => 'Ambiente', 'tipo_movimiento' => 'Enviado',
        ])]])]);
        $motor = app(ClasificadorLocal::class);
        $respuesta = $motor->consultar($motor->solicitud('Perafán solicita maquinaria para rehabilitar la vía.', config('clasificacion.modelo')), $this->valores());
        $this->assertTrue($respuesta['done']);
        $this->assertSame('Recibido', $motor->validar($respuesta)['tipo_movimiento']);
        $original = json_decode($respuesta['etapas'][1]['respuesta']['message']['content'], true);
        $this->assertSame('Enviado', $original['tipo_movimiento']);
    }

    public function test_delegacion_con_fecha_y_numero_en_misma_linea_conserva_tareas_del_cuerpo_y_nota(): void
    {
        $texto = file_get_contents(base_path('tests/Fixtures/delegacion-incendios.txt'));
        $motor = app(ClasificadorLocal::class);
        $solicitud = $motor->solicitud("[Página 1]\n".$texto, config('clasificacion.modelo'));
        $this->assertSame(['Oficio'], $solicitud['format']['properties']['tipo_documental']['enum']);
        $this->assertSame(['011-GADPRI-CA-2025'], $solicitud['format']['properties']['numero_documento']['enum']);
        $this->assertStringContainsString('15 de agosto de 2025', $motor->pistasEncabezado($texto));
        $resumen = $motor->solicitudResumen($solicitud, []);
        foreach (['delegar a usted', 'perifoneo', 'elabore el informe', 'levantar toda la información', 'PRESIDENTA GAD PARROQUIAL'] as $tarea) {
            $this->assertStringContainsString($tarea, $resumen['messages'][1]['content']);
        }
        $temporal = $motor->solicitudTemporal($solicitud, ['fecha_documento' => '2025-08-15']);
        $this->assertSame([null], $temporal['format']['properties']['hora_inicio_actividad']['enum']);
        $this->assertSame([null], $temporal['format']['properties']['hora_ingreso_preparacion']['enum']);
        $this->assertStringNotContainsString('ROLES EXTRAÍDOS', $resumen['messages'][1]['content']);
        $this->assertStringNotContainsString('DATOS TEMPORALES EXTRAÍDOS', $resumen['messages'][1]['content']);
        $this->assertStringNotContainsString('Imantag, 15 de agosto de 2025', $resumen['messages'][1]['content']);
    }

    public function test_reintento_reutiliza_solo_solicitudes_identicas_y_conserva_procedencia(): void
    {
        $motor = app(ClasificadorLocal::class);
        $solicitud = $motor->solicitud('Perafán solicita maquinaria para rehabilitar la vía.', config('clasificacion.modelo'));
        $inicial = ['done' => true, 'message' => ['content' => json_encode($this->valores())]];
        $decision = ['done' => true, 'message' => ['content' => json_encode(['peticion_material_id' => null, 'emisor_tipo' => 'externo', 'destinatario_tipo' => 'gad_imantag', 'evidencia_id' => 1, 'comision' => 'Vialidad', 'tipo_movimiento' => 'Recibido'])]];
        Http::fakeSequence()->push($inicial)->push($decision);
        $primera = $motor->consultar($solicitud);
        $previas = $primera['etapas'];
        foreach ($previas as &$etapa) $etapa['ejecucion_origen'] = 'anterior';
        unset($etapa);
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        $reintento = $motor->consultar($solicitud, null, $previas);
        $this->assertSame($this->valores(), $motor->validar($reintento, $solicitud['format']));
        $this->assertSame('anterior', $reintento['etapas'][0]['reutilizada_de']);
        $this->assertSame('anterior', $reintento['etapas'][1]['reutilizada_de']);
        $this->assertSame($inicial, $reintento['etapas'][0]['respuesta']);
        Http::assertNothingSent();
        Http::fakeSequence()->push($inicial)->push($decision);
        $otra = $motor->consultar($motor->solicitud('Perafán solicita maquinaria para rehabilitar otra vía.', config('clasificacion.modelo')), null, $previas);
        $this->assertArrayNotHasKey('reutilizada_de', $otra['etapas'][0]);
        $this->assertArrayNotHasKey('reutilizada_de', $otra['etapas'][1]);
        Http::assertSentCount(2);
    }

    public function test_reintento_no_reutiliza_la_etapa_que_fallo_la_validacion(): void
    {
        $doc = $this->documento();
        $invalidos = array_merge($this->valores(), ['comision' => 'Inventada']);
        $this->ejecutar($doc, ['done' => true, 'message' => ['content' => json_encode($invalidos)]]);
        $this->assertDatabaseHas('ejecuciones_clasificacion', ['estado' => 'error']);
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        $this->ejecutar($doc, ['done' => true, 'message' => ['content' => json_encode($this->valores())]]);
        $this->assertSame($this->valores(), app(MetadatosDocumentales::class)->exportar($doc)['evaluacion']['automaticos']);
        $this->assertDatabaseHas('ejecuciones_clasificacion', ['estado' => 'completado']);
        Http::assertSentCount(2);
    }
}
