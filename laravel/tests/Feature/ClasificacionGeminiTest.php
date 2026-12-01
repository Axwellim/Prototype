<?php

namespace Tests\Feature;

use App\Jobs\ClasificarDocumento;
use App\Models\DocumentoPrueba;
use App\Models\User;
use App\Services\AjustesProcesamiento;
use App\Services\ClasificadorGemini;
use App\Services\ClasificadorLocal;
use App\Services\ColaClasificacion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class ClasificacionGeminiTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'clave_ficticia_solo_para_pruebas_123456789';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function valores(): array
    {
        return ['comision' => 'Vialidad', 'tipo_movimiento' => 'Recibido', 'fecha_documento' => '2026-05-14',
            'comunidad' => 'Perafán', 'tipo_documental' => 'Oficio', 'numero_documento' => null,
            'asunto' => 'Rehabilitación vial', 'resumen' => 'La comunidad solicita maquinaria para rehabilitar la vía.',
            'remitente' => 'Comunidad de Perafán', 'destinatario' => 'GAD Imantag'];
    }

    private function solicitud(): array
    {
        app(AjustesProcesamiento::class)->guardarProveedor('gemini', 'gemini-2.5-flash', self::KEY);
        return app(ClasificadorLocal::class)->solicitud('Perafán solicita maquinaria para rehabilitar la vía.', 'gemini:gemini-2.5-flash');
    }

    private function respuesta(array $valores): array
    {
        return ['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => json_encode($valores)]]]]],
            'usageMetadata' => ['promptTokenCount' => 8000, 'candidatesTokenCount' => 200, 'totalTokenCount' => 8200]];
    }

    public function test_debug_guarda_clave_cifrada_sin_mostrarla_y_conserva_la_clave_al_guardar_en_blanco(): void
    {
        $this->actingAs(User::factory()->create());
        $this->post('/debug/procesamiento', ['metadatos_ia' => 1, 'proveedor_ia' => 'gemini', 'modelo_gemini' => 'gemini-2.5-flash', 'gemini_api_key' => self::KEY])->assertRedirect();
        $ajustes = new AjustesProcesamiento;
        $this->assertSame('gemini:gemini-2.5-flash', $ajustes->modeloIa());
        $this->assertSame(self::KEY, $ajustes->claveGemini());
        $this->assertStringNotContainsString(self::KEY, DB::table('ajustes_procesamiento')->where('clave', 'clave_gemini')->value('valor'));
        $this->get(route('configuracion.ia'))->assertOk()->assertSee('Gemini · Nube')->assertSee('Guardada')->assertDontSee(self::KEY);
        $this->post('/debug/procesamiento', ['metadatos_ia' => 1, 'proveedor_ia' => 'local', 'gemini_api_key' => ''])->assertRedirect();
        $this->assertSame(self::KEY, $ajustes->claveGemini());
        $this->assertSame(config('clasificacion.modelo'), $ajustes->modeloIa());
        Http::assertNothingSent();
    }

    public function test_no_permite_activar_gemini_sin_clave_y_no_guarda_la_clave_en_la_sesion_de_errores(): void
    {
        $this->actingAs(User::factory()->create());
        $this->postJson('/debug/procesamiento', ['metadatos_ia' => 1, 'proveedor_ia' => 'gemini'])->assertUnprocessable();
        $this->assertSame('local', app(AjustesProcesamiento::class)->proveedor());
        $this->post('/debug/procesamiento', ['metadatos_ia' => 1, 'proveedor_ia' => 'invalido', 'gemini_api_key' => self::KEY])->assertSessionHasErrors('proveedor_ia');
        $this->assertNull(session()->getOldInput('gemini_api_key'));
        $this->postJson('/debug/procesamiento', ['metadatos_ia' => 1, 'proveedor_ia' => 'gemini', 'modelo_gemini' => 'modelo-de-pago', 'gemini_api_key' => self::KEY])->assertUnprocessable();
    }

    public function test_acepta_formatos_con_punto_y_anteriores_sin_exponer_la_clave(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['AQ.ejemplo_ficticio_1234567890-abcdefgh', 'AIzaEjemploFicticio_1234567890abcdefgh'] as $clave) {
            $this->post('/debug/procesamiento', ['metadatos_ia' => 1, 'proveedor_ia' => 'gemini', 'gemini_api_key' => $clave])
                ->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame($clave, app(AjustesProcesamiento::class)->claveGemini());
            $this->get(route('configuracion.ia'))->assertOk()->assertDontSee($clave);
        }
        Http::assertNothingSent();
    }

    public function test_clave_con_espacios_o_saltos_de_linea_muestra_error_claro_sin_guardar_ni_rellenar_el_secreto(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['AQ.ejemplo ficticio_1234567890', "AQ.ejemplo_ficticio\n1234567890"] as $clave) {
            $this->post('/debug/procesamiento', ['metadatos_ia' => 1, 'proveedor_ia' => 'gemini', 'gemini_api_key' => $clave])
                ->assertSessionHasErrors(['gemini_api_key' => 'La clave contiene espacios o caracteres no admitidos. Copia únicamente la clave de acceso.']);
            $this->assertNull(session()->getOldInput('gemini_api_key'));
            $this->assertFalse(app(AjustesProcesamiento::class)->tieneClaveGemini());
        }
        Http::assertNothingSent();
    }

    public function test_envia_solo_texto_esquema_y_reglas_a_google_y_valida_el_json_sin_limite_local_de_tokens(): void
    {
        $solicitud = $this->solicitud();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->respuesta($this->valores()))]);
        $respuesta = app(ClasificadorGemini::class)->consultar($solicitud);
        $this->assertSame($this->valores(), app(ClasificadorLocal::class)->validar($respuesta, $solicitud['format']));
        $this->assertSame(8200, $respuesta['uso_tokens']['totalTokenCount']);
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r->hasHeader('x-goog-api-key', self::KEY)
            && ! str_contains($r->url(), self::KEY) && str_starts_with($r->url(), 'https://generativelanguage.googleapis.com/')
            && str_contains($r['systemInstruction']['parts'][0]['text'], app(\App\Services\TiposDocumentales::class)->regla())
            && str_contains($r['contents'][0]['parts'][0]['text'], 'Perafán solicita maquinaria')
            && $r['generationConfig']['responseJsonSchema'] === $solicitud['format']
            && ! isset($r['tools']) && ! isset($r['contents'][0]['parts'][0]['inlineData']));
    }

    public function test_saturacion_temporal_se_reintenta_con_espera_antes_de_fallar(): void
    {
        $solicitud = $this->solicitud();\Illuminate\Support\Sleep::fake();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()->push(['error' => []], 503)->push(['error' => []], 503)
            ->push($this->respuesta($this->valores()))]);
        $respuesta = app(ClasificadorGemini::class)->consultar($solicitud);
        $this->assertSame('Vialidad', json_decode($respuesta['message']['content'], true)['comision']);
        Http::assertSentCount(3);
        \Illuminate\Support\Sleep::assertSleptTimes(2);
    }

    public function test_saturacion_persistente_falla_tras_los_reintentos(): void
    {
        $solicitud = $this->solicitud();\Illuminate\Support\Sleep::fake();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => []], 503)]);
        try {
            app(ClasificadorGemini::class)->consultar($solicitud);
            $this->fail('Debió fallar tras agotar los reintentos.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('HTTP 503', $e->getMessage());
        }
        Http::assertSentCount(3);
    }

    public function test_cuota_agotada_no_cambia_a_ollama_no_reintenta_y_no_filtra_credenciales(): void
    {
        $solicitud = $this->solicitud();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => self::KEY]], 429)]);
        try {
            app(ClasificadorGemini::class)->consultar($solicitud);
            $this->fail('Debió detenerse al agotar cuota.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('cuota', $e->getMessage());
            $this->assertStringNotContainsString(self::KEY, $e->getMessage());
        }
        Http::assertSentCount(1);
    }

    public function test_respuesta_truncada_o_metadatos_invalidos_no_se_publican(): void
    {
        $solicitud = $this->solicitud();
        foreach (['truncada', 'invalida'] as $caso) {
            $respuesta = $this->respuesta(array_replace($this->valores(), ['tipo_documental' => 'Convenio']));
            if ($caso === 'truncada') $respuesta['candidates'][0]['finishReason'] = 'MAX_TOKENS';
            Http::fake(['generativelanguage.googleapis.com/*' => Http::response($respuesta)]);
            try {
                app(ClasificadorGemini::class)->consultar($solicitud);
                $this->fail('No debe aceptar una respuesta inválida.');
            } catch (\RuntimeException|\Illuminate\Validation\ValidationException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
    }

    public function test_el_proveedor_se_fija_al_encolar_y_la_tarea_guarda_los_metadatos_de_gemini(): void
    {
        Bus::fake();
        $this->solicitud();
        $doc = DocumentoPrueba::create(['uuid' => (string) Str::uuid(), 'nombre_original' => 'prueba.png',
            'tipo_archivo' => 'png', 'tamano_bytes' => 10, 'hash_sha256' => str_repeat('a', 64),
            'ruta_privada' => 'prueba.png', 'estado_procesamiento' => 'completado', 'fecha_carga' => now(), 'modo_ocr' => 'automatico']);
        $doc->extracciones()->create(['numero_pagina' => 1, 'metodo_extraccion' => 'ocr', 'duracion_ms' => 1, 'texto_extraido' => 'Perafán solicita maquinaria para rehabilitar la vía.']);
        $this->assertTrue(app(ColaClasificacion::class)->encolar($doc));
        $run = DB::table('ejecuciones_clasificacion')->first();
        $this->assertSame('gemini:gemini-2.5-flash', $run->modelo);
        app(AjustesProcesamiento::class)->guardarProveedor('local', 'gemini-2.5-flash');
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->respuesta($this->valores()))]);
        (new ClasificarDocumento($doc->id, $run->id))->handle(app(ClasificadorLocal::class));
        $this->assertDatabaseHas('ejecuciones_clasificacion', ['id' => $run->id, 'estado' => 'completado']);
        $registro = DB::table('metadatos_documentales')->where('documento_id', $doc->id)->first();
        $this->assertSame($this->valores(), json_decode($registro->automaticos, true));
        $this->assertStringContainsString('gemini:gemini-2.5-flash', $registro->diagnostico);
        $this->assertStringNotContainsString(self::KEY, DB::table('ejecuciones_clasificacion')->first()->solicitud);
        Http::assertSentCount(1);
    }

    public function test_revision_parcial_conserva_los_demas_campos(): void
    {
        $solicitud = $this->solicitud();
        $solicitud['revision_parcial'] = ['campo' => 'tipo_movimiento'];
        $previos = array_replace($this->valores(), ['tipo_movimiento' => 'Enviado', 'resumen' => 'Resumen previamente revisado.']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->respuesta($this->valores()))]);
        $respuesta = app(ClasificadorGemini::class)->consultar($solicitud, $previos);
        $this->assertSame(array_replace($previos, ['tipo_movimiento' => 'Recibido']), json_decode($respuesta['message']['content'], true));
    }

    public function test_modelos_actuales_usan_nivel_de_razonamiento_y_modelos_anteriores_presupuesto(): void
    {
        $servicio = app(ClasificadorGemini::class);
        $this->assertSame(['thinkingBudget' => 0], $servicio->opciones('gemini-2.5-flash')['thinkingConfig']);
        $this->assertSame(['thinkingLevel' => 'low'], $servicio->opciones('gemini-3.8-flash')['thinkingConfig']);
        $this->assertSame(['thinkingLevel' => 'minimal'], $servicio->opciones('gemini-3.5-flash-lite')['thinkingConfig']);
        $solicitud = $this->solicitud();
        $solicitud['model'] = 'gemini:gemini-3.8-flash';
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->respuesta($this->valores()))]);
        $servicio->consultar($solicitud);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'gemini-3.8-flash:generateContent')
            && $r['generationConfig']['thinkingConfig'] === ['thinkingLevel' => 'low']);
    }

    public function test_instrucciones_generales_de_redaccion_se_registran_sin_copiar_resultados_previos_y_sin_duplicarse(): void
    {
        $motor = app(ClasificadorGemini::class);
        $solicitud = $this->solicitud();
        $preparada = $motor->prepararSolicitud($solicitud);
        $this->assertSame($preparada, $motor->prepararSolicitud($preparada));
        $this->assertSame($solicitud['messages'][1], $preparada['messages'][1]);
        $this->assertSame($solicitud['format'], $preparada['format']);
        $this->assertStringContainsString('finalidad explícita', $preparada['messages'][0]['content']);
        $this->assertStringContainsString('sin mayúsculas sostenidas', $preparada['messages'][0]['content']);
        $this->assertStringNotContainsString('Javier Aguirre', $preparada['messages'][0]['content']);
    }

    public function test_antecedentes_separan_finalidad_actividades_y_apoyo_sin_agregar_campos_al_json_publico(): void
    {
        $this->solicitud();
        $solicitud = app(ClasificadorLocal::class)->solicitud("Antecedente:\nLas lluvias impiden el acceso de las familias de Perafán.\n\nSolicitamos maquinaria para rehabilitar la vía.", 'gemini:gemini-3.5-flash-lite');
        $partes = ['solicitud' => 'La comunidad solicita maquinaria al GAD.', 'motivo' => 'Busca recuperar el acceso de las familias tras las lluvias.', 'actividades' => 'Se propone rehabilitar la vía.', 'apoyos' => null];
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->respuesta([...$this->valores(), 'resumen_componentes' => $partes]))]);
        $respuesta = app(ClasificadorGemini::class)->consultar($solicitud);
        $publico = json_decode($respuesta['message']['content'], true);
        $this->assertCount(10, $publico);
        $this->assertArrayNotHasKey('resumen_componentes', $publico);
        $this->assertStringContainsString('recuperar el acceso', $publico['resumen']);
        $this->assertSame($partes, $respuesta['resumen_componentes']);
        Http::assertSent(fn ($r) => in_array('resumen_componentes', $r['generationConfig']['responseJsonSchema']['required'], true));
    }

    public function test_actividad_local_aplica_politica_de_casco_sin_confundir_membretes_ni_otra_comunidad(): void
    {
        $local = app(ClasificadorLocal::class);
        $nube = app(ClasificadorGemini::class);
        $evento = $nube->prepararSolicitud($local->solicitud('Invitamos a la feria de salud y nutrición Imantag.', 'gemini:gemini-3.5-flash-lite'));
        $this->assertSame(['Casco Parroquial'], $evento['format']['properties']['comunidad']['enum']);
        $cabecera = $nube->prepararSolicitud($local->solicitud('Imantag, 12 de octubre de 2026. Solicitamos información sobre un trámite.', 'gemini:gemini-3.5-flash-lite'));
        $this->assertSame([null], $cabecera['format']['properties']['comunidad']['enum']);
        $rural = $nube->prepararSolicitud($local->solicitud('Feria de salud de Imantag para beneficiar específicamente a la comunidad de Piñán.', 'gemini:gemini-3.5-flash-lite'));
        $this->assertContains('Piñán', $rural['format']['properties']['comunidad']['enum']);
        $this->assertContains(null, $rural['format']['properties']['comunidad']['enum']);
    }

    public function test_lista_de_recursos_con_causa_expresa_activa_resumen_estructurado_sin_requerir_titulo_antecedentes(): void
    {
        $local = app(ClasificadorLocal::class);
        $nube = app(ClasificadorGemini::class);
        $lista = "Solicitamos recursos para la reunión:\n- Parlante\n- Micrófono\n- Sillas\n\n";
        $texto = $lista."La solicitud responde a la necesidad de un espacio amplio. La sala no dispone de capacidad suficiente. Ingreso 14h00 e inicio 15h00. Nos comprometemos a devolver los equipos.";
        $preparada = $nube->prepararSolicitud($local->solicitud($texto, 'gemini:gemini-3.5-flash-lite'));
        $this->assertContains('resumen_componentes', $preparada['format_nube']['required']);
        $this->assertStringContainsString('causa concreta', $preparada['format_nube']['properties']['resumen_componentes']['properties']['motivo']['description']);
        $this->assertStringContainsString('ingreso o preparación', $preparada['format_nube']['properties']['resumen_componentes']['properties']['actividades']['description']);
        $this->assertSame($preparada, $nube->prepararSolicitud($preparada));
        $simple = $nube->prepararSolicitud($local->solicitud($lista, 'gemini:gemini-3.5-flash-lite'));
        $this->assertArrayNotHasKey('format_nube', $simple);
    }

    public function test_delegacion_con_informe_y_tareas_complementarias_revisa_tambien_las_notas_finales(): void
    {
        $local = app(ClasificadorLocal::class);
        $nube = app(ClasificadorGemini::class);
        $texto = "Se delega al vocal para acompañar al equipo provincial en una actividad.\n\nNota: Debe recopilar información y elaborar el informe correspondiente.";
        $solicitud = $nube->prepararSolicitud($local->solicitud($texto, 'gemini:gemini-3.5-flash-lite'));
        $this->assertContains('resumen_componentes', $solicitud['format_nube']['required']);
        $this->assertStringContainsString('notas finales', $solicitud['format_nube']['properties']['resumen_componentes']['properties']['apoyos']['description']);
        $this->assertSame($solicitud, $nube->prepararSolicitud($solicitud));
        $simple = $nube->prepararSolicitud($local->solicitud('Se delega al vocal para asistir a una actividad.', 'gemini:gemini-3.5-flash-lite'));
        $this->assertArrayNotHasKey('format_nube', $simple);
    }

    public function test_coordinacion_expresa_conserva_entidades_en_el_resumen_sin_confundir_sus_roles(): void
    {
        $local = app(ClasificadorLocal::class);
        $nube = app(ClasificadorGemini::class);
        $texto = 'La institución provincial, en coordinación con la Asociación de Productores, invita al GAD a un taller. El proyecto tiene financiamiento de un fondo externo.';
        $solicitud = $nube->prepararSolicitud($local->solicitud($texto, 'gemini:gemini-3.5-flash-lite'));
        $this->assertContains('resumen_componentes', $solicitud['format_nube']['required']);
        $descripcion = $solicitud['format_nube']['properties']['resumen_componentes']['properties']['solicitud']['description'];
        $this->assertStringContainsString('entidades que expresamente coordinan', $descripcion);
        $this->assertStringContainsString('financiadores o supervisores', $descripcion);
        $this->assertSame($solicitud, $nube->prepararSolicitud($solicitud));
        $simple = $nube->prepararSolicitud($local->solicitud('Se invita a una reunión de coordinación interna.', 'gemini:gemini-3.5-flash-lite'));
        $this->assertArrayNotHasKey('format_nube', $simple);
    }

    public function test_asunto_conserva_finalidad_y_lugar_especifico_sin_convertir_la_ciudad_de_emision_en_lugar_de_la_actividad(): void
    {
        $local = app(ClasificadorLocal::class);
        $nube = app(ClasificadorGemini::class);
        $texto = 'Imantag, 3 de junio de 2026. Solicitamos materiales para reparar el puente de acceso a Pucalpa.';
        $original = $local->solicitud($texto, 'gemini:gemini-3.5-flash-lite');
        $preparada = $nube->prepararSolicitud($original);
        $this->assertStringContainsString('la brevedad no debe eliminar la finalidad ni el lugar específico', $preparada['messages'][0]['content']);
        $this->assertStringContainsString('No uses la ciudad de emisión', $preparada['messages'][0]['content']);
        $this->assertSame($original['messages'][1], $preparada['messages'][1]);
        $this->assertSame($preparada, $nube->prepararSolicitud($preparada));
    }

    public function test_convenio_exige_nulos_explicitos_en_la_api_y_conserva_restricciones_locales(): void
    {
        $this->solicitud();
        $local = app(ClasificadorLocal::class);
        $nube = app(ClasificadorGemini::class);
        $texto = 'CONVENIO DE COOPERACIÓN ENTRE DOS INSTITUCIONES. Las partes acuerdan fortalecer la producción agrícola.';
        $original = $local->solicitud($texto, 'gemini:gemini-3.5-flash-lite');
        $preparada = $nube->prepararSolicitud($original);
        foreach (['remitente','destinatario','comunidad','numero_documento'] as $campo) {
            $this->assertSame('null', $preparada['esquema_api_gemini']['properties'][$campo]['type']);
            $this->assertArrayNotHasKey('enum', $preparada['esquema_api_gemini']['properties'][$campo]);
            $this->assertSame([null], $preparada['format']['properties'][$campo]['enum']);
        }
        $this->assertSame($original['format'], $preparada['format']);
        $this->assertStringContainsString('partes comparecientes no son remitente', $preparada['messages'][0]['content']);
        $valores = array_replace($this->valores(), ['comision'=>'Económico-Productiva','remitente'=>null,'destinatario'=>null,'comunidad'=>null]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->respuesta($valores))]);
        $respuesta = $nube->consultar($preparada);
        $this->assertSame($valores, $local->validar($respuesta,$preparada['format']));
        Http::assertSent(fn ($r) => $r['generationConfig']['responseJsonSchema']===$preparada['esquema_api_gemini']);
        Http::assertSentCount(1);
        $this->assertSame($preparada,$nube->prepararSolicitud($preparada));
        $this->expectException(\RuntimeException::class);
        $local->validar(['done'=>true,'message'=>['content'=>json_encode(array_replace($valores,['remitente'=>'Parte inventada']))]],$preparada['format']);
    }

    public function test_antecedentes_de_convenio_sin_dos_puntos_conservan_condiciones_y_separan_vigencia_de_anexos(): void
    {
        $local = app(ClasificadorLocal::class);
        $nube = app(ClasificadorGemini::class);
        $texto = "CONVENIO DE COOPERACIÓN\n\nCLÁUSULA SEGUNDA: ANTECEDENTES\n\nLas partes fortalecen la producción local. Los aportes dependen de disponibilidad presupuestaria y los anexos definirán cronogramas.";
        $solicitud = $nube->prepararSolicitud($local->solicitud($texto, 'gemini:gemini-3.5-flash-lite'));
        $this->assertContains('resumen_componentes', $solicitud['format_nube']['required']);
        $this->assertSame('null', $solicitud['esquema_api_gemini']['properties']['remitente']['type']);
        $this->assertSame('null', $solicitud['esquema_api_gemini']['properties']['destinatario']['type']);
        $this->assertStringContainsString('disponibilidad de recursos o presupuesto', $solicitud['messages'][0]['content']);
        $this->assertStringContainsString('Distingue la vigencia del convenio', $solicitud['messages'][0]['content']);
        $this->assertSame($solicitud, $nube->prepararSolicitud($solicitud));
    }

    public function test_carga_con_convenio_y_comunicacion_se_registra_como_oficio_sin_bloqueo_por_encabezados(): void
    {
        $this->solicitud();
        $texto = "[Página 1]\nCONVENIO DE COOPERACIÓN INTERINSTITUCIONAL\nCOMPARECIENTES\nLas partes acuerdan fortalecer la producción.\n[Página 6]\nOficio No 249-24\nPrimer destinatario\nPresente\nSegundo destinatario\nPresente\nAsunto: Invitación";
        $nube = app(ClasificadorGemini::class);
        $original = app(ClasificadorLocal::class)->solicitud($texto, 'gemini:gemini-2.5-flash');
        $preparada = $nube->prepararSolicitud($original);
        $this->assertSame(['Oficio'], $preparada['format']['properties']['tipo_documental']['enum']);
        $this->assertSame([null], $preparada['format']['properties']['destinatario']['enum']);
        $this->assertArrayNotHasKey('destinatarios_multiples', $preparada);
        $this->assertSame($original['messages'][1], $preparada['messages'][1]);
        $valores = array_replace($this->valores(), ['remitente'=>null, 'destinatario'=>null, 'comunidad'=>null]);
        Http::fake(['generativelanguage.googleapis.com/*'=>Http::response($this->respuesta($valores))]);
        $respuesta = $nube->consultar($preparada);
        $this->assertSame($valores, json_decode($respuesta['message']['content'], true));
        Http::assertSentCount(1);
    }

    public function test_mencion_de_oficio_dentro_del_convenio_no_se_confunde_con_un_segundo_documento(): void
    {
        $texto = "CONVENIO DE COOPERACIÓN INTERINSTITUCIONAL\nLas partes se comunican mediante el oficio No 12 mencionado en antecedentes.";
        $solicitud = app(ClasificadorLocal::class)->solicitud($texto, 'gemini:gemini-3.5-flash-lite');
        $preparada = app(ClasificadorGemini::class)->prepararSolicitud($solicitud);
        $this->assertSame($solicitud['messages'][1], $preparada['messages'][1]);
    }

    public function test_circular_con_destinatarios_multiples_preserva_el_conjunto_y_rechaza_una_persona_aislada(): void
    {
        $this->solicitud();
        $local = app(ClasificadorLocal::class);
        $nube = app(ClasificadorGemini::class);
        $texto = "Ingeniero\nLuis Apellido\nPRESIDENTE PROVINCIAL\nPresente\n\nLicenciada\nAna Otra\nPRESIDENTA PROVINCIAL\nPresente.-\n\nDe nuestra consideración: Invitamos a un encuentro de producción en Perafán.";
        $solicitud = $local->solicitud($texto, 'gemini:gemini-3.5-flash-lite');
        $preparada = $nube->prepararSolicitud($solicitud);
        $this->assertSame(2, $preparada['destinatarios_multiples']);
        $this->assertArrayNotHasKey('enum', $preparada['format']['properties']['destinatario']);
        $this->assertStringContainsString('todo el conjunto', $preparada['messages'][0]['content']);
        $this->assertSame($preparada,$nube->prepararSolicitud($preparada));
        $valores = array_replace($this->valores(), ['destinatario'=>'Presidentes y presidentas provinciales']);
        Http::fake(['generativelanguage.googleapis.com/*'=>Http::sequence()
            ->push($this->respuesta($valores))
            ->push($this->respuesta(array_replace($valores,['destinatario'=>'Ingeniero Luis Apellido, Presidente provincial'])))
            ->push($this->respuesta(array_replace($valores,['destinatario'=>'Presidente del Consejo de Gobiernos Parroquiales'])))]);
        $respuesta = $nube->consultar($preparada);
        $this->assertSame($valores,json_decode($respuesta['message']['content'],true));
        for ($i=0;$i<2;$i++) {
            try {
                $nube->consultar([...$preparada, 'reintento_destinatarios'=>true]);
                $this->fail('No debe publicar una selección individual.');
            } catch (\RuntimeException $error) {
                $this->assertStringContainsString('alcance colectivo',$error->getMessage());
            }
        }
    }

    public function test_oficios_agrupados_admiten_cargos_distintos_unidos_con_y_sin_perder_destinatarios(): void
    {
        $this->solicitud();
        $nube = app(ClasificadorGemini::class);
        $texto = "[Página 1]\nVocal del GAD Parroquial\n\nPresente.-\nDe mi consideración: Invitamos a una reunión.\n[Página 2]\nPrefecto de la Provincia\nPresente.—\nDe mi consideración: Invitamos a una reunión.";
        $solicitud = $nube->prepararSolicitud(app(ClasificadorLocal::class)->solicitud($texto, 'gemini:gemini-2.5-flash'));
        $this->assertSame(2, $solicitud['destinatarios_multiples']);
        $valores = array_replace($this->valores(), ['comunidad'=>null, 'destinatario'=>'Vocal del GAD Parroquial y Prefecto de la Provincia']);
        Http::fake(['generativelanguage.googleapis.com/*'=>Http::sequence()
            ->push($this->respuesta($valores))
            ->push($this->respuesta(array_replace($valores, ['destinatario'=>'Vocal del GAD Parroquial'])))
            ->push($this->respuesta(array_replace($valores, ['destinatario'=>'Prefecto de la Provincia'])))]);
        $respuesta = $nube->consultar($solicitud);
        $this->assertSame($valores, json_decode($respuesta['message']['content'], true));
        for ($i=0;$i<2;$i++) {
            try { $nube->consultar([...$solicitud, 'reintento_destinatarios'=>true]); $this->fail('No debe omitir otro destinatario.'); }
            catch (\RuntimeException $error) { $this->assertStringContainsString('alcance colectivo', $error->getMessage()); }
        }
    }

    public function test_destinatario_incompleto_se_reconsulta_una_vez_antes_de_publicar(): void
    {
        $this->solicitud();
        $nube = app(ClasificadorGemini::class);
        $solicitud = $nube->prepararSolicitud(app(ClasificadorLocal::class)->solicitud("Vocal parroquial\nPresente\nPrefecto provincial\nPresente\nSolicitamos ayuda.", 'gemini:gemini-2.5-flash'));
        $valores = array_replace($this->valores(), ['comunidad'=>null, 'destinatario'=>'Vocal parroquial; Prefecto provincial']);
        Http::fake(['generativelanguage.googleapis.com/*'=>Http::sequence()
            ->push($this->respuesta(array_replace($valores,['destinatario'=>'Vocal parroquial'])))
            ->push($this->respuesta($valores))]);
        $respuesta = $nube->consultar($solicitud);
        $this->assertSame($valores,json_decode($respuesta['message']['content'],true));
        $this->assertCount(2,$respuesta['tiempos_ia']['consultas']);
        Http::assertSentCount(2);
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['generativelanguage.googleapis.com/*'=>Http::sequence()
            ->push($this->respuesta(array_replace($valores,['destinatario'=>'Vocal parroquial'])))
            ->push($this->respuesta(array_replace($valores,['destinatario'=>'Vocal parroquial'])))]);
        try { $nube->consultar($solicitud); $this->fail('No debe publicar una respuesta incompleta tras el reintento.'); }
        catch (\RuntimeException $error) { $this->assertStringContainsString('alcance colectivo', $error->getMessage()); }
        Http::assertSentCount(2);
    }

    public function test_resumen_conserva_requisitos_obligatorios_y_aprobaciones_previas_sin_inferir_autorizacion_de_gasto(): void
    {
        $local = app(ClasificadorLocal::class);
        $nube = app(ClasificadorGemini::class);
        $texto = "Antecedente:\nSe informa disponibilidad presupuestaria para proyectos. Se solicita un borrador; una vez aprobado deberá tener firma electrónica para realizar compras. La documentación se entregará en digital y en físico.";
        $original = $local->solicitud($texto,'gemini:gemini-3.5-flash-lite');
        $solicitud = $nube->prepararSolicitud($original);
        $descripcion = $solicitud['format_nube']['properties']['resumen_componentes']['properties']['apoyos']['description'];
        $this->assertStringContainsString('firmas exigidas, aprobaciones previas', $descripcion);
        $this->assertStringContainsString('forma de entrega documental', $descripcion);
        $this->assertStringContainsString('No conviertas disponibilidad presupuestaria en autorización de gasto', $solicitud['messages'][0]['content']);
        $this->assertSame($original['messages'][1],$solicitud['messages'][1]);
        $this->assertSame($solicitud,$nube->prepararSolicitud($solicitud));
    }
}
