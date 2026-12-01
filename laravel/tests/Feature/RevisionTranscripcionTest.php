<?php
namespace Tests\Feature;

use App\Jobs\MejorarTranscripcion;
use App\Models\DocumentoPrueba;
use App\Models\User;
use App\Services\AjustesProcesamiento;
use App\Services\LectorGemini;
use App\Services\MetadatosDocumentales;
use App\Services\TranscripcionDocumento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class RevisionTranscripcionTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void
    {
        parent::setUp();Storage::fake('documentos');Bus::fake();Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['rol'=>'administrador']));
        app(AjustesProcesamiento::class)->guardarProveedor('gemini','gemini-3.5-flash-lite','clave-ficticia-de-pruebas');
    }
    private function doc(): DocumentoPrueba
    {
        $uuid=(string)Str::uuid();$image=UploadedFile::fake()->image('oficio.png');$bytes=file_get_contents($image->getRealPath());
        $path='originales/'.$uuid.'.png';Storage::disk('documentos')->put($path,$bytes);
        $doc=DocumentoPrueba::create(['uuid'=>$uuid,'nombre_original'=>'oficio.png','tipo_archivo'=>'png','ruta_privada'=>$path,
            'hash_sha256'=>hash('sha256',$bytes),'tamano_bytes'=>strlen($bytes),'estado_procesamiento'=>'completado','numero_paginas'=>1,'fecha_carga'=>now()]);
        $doc->extracciones()->create(['numero_pagina'=>1,'texto_extraido'=>str_repeat("Texto local con errores !@\n",100),'metodo_extraccion'=>'ocr','duracion_ms'=>1]);
        app(MetadatosDocumentales::class)->inicializar($doc,null);return $doc;
    }
    private function decision(DocumentoPrueba $doc,string $decision='correcta',array $extra=[])
    {
        return $this->postJson(route('documentos.transcripcion.guardar',$doc),array_replace([
            'huella'=>app(TranscripcionDocumento::class)->huella($doc),'recorrido'=>1,'decision'=>$decision,
        ],$extra));
    }
    private function respuesta(array $paginas, string $fin='STOP'): void
    {
        Http::fake(['generativelanguage.googleapis.com/*'=>Http::response(['candidates'=>[['finishReason'=>$fin,
            'content'=>['parts'=>[['text'=>json_encode(['paginas'=>$paginas])]]]]],'usageMetadata'=>['totalTokenCount'=>120]])]);
    }
    private function ejecutar(): void
    {
        (new MejorarTranscripcion(DB::table('lecturas_nube')->latest('id')->value('id')))->handle(app(LectorGemini::class),app(TranscripcionDocumento::class));
    }
    private function pdf(array $textos): string
    {
        $codigo="import sys,json,pymupdf\ndoc=pymupdf.open()\nfor text in json.load(sys.stdin):\n page=doc.new_page(); page.insert_text((40,60),text)\nsys.stdout.buffer.write(doc.tobytes())";
        $proceso=new \Symfony\Component\Process\Process([config('documentos.python'),'-c',$codigo]);
        $proceso->setInput(json_encode($textos,JSON_THROW_ON_ERROR));$proceso->mustRun();
        return $proceso->getOutput();
    }
    private function paginasPdf(string $bytes): array
    {
        $codigo="import sys,json,pymupdf\ndoc=pymupdf.open(stream=sys.stdin.buffer.read(),filetype='pdf')\nprint(json.dumps([p.get_text() for p in doc]))";
        $proceso=new \Symfony\Component\Process\Process([config('documentos.python'),'-c',$codigo]);
        $proceso->setInput($bytes);$proceso->mustRun();
        return json_decode($proceso->getOutput(),true,512,JSON_THROW_ON_ERROR);
    }
    private function documentoPdf(DocumentoPrueba $doc,int $total): void
    {
        $bytes=$this->pdf(array_map(fn($n)=>'MARCADOR EXCLUSIVO PAGINA '.$n,range(1,$total)));
        $ruta='normalizados/'.$doc->uuid.'/'.Str::uuid().'.pdf';Storage::disk('documentos')->put($ruta,$bytes);
        $doc->update(['tipo_archivo'=>'pdf','numero_paginas'=>$total,'ruta_pdf'=>$ruta,'hash_pdf'=>hash('sha256',$bytes),'tamano_pdf'=>strlen($bytes)]);
        foreach(range(1,$total) as $n)$doc->extracciones()->updateOrCreate(['numero_pagina'=>$n],
            ['texto_extraido'=>$this->textoLegible(),'metodo_extraccion'=>'ocr','duracion_ms'=>1]);
    }
    public function test_no_muestra_metadatos_ni_archiva_sin_confirmar_el_texto_actual(): void
    {
        app(AjustesProcesamiento::class)->guardar(false);
        $doc=$this->doc();$this->get(route('documentos.revision',$doc))->assertOk()->assertSee('Revisa la transcripción junto al original')
            ->assertSee('id="transcription-review-save" disabled',false)->assertDontSee('id="metadata-form"',false);
        $datos=['revision_id'=>null,'comision'=>'Vialidad','tipo_movimiento'=>'Recibido'];
        $this->postJson(route('documentos.metadatos.guardar',$doc),$datos)->assertUnprocessable()->assertJsonValidationErrors('transcripcion');
        $this->decision($doc,'correcta',['recorrido'=>0])->assertUnprocessable();
        $this->decision($doc)->assertRedirect();
        $this->assertDatabaseCount('archivos_documentales',0);
        $this->get(route('documentos.revision',$doc))->assertOk()->assertSee('id="metadata-form"',false)->assertDontSee('id="transcription-gate"',false);
        $this->postJson(route('documentos.metadatos.guardar',$doc),$datos)->assertRedirect();
        $this->assertDatabaseCount('archivos_documentales',1);Http::assertNothingSent();
    }
    public function test_texto_cambiado_invalida_confirmacion_y_rechaza_formulario_antiguo(): void
    {
        $doc=$this->doc();$hash=app(TranscripcionDocumento::class)->huella($doc);$this->decision($doc)->assertRedirect();
        $doc->extracciones()->update(['texto_extraido'=>'Otra lectura']);
        $this->assertFalse(app(TranscripcionDocumento::class)->confirmada($doc));
        $this->decision($doc,'correcta',['huella'=>$hash])->assertConflict();
        $this->postJson(route('documentos.metadatos.guardar',$doc),['revision_id'=>null,'comision'=>'Vialidad','tipo_movimiento'=>'Recibido'])->assertUnprocessable();
    }
    public function test_mejora_en_cola_preserva_ocr_y_exige_revisar_nube_antes_de_archivar(): void
    {
        $doc=$this->doc();$original=$doc->extracciones()->value('texto_extraido');
        $this->decision($doc,'mejorar')->assertRedirect();Bus::assertDispatched(MejorarTranscripcion::class,1);
        $this->decision($doc,'mejorar')->assertConflict();
        $this->decision($doc)->assertConflict();
        $this->respuesta([['numero'=>1,'texto'=>'Oficio número 123. Solicitud de mantenimiento.','ilegible'=>false]]);$this->ejecutar();
        $this->assertDatabaseHas('lecturas_nube',['estado'=>'completado']);
        $this->assertSame($original,$doc->extracciones()->value('texto_extraido'));
        $this->assertDatabaseCount('evaluaciones_ocr',0);$this->assertDatabaseCount('archivos_documentales',0);
        $paginas=app(TranscripcionDocumento::class)->paginas($doc);$this->assertSame('nube',$paginas[0]['origen']);
        $this->assertFalse(app(TranscripcionDocumento::class)->confirmada($doc));
        $this->get(route('documentos.revision',$doc))->assertOk()->assertSee('La nueva lectura está lista')->assertDontSee('id="metadata-form"',false);
        $this->decision($doc)->assertRedirect();
        Http::assertSent(fn($r)=>isset($r['contents'][0]['parts'][0]['inlineData']['data']) && $r['contents'][0]['parts'][0]['inlineData']['mimeType']==='image/png');
        $this->assertSame('Oficio número 123. Solicitud de mantenimiento.',app(\App\Services\BusquedaSemantica::class)->fuente($doc)['fragmentos'][0]['texto']);
    }
    public function test_confirmar_lectura_nube_espera_clasificacion_y_autocompleta_con_el_texto_nuevo(): void
    {
        $doc=$this->doc();
        $this->decision($doc,'mejorar')->assertRedirect();
        $texto='La comunidad de Perafán solicita maquinaria para rehabilitar la vía.';
        $this->respuesta([['numero'=>1,'texto'=>$texto,'ilegible'=>false]]);$this->ejecutar();
        $destino=route('documentos.revision',['documento'=>$doc,'esperar'=>1]);
        $this->decision($doc)->assertRedirect($destino);
        $this->get($destino)->assertOk()->assertSee('Se están completando los datos del documento')->assertDontSee('id="metadata-form"',false);
        $this->get(route('documentos.revision',$doc))->assertDontSee('id="metadata-form"',false);
        $this->getJson(route('documentos.estados',['uuids'=>[$doc->uuid]]))->assertJsonPath('documentos.0.clasificacion','en_cola');
        $valores=['comision'=>'Vialidad','tipo_movimiento'=>'Recibido','fecha_documento'=>'2026-05-14',
            'comunidad'=>'Perafán','tipo_documental'=>'Oficio','numero_documento'=>null,
            'asunto'=>'Rehabilitación vial','resumen'=>'Solicitud de maquinaria para rehabilitar la vía de Perafán.',
            'remitente'=>'Comunidad de Perafán','destinatario'=>'GAD Imantag'];
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake(['generativelanguage.googleapis.com/*'=>Http::response(['candidates'=>[['finishReason'=>'STOP',
            'content'=>['parts'=>[['text'=>json_encode($valores)]]]]]])]);
        $run=DB::table('ejecuciones_clasificacion')->where('documento_id',$doc->id)->first();
        (new \App\Jobs\ClasificarDocumento($doc->id,$run->id))->handle(app(\App\Services\ClasificadorLocal::class));
        $this->assertDatabaseHas('ejecuciones_clasificacion',['id'=>$run->id,'estado'=>'completado']);
        Http::assertSent(fn($r)=>str_contains($r['contents'][0]['parts'][0]['text']??'',$texto));
        $this->get($destino)->assertOk()->assertSee('id="metadata-form"',false)->assertSee($valores['resumen'])->assertSee('Vialidad');
        $this->assertDatabaseCount('archivos_documentales',0);
    }
    public function test_respuesta_incompleta_o_cuota_no_reemplazan_la_lectura(): void
    {
        foreach(['truncada','paginas','cuota'] as $caso){
            $doc=$this->doc();$hash=app(TranscripcionDocumento::class)->huella($doc);$this->decision($doc,'mejorar')->assertRedirect();
            if($caso==='cuota')Http::fake(['*'=>Http::response([],429)]);
            else $this->respuesta($caso==='paginas'?[]:[['numero'=>1,'texto'=>'Parcial','ilegible'=>false]],$caso==='truncada'?'MAX_TOKENS':'STOP');
            $this->ejecutar();$this->assertSame('error',DB::table('lecturas_nube')->latest('id')->value('estado'));
            $this->assertSame($hash,app(TranscripcionDocumento::class)->huella($doc));
        }
    }
    public function test_cambio_durante_lectura_no_sobrescribe_ni_confirma_documento(): void
    {
        $doc=$this->doc();$this->decision($doc,'mejorar')->assertRedirect();
        Http::fake(['*'=>function()use($doc){$doc->extracciones()->update(['texto_extraido'=>'Texto posterior']);return Http::response([
            'candidates'=>[['finishReason'=>'STOP','content'=>['parts'=>[['text'=>json_encode(['paginas'=>[['numero'=>1,'texto'=>'Texto viejo','ilegible'=>false]]])]]]]],
        ]);}]);
        $this->ejecutar();$this->assertDatabaseHas('lecturas_nube',['estado'=>'error']);
        $this->assertSame('Texto posterior',app(TranscripcionDocumento::class)->paginas($doc)[0]['texto']);
    }
    public function test_consulta_no_puede_confirmar_reprocesar_ni_consultar_estado(): void
    {
        $doc=$this->doc();$this->actingAs(User::factory()->create(['rol'=>'consulta']));
        $this->decision($doc,'mejorar')->assertForbidden();
        $this->getJson(route('documentos.transcripcion.estado',$doc))->assertForbidden();
        Http::assertNothingSent();Bus::assertNotDispatched(MejorarTranscripcion::class);
    }
    public function test_lectura_pdf_y_partes_ilegibles_requieren_correccion_antes_de_confirmar(): void
    {
        $doc=$this->doc();$bytes=$this->pdf(['Documento sintetico']);$ruta='normalizados/'.$doc->uuid.'/'.Str::uuid().'.pdf';
        Storage::disk('documentos')->put($ruta,$bytes);
        $doc->update(['tipo_archivo'=>'pdf','ruta_pdf'=>$ruta,'hash_pdf'=>hash('sha256',$bytes),'tamano_pdf'=>strlen($bytes)]);
        $this->decision($doc,'mejorar')->assertRedirect();
        $this->respuesta([['numero'=>1,'texto'=>'Nombre: [ilegible]','ilegible'=>true]]);$this->ejecutar();
        $this->assertDatabaseHas('lecturas_nube',['estado'=>'completado']);
        Http::assertSent(fn($r)=>$r['contents'][0]['parts'][0]['inlineData']['mimeType']==='application/pdf');
        $this->decision($doc)->assertUnprocessable();
        $this->post(route('documentos.referencia',$doc),['numero_pagina'=>1,'revision'=>null,'texto_referencia'=>'Nombre: Persona de prueba'])->assertRedirect();
        $this->decision($doc)->assertRedirect();
        $this->assertSame('revision_humana',app(TranscripcionDocumento::class)->paginas($doc)[0]['origen']);
    }

    private function textoLegible(): string
    {
        return 'La comunidad solicita al gobierno parroquial apoyo para realizar el mantenimiento de la vía principal. '
            .'Los vecinos explican que las lluvias afectaron el acceso hacia las viviendas y dificultan el transporte de productos agrícolas. '
            .'Por este motivo piden coordinar una inspección técnica con los responsables de obras públicas y definir las actividades necesarias. '
            .'La solicitud será tratada en una reunión para acordar fechas, recursos disponibles y participación de los habitantes del sector.';
    }
    private function activarAutomatica(): \App\Services\RevisionAutomaticaTranscripcion
    {
        DB::table('ajustes_procesamiento')->updateOrInsert(['clave'=>'revision_automatica_transcripcion'],['activo'=>true]);
        return app(\App\Services\RevisionAutomaticaTranscripcion::class);
    }
    private function revisarAutomaticamente(DocumentoPrueba $doc): bool
    {
        return DB::transaction(fn()=>app(\App\Services\RevisionAutomaticaTranscripcion::class)->procesar(DocumentoPrueba::whereKey($doc->id)->lockForUpdate()->firstOrFail()));
    }
    public function test_configuracion_automatica_es_opcional_persistente_y_solo_para_administradores(): void
    {
        $revision=app(\App\Services\RevisionAutomaticaTranscripcion::class);
        $this->assertFalse($revision->activa());
        $this->get(route('configuracion'))->assertSee('Revisión automática de transcripciones');
        $this->get(route('configuracion.revision-automatica'))->assertOk()->assertSee('name="activa"',false);
        $this->put(route('configuracion.revision-automatica.guardar'),['activa'=>1])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue($revision->activa());
        $this->put(route('configuracion.revision-automatica.guardar'),[])->assertRedirect();$this->assertFalse($revision->activa());
        DB::table('ajustes_procesamiento')->where('clave','clave_gemini')->delete();
        $this->putJson(route('configuracion.revision-automatica.guardar'),['activa'=>1])->assertUnprocessable();
        $this->actingAs(User::factory()->create(['rol'=>'consulta']));
        $this->get(route('configuracion.revision-automatica'))->assertForbidden();
        $this->put(route('configuracion.revision-automatica.guardar'),['activa'=>1])->assertForbidden();
    }
    public function test_lectura_clara_supera_revision_sin_nube_ni_confirmacion_manual_ni_archivado(): void
    {
        app(AjustesProcesamiento::class)->guardar(false);
        $doc=$this->doc();$doc->extracciones()->update(['texto_extraido'=>$this->textoLegible()]);
        $this->assertFalse($this->revisarAutomaticamente($doc));
        $this->assertFalse(app(TranscripcionDocumento::class)->confirmada($doc));
        $this->activarAutomatica();$this->assertFalse($this->revisarAutomaticamente($doc));
        $this->assertTrue(app(TranscripcionDocumento::class)->confirmada($doc));
        $this->get(route('documentos.revision',$doc))->assertSee('esta transcripción no fue comprobada visualmente por Gemini')->assertSee('id="metadata-form"',false)->assertDontSee('id="transcription-gate"',false);
        $this->assertDatabaseHas('actividades_documentales',['documento_id'=>$doc->id,'accion'=>'transcripcion_aprobada_automaticamente','usuario_id'=>null]);
        $this->assertDatabaseCount('lecturas_nube',0);$this->assertDatabaseCount('evaluaciones_ocr',0);$this->assertDatabaseCount('archivos_documentales',0);
        Http::assertNothingSent();
    }
    public function test_segunda_lectura_automatica_apta_se_aplica_y_encola_metadatos_sin_pedir_confirmacion(): void
    {
        $doc=$this->doc();$original=$this->textoLegible().' !@#$%^&*';
        $doc->extracciones()->update(['texto_extraido'=>$original]);$this->activarAutomatica();
        $this->assertTrue($this->revisarAutomaticamente($doc));$this->assertFalse($this->revisarAutomaticamente($doc));
        $this->assertDatabaseCount('lecturas_nube',1);Bus::assertDispatched(MejorarTranscripcion::class,1);
        $this->respuesta([['numero'=>1,'texto'=>$this->textoLegible(),'ilegible'=>false]]);$this->ejecutar();
        $this->assertTrue(app(TranscripcionDocumento::class)->confirmada($doc));
        $this->assertSame($original,$doc->extracciones()->value('texto_extraido'));
        $this->assertSame('nube',app(TranscripcionDocumento::class)->paginas($doc)[0]['origen']);
        Bus::assertDispatched(\App\Jobs\ClasificarDocumento::class,1);
        $this->get(route('documentos.revision',$doc))->assertSee('Se están completando los datos')->assertDontSee('id="metadata-form"',false);
        $this->assertDatabaseCount('archivos_documentales',0);$this->assertDatabaseCount('evaluaciones_ocr',0);
    }
    public function test_nueva_lectura_inutilizable_con_original_danado_exige_nueva_captura(): void
    {
        app(AjustesProcesamiento::class)->guardar(false);
        $doc=$this->doc();$original=$doc->extracciones()->value('texto_extraido');$this->activarAutomatica();
        $this->assertTrue($this->revisarAutomaticamente($doc));
        $this->respuesta([['numero'=>1,'texto'=>'Respuesta parcial [ilegible]','ilegible'=>true]]);$this->ejecutar();
        $this->assertDatabaseHas('lecturas_nube',['documento_id'=>$doc->id,'estado'=>'descartado']);
        $this->assertSame($original,app(TranscripcionDocumento::class)->paginas($doc)[0]['texto']);
        $this->assertFalse(app(TranscripcionDocumento::class)->confirmada($doc));
        $this->assertFalse($this->revisarAutomaticamente($doc));
        $this->assertSame('ilegible',$doc->fresh()->estado_procesamiento);
        $this->get(route('documentos.revision',$doc))->assertSee('Documento ilegible')->assertSee('Sustituir captura de este documento')->assertDontSee('id="metadata-form"',false);
        $this->postJson(route('documentos.metadatos.guardar',$doc),['revision_id'=>null,'comision'=>'Vialidad','tipo_movimiento'=>'Recibido'])->assertStatus(409);
        $this->postJson(route('documentos.clasificar',$doc))->assertStatus(409);
        $this->get(route('documentos.original',$doc))->assertOk();
        $this->getJson(route('documentos.estados',['uuids'=>[$doc->uuid]]))->assertJsonPath('documentos.0.listo_revision',false)
            ->assertJsonPath('documentos.0.requiere_nueva_captura',true)->assertJsonPath('documentos.0.estado_etiqueta','Ilegible: nueva captura');
        $this->assertDatabaseCount('archivos_documentales',0);
        Bus::assertNotDispatched(\App\Jobs\ClasificarDocumento::class);
        $this->get(route('documentos.index',['nueva_captura'=>$doc->uuid]))->assertOk()->assertSee('La carga anterior se conserva')->assertSee('id="archivo"',false);
        $this->postJson(route('documentos.recapturar',$doc),['archivo'=>UploadedFile::fake()->image('foto-mas-clara.jpg')])->assertCreated();
        $this->assertDatabaseCount('documentos_prueba',1);
        $this->assertSame('pendiente',$doc->fresh()->estado_procesamiento);
        $this->assertDatabaseHas('lecturas_nube',['documento_id'=>$doc->id,'estado'=>'sustituido']);
        $this->assertNull(app(TranscripcionDocumento::class)->ultimaLectura($doc));
        $this->assertTrue(Storage::disk('documentos')->exists($doc->ruta_privada));
    }

    public function test_fallo_del_proveedor_no_declara_ilegible_la_captura(): void
    {
        $doc=$this->doc();$this->activarAutomatica();$this->revisarAutomaticamente($doc);
        Http::fake(['generativelanguage.googleapis.com/*'=>Http::response([],503)]);$this->ejecutar();
        $this->assertSame('completado',$doc->fresh()->estado_procesamiento);
        $this->assertDatabaseHas('lecturas_nube',['documento_id'=>$doc->id,'estado'=>'error']);
        $this->getJson(route('documentos.estados',['uuids'=>[$doc->uuid]]))->assertJsonPath('documentos.0.requiere_nueva_captura',false);
    }

    public function test_respuesta_inutilizable_para_tabla_con_texto_local_legible_no_exige_otra_foto(): void
    {
        $doc=$this->doc();$doc->extracciones()->update(['texto_extraido'=>$this->textoLegible(),'observaciones'=>'Se detectó una tabla con filas y columnas; requiere lectura visual para conservar su estructura.']);
        $this->activarAutomatica();$this->revisarAutomaticamente($doc);
        $this->respuesta([['numero'=>1,'texto'=>'[ilegible]','ilegible'=>true]]);$this->ejecutar();
        $this->assertSame('completado',$doc->fresh()->estado_procesamiento);
        $this->assertDatabaseHas('lecturas_nube',['documento_id'=>$doc->id,'estado'=>'descartado']);
    }
    public function test_desactivar_antes_de_ejecutar_y_fallo_de_cuota_conservan_revision_manual(): void
    {
        $doc=$this->doc();$this->activarAutomatica();$this->revisarAutomaticamente($doc);
        $this->put(route('configuracion.revision-automatica.guardar'),[])->assertRedirect();$this->ejecutar();
        Http::assertNothingSent();$this->assertFalse(app(TranscripcionDocumento::class)->confirmada($doc));
        $otro=$this->doc();$this->activarAutomatica();$this->revisarAutomaticamente($otro);
        Http::fake(['*'=>Http::response([],429)]);$this->ejecutar();
        $this->assertDatabaseHas('lecturas_nube',['documento_id'=>$otro->id,'estado'=>'error']);
        $this->assertFalse(app(TranscripcionDocumento::class)->confirmada($otro));
        $this->assertFalse($this->revisarAutomaticamente($otro));
    }
    public function test_evaluacion_automatica_detecta_paginas_vacias_omisiones_y_cifras_cambiadas(): void
    {
        $revision=$this->activarAutomatica();$bueno=$this->textoLegible();
        $this->assertTrue($revision->evaluar([['numero'=>1,'texto'=>$bueno]])['apta']);
        $this->assertTrue($revision->evaluar([['numero'=>1,'texto'=>$bueno."\nHora: 09H00 - 13H00"]])['apta']);
        $this->assertFalse($revision->evaluar([['numero'=>1,'texto'=>$bueno],['numero'=>2,'texto'=>'']])['apta']);
        $omision=$revision->evaluarNueva([['numero'=>1,'texto'=>$bueno]],[['numero'=>1,'texto'=>str_repeat($bueno,3)]]);
        $this->assertContains('posible_omision',$omision['motivos']);
        $cifras=$revision->evaluarNueva([['numero'=>1,'texto'=>$bueno.' 2025']],[['numero'=>1,'texto'=>$bueno.' 2026']]);
        $this->assertContains('cifras_distintas',$cifras['motivos']);
    }
    public function test_activar_el_modo_en_un_pendiente_sustituye_revision_manual_y_desactivarlo_la_restablece(): void
    {
        app(AjustesProcesamiento::class)->guardar(false);
        $doc=$this->doc();
        $this->get(route('documentos.revision',$doc))->assertSee('id="transcription-gate"',false);
        $this->activarAutomatica();
        $this->get(route('documentos.revision',$doc))->assertSee('Se está revisando la transcripción automáticamente')->assertSee('data-reading-url=',false)->assertDontSee('id="transcription-gate"',false);
        Http::fake(['*'=>Http::response([],429)]);$this->ejecutar();
        $this->get(route('documentos.revision',$doc))->assertSee('id="metadata-form"',false)->assertDontSee('id="transcription-review-dialog"',false)->assertDontSee('id="transcription-review-save"',false)->assertSee('Corregir texto (opcional)');
        $this->put(route('configuracion.revision-automatica.guardar'),[])->assertRedirect();
        $this->get(route('documentos.revision',$doc))->assertSee('id="transcription-gate"',false)->assertDontSee('id="metadata-form"',false);
    }
    public function test_fragmento_danado_al_final_de_pagina_larga_invalida_aprobacion_local_y_solicita_gemini(): void
    {
        $doc=$this->doc();$revision=$this->activarAutomatica();
        $limpio=$this->textoLegible();
        $doc->extracciones()->update(['texto_extraido'=>$limpio]);
        $this->revisarAutomaticamente($doc);
        $this->assertTrue(app(TranscripcionDocumento::class)->confirmada($doc));
        $danado=$limpio."\nDMUOUTA\nA y\ne << PABEL ANTONIO\nCANTOS CENTENO.";
        $doc->extracciones()->update(['texto_extraido'=>$danado]);
        // Reproduce una aprobación antigua: la huella coincidía pero el control era demasiado general.
        app(TranscripcionDocumento::class)->confirmar($doc,null);
        $evaluacion=$revision->evaluar([['numero'=>9,'texto'=>$danado]]);
        $this->assertFalse($evaluacion['apta']);
        $this->assertContains('linea_fragmentada',$evaluacion['motivos']);
        $this->assertContains('linea_con_ruido',$evaluacion['motivos']);
        $this->assertTrue($this->revisarAutomaticamente($doc));
        $this->assertFalse(app(TranscripcionDocumento::class)->confirmada($doc));
        $this->assertDatabaseHas('lecturas_nube',['documento_id'=>$doc->id,'estado'=>'en_cola']);
        $this->assertSame($danado,$doc->extracciones()->value('texto_extraido'));
        Bus::assertDispatched(MejorarTranscripcion::class,1);
    }
    public function test_revalidar_respuesta_guardada_no_repite_la_solicitud_a_gemini(): void
    {
        $doc=$this->doc();$limpio=$this->textoLegible()."\nHora: 09H00 - 13H00";
        $doc->extracciones()->update(['texto_extraido'=>$limpio."\nA y\ne << firma"]);
        $this->activarAutomatica();$this->revisarAutomaticamente($doc);
        $id=DB::table('lecturas_nube')->where('documento_id',$doc->id)->value('id');
        DB::table('lecturas_nube')->where('id',$id)->update(['estado'=>'descartado',
            'resultado'=>json_encode(['paginas'=>[['numero'=>1,'texto'=>$limpio,'ilegible'=>false]]]),'uso'=>'{}']);
        (new MejorarTranscripcion($id,true))->handle(app(LectorGemini::class),app(TranscripcionDocumento::class));
        $this->assertDatabaseHas('lecturas_nube',['id'=>$id,'estado'=>'completado']);
        $this->assertTrue(app(TranscripcionDocumento::class)->confirmada($doc));
        $this->assertSame($limpio,app(TranscripcionDocumento::class)->paginas($doc)[0]['texto']);
        $this->assertDatabaseCount('lecturas_nube',1);
        Http::assertNothingSent();Bus::assertDispatched(\App\Jobs\ClasificarDocumento::class,1);
    }
    public function test_automatico_envia_solo_pagina_afectada_aunque_documento_supere_veinte_paginas(): void
    {
        $doc=$this->doc();$this->documentoPdf($doc,25);
        $doc->extracciones()->where('numero_pagina',9)->update(['texto_extraido'=>$this->textoLegible()."\nA y\ne << firma"]);
        $antes=app(TranscripcionDocumento::class)->paginas($doc);
        $this->activarAutomatica();$this->assertTrue($this->revisarAutomaticamente($doc));
        $entrada=json_decode(DB::table('lecturas_nube')->value('entrada'),true);
        $this->assertSame([9],$entrada['paginas']);
        $this->respuesta([['numero'=>9,'texto'=>$this->textoLegible(),'ilegible'=>false]]);$this->ejecutar();
        $this->assertDatabaseHas('lecturas_nube',['estado'=>'completado']);
        Http::assertSentCount(1);
        $request=Http::recorded()[0][0];
        $pdf=$this->paginasPdf(base64_decode($request['contents'][0]['parts'][0]['inlineData']['data'],true));
        $this->assertCount(1,$pdf);$this->assertStringContainsString('MARCADOR EXCLUSIVO PAGINA 9',$pdf[0]);
        $despues=app(TranscripcionDocumento::class)->paginas($doc);$this->assertCount(25,$despues);
        foreach($antes as $i=>$pagina)if($pagina['numero']!==9)$this->assertSame($pagina,$despues[$i]);
        $this->assertSame('nube',$despues[8]['origen']);
        $this->assertFalse($this->revisarAutomaticamente($doc));$this->assertDatabaseCount('lecturas_nube',1);
    }
    public function test_mejora_parcial_conserva_lecturas_nube_previas_y_correcciones_humanas(): void
    {
        $doc=$this->doc();$this->documentoPdf($doc,9);
        foreach([3,9] as $n)$doc->extracciones()->where('numero_pagina',$n)->update(['texto_extraido'=>$this->textoLegible()."\nA y\ne << firma"]);
        DB::table('lecturas_nube')->insert(['solicitud'=>(string)Str::uuid(),'documento_id'=>$doc->id,'estado'=>'completado',
            'modelo'=>'gemini-3.5-flash-lite','huella_origen'=>str_repeat('a',64),'entrada'=>'{}',
            'resultado'=>json_encode(['paginas'=>[['numero'=>1,'texto'=>$this->textoLegible().' Primera lectura.','ilegible'=>false]]]),'created_at'=>now(),'updated_at'=>now()]);
        $this->post(route('documentos.referencia',$doc),['numero_pagina'=>2,'revision'=>null,'texto_referencia'=>$this->textoLegible().' Corrección humana.'])->assertRedirect();
        $antes=app(TranscripcionDocumento::class)->paginas($doc);
        $this->decision($doc,'mejorar')->assertRedirect();
        $entrada=json_decode(DB::table('lecturas_nube')->latest('id')->value('entrada'),true);$this->assertSame([3,9],$entrada['paginas']);
        $this->respuesta([['numero'=>3,'texto'=>$this->textoLegible().' Tercera página.','ilegible'=>false],['numero'=>9,'texto'=>$this->textoLegible().' Novena página.','ilegible'=>false]]);$this->ejecutar();
        $despues=app(TranscripcionDocumento::class)->paginas($doc);
        foreach($antes as $i=>$pagina)if(!in_array($pagina['numero'],[3,9]))$this->assertSame($pagina,$despues[$i]);
        $this->assertSame('nube',$despues[0]['origen']);$this->assertSame('revision_humana',$despues[1]['origen']);
        $request=Http::recorded()[0][0];$pdf=$this->paginasPdf(base64_decode($request['contents'][0]['parts'][0]['inlineData']['data'],true));
        $this->assertCount(2,$pdf);$this->assertStringContainsString('PAGINA 3',$pdf[0]);$this->assertStringContainsString('PAGINA 9',$pdf[1]);
        Http::assertSentCount(1);
    }
    public function test_respuesta_con_numero_fuera_de_la_seleccion_no_reemplaza_ninguna_pagina(): void
    {
        $doc=$this->doc();$this->documentoPdf($doc,9);
        $doc->extracciones()->where('numero_pagina',9)->update(['texto_extraido'=>$this->textoLegible()."\nA y"]);
        $antes=app(TranscripcionDocumento::class)->paginas($doc);
        $this->decision($doc,'mejorar')->assertRedirect();
        $this->respuesta([['numero'=>1,'texto'=>$this->textoLegible(),'ilegible'=>false]]);$this->ejecutar();
        $this->assertDatabaseHas('lecturas_nube',['estado'=>'error']);
        $this->assertSame($antes,app(TranscripcionDocumento::class)->paginas($doc));
    }
    public function test_si_falla_el_recorte_local_no_envia_el_pdf_completo_como_alternativa(): void
    {
        $doc=$this->doc();$this->documentoPdf($doc,9);
        $antes=app(TranscripcionDocumento::class)->paginas($doc);
        $this->decision($doc,'mejorar',['pagina'=>9])->assertRedirect();
        $this->assertSame([9],json_decode(DB::table('lecturas_nube')->value('entrada'),true)['paginas']);
        config(['documentos.python'=>base_path('python-inexistente.exe')]);
        $this->ejecutar();Http::assertNothingSent();
        $this->assertDatabaseHas('lecturas_nube',['estado'=>'error']);
        $this->assertSame($antes,app(TranscripcionDocumento::class)->paginas($doc));
    }
    public function test_lectura_legible_con_duda_localizada_se_aplica_con_aviso_sin_aprobar_exactitud(): void
    {
        app(AjustesProcesamiento::class)->guardar(false);
        $doc=$this->doc();$this->documentoPdf($doc,9);
        $original=$this->textoLegible()." 508\nA y\ne << firma";
        $doc->extracciones()->where('numero_pagina',9)->update(['texto_extraido'=>$original]);
        $this->activarAutomatica();$this->revisarAutomaticamente($doc);
        $nuevo=$this->textoLegible().' 509 [ilegible]';
        $this->respuesta([['numero'=>9,'texto'=>$nuevo,'ilegible'=>false]]);$this->ejecutar();
        $run=DB::table('lecturas_nube')->where('documento_id',$doc->id)->first();
        $this->assertSame('completado',$run->estado);
        $resultado=json_decode($run->resultado,true);
        $this->assertContains('texto_ilegible',$resultado['advertencias']);
        $this->assertContains('cifras_distintas',$resultado['advertencias']);
        $this->assertFalse(app(TranscripcionDocumento::class)->confirmada($doc));
        $this->assertSame($nuevo,app(TranscripcionDocumento::class)->paginas($doc)[8]['texto']);
        $this->assertTrue(app(TranscripcionDocumento::class)->paginas($doc)[8]['ilegible']);
        $this->assertSame($original,$doc->extracciones()->where('numero_pagina',9)->value('texto_extraido'));
        $this->get(route('documentos.revision',$doc))->assertSee('Se aplicaron correcciones al texto de la(s) página(s) 9. La comprobación automática señaló:')
            ->assertSee('algunas cifras difieren')->assertSee('id="metadata-form"',false)->assertDontSee('id="transcription-gate"',false)
            ->assertDontSee('el resultado pasó los controles automáticos');
        Http::assertSentCount(1);
    }
    public function test_partes_ilegibles_extensas_o_omision_no_se_aceptan_como_duda_localizada(): void
    {
        $revision=$this->activarAutomatica();$bueno=$this->textoLegible();
        $resultado=$revision->evaluarNueva([['numero'=>9,'texto'=>$bueno.str_repeat(' [ilegible]',4),'ilegible'=>true]],[['numero'=>9,'texto'=>$bueno]]);
        $this->assertFalse($resultado['apta']);$this->assertFalse($resultado['utilizable']);
        $resultado=$revision->evaluarNueva([['numero'=>9,'texto'=>$bueno,'ilegible'=>false]],[['numero'=>9,'texto'=>str_repeat($bueno,3)]]);
        $this->assertFalse($resultado['utilizable']);
    }
    public function test_lenguaje_detecta_errores_sin_simbolos_y_selecciona_solo_paginas_afectadas(): void
    {
        $revision=$this->activarAutomatica();$bueno=$this->textoLegible();
        $paginas=[['numero'=>1,'texto'=>$bueno],
            ['numero'=>2,'texto'=>$bueno.' Solicitamos una avadora para reparar el alcantarillado de la rroquia y continuar sus tunciones.'],
            ['numero'=>3,'texto'=>$bueno]];
        $resultado=$revision->evaluar($paginas);
        $this->assertFalse($resultado['apta']);$this->assertSame([2],$resultado['paginas']);
        $this->assertContains('palabras_sospechosas',$resultado['motivos']);
    }

    public function test_lenguaje_detecta_concordancia_sin_corregir_nombres_ni_direcciones(): void
    {
        $revision=$this->activarAutomatica();$bueno=$this->textoLegible();
        $limpia=$revision->evaluar([['numero'=>1,'texto'=>$bueno.' Imantag Perafán GAD XYZ www.ejemplo.invalid persona@ejemplo.invalid']]);
        $this->assertTrue($limpia['apta']);
        $resultado=$revision->evaluar([['numero'=>1,'texto'=>$bueno.' Los mismos se encuentra ubicados en el sector.']]);
        $this->assertSame([1],$resultado['paginas']);
        $this->assertContains('concordancia_sospechosa',$resultado['motivos']);
    }
    public function test_ahorro_conserva_vocabulario_tecnico_y_no_consulta_por_concordancia_aislada(): void
    {
        $doc=$this->doc();$this->activarAutomatica();
        $texto=$this->textoLegible().' Se solicita humectación con volquetas y compactador para mejorar la transitabilidad vehicular.';
        $doc->extracciones()->update(['texto_extraido'=>$texto]);
        $this->assertFalse($this->revisarAutomaticamente($doc));
        $doc->extracciones()->update(['texto_extraido'=>$texto.' Los mismos se encuentra ubicados en el sector.']);
        $this->assertFalse($this->revisarAutomaticamente($doc));
        $this->assertDatabaseCount('lecturas_nube',0);Http::assertNothingSent();
    }

    public function test_ahorro_corrige_detalles_solo_con_fragmentos_sin_adjuntar_archivos(): void
    {
        $doc=$this->doc();$this->activarAutomatica();
        $original=$this->textoLegible()."\nLa rroquia solicita apoyo para sus tunciones.\nC.I.: 1234567890";
        $doc->extracciones()->update(['texto_extraido'=>$original]);
        $this->assertTrue($this->revisarAutomaticamente($doc));
        $entrada=json_decode(DB::table('lecturas_nube')->value('entrada'),true);
        $this->assertSame([],$entrada['plan']['visuales']);$this->assertSame([1],$entrada['plan']['texto']);
        Storage::disk('documentos')->delete($doc->ruta_privada); // La revisión textual no lee el original.
        $this->respuestaConCorrecciones([], [['numero'=>1,'original'=>'rroquia','corregido'=>'parroquia'],
            ['numero'=>1,'original'=>'tunciones','corregido'=>'funciones']]);
        $this->ejecutar();
        $this->assertDatabaseHas('lecturas_nube',['estado'=>'completado']);Http::assertSentCount(1);
        $request=Http::recorded()[0][0];
        foreach($request['contents'][0]['parts'] as $part)$this->assertArrayNotHasKey('inlineData',$part);
        $enviado=json_encode($request['contents']);
        $this->assertStringNotContainsString('Los vecinos explican',$enviado);
        $this->assertStringNotContainsString('1234567890',$enviado);
        $actual=app(TranscripcionDocumento::class)->paginas($doc)[0]['texto'];
        $this->assertSame(str_replace('La rroquia solicita apoyo para sus tunciones.','La parroquia solicita apoyo para sus funciones.',$original),$actual);
        $this->assertSame($original,$doc->extracciones()->value('texto_extraido'));
    }

    public function test_ahorro_una_tilde_sospechosa_solicita_solo_texto(): void
    {
        $revision=$this->activarAutomatica();
        $resultado=$revision->evaluar([['numero'=>1,'texto'=>$this->textoLegible().' Agradecemos su cónsideración.']]);
        $this->assertSame([],$resultado['plan']['visuales']);$this->assertSame([1],$resultado['plan']['texto']);
    }

    public function test_ahorro_agrupa_pagina_visual_y_detalles_textuales_en_una_solicitud(): void
    {
        $doc=$this->doc();$this->documentoPdf($doc,3);$this->activarAutomatica();
        $original=$this->textoLegible().' La rroquia solicita apoyo para sus tunciones.';
        $doc->extracciones()->where('numero_pagina',2)->update(['texto_extraido'=>$original]);
        $doc->extracciones()->where('numero_pagina',3)->update(['texto_extraido'=>$this->textoLegible()."\nA y\ne << firma"]);
        $antes=app(TranscripcionDocumento::class)->paginas($doc);
        $this->assertTrue($this->revisarAutomaticamente($doc));
        $entrada=json_decode(DB::table('lecturas_nube')->value('entrada'),true);
        $this->assertSame([3],$entrada['plan']['visuales']);$this->assertSame([2],$entrada['plan']['texto']);
        $this->respuestaConCorrecciones([['numero'=>3,'texto'=>$this->textoLegible(),'ilegible'=>false]],
            [['numero'=>2,'original'=>'rroquia','corregido'=>'parroquia'],['numero'=>2,'original'=>'tunciones','corregido'=>'funciones']]);
        $this->ejecutar();Http::assertSentCount(1);
        $this->assertDatabaseHas('lecturas_nube',['estado'=>'completado']);
        $request=Http::recorded()[0][0];
        $pdf=$this->paginasPdf(base64_decode($request['contents'][0]['parts'][0]['inlineData']['data'],true));
        $this->assertCount(1,$pdf);$this->assertStringContainsString('PAGINA 3',$pdf[0]);
        $despues=app(TranscripcionDocumento::class)->paginas($doc);
        $this->assertSame($antes[0],$despues[0]);
        $this->assertSame(str_replace('La rroquia solicita apoyo para sus tunciones.','La parroquia solicita apoyo para sus funciones.',$original),$despues[1]['texto']);
        $this->assertSame($this->textoLegible(),$despues[2]['texto']);
    }

    public function test_ahorro_rechaza_cambios_fuera_de_palabras_permitidas_sin_reintento_visual(): void
    {
        $doc=$this->doc();$this->activarAutomatica();
        $original=$this->textoLegible().' La rroquia solicita apoyo para sus tunciones. Número 1234567890.';
        $doc->extracciones()->update(['texto_extraido'=>$original]);$this->revisarAutomaticamente($doc);
        $this->respuestaConCorrecciones([], [['numero'=>1,'original'=>'1234567890','corregido'=>'1234567891']]);
        $this->ejecutar();
        $this->assertDatabaseHas('lecturas_nube',['estado'=>'error']);
        $this->assertSame($original,app(TranscripcionDocumento::class)->paginas($doc)[0]['texto']);
        $this->assertFalse($this->revisarAutomaticamente($doc));Http::assertSentCount(1);
        foreach(Http::recorded()[0][0]['contents'][0]['parts'] as $part)$this->assertArrayNotHasKey('inlineData',$part);
    }

    private function respuestaConCorrecciones(array $paginas,array $correcciones): void
    {
        Http::fake(['generativelanguage.googleapis.com/*'=>Http::response(['candidates'=>[['finishReason'=>'STOP',
            'content'=>['parts'=>[['text'=>json_encode(compact('paginas','correcciones'))]]]]]])]);
    }

    public function test_cobertura_optica_pendiente_envia_solo_la_pagina_con_zonas_omitidas(): void
    {
        $doc=$this->doc();$this->documentoPdf($doc,2);$this->activarAutomatica();
        $doc->extracciones()->where('numero_pagina',2)->update(['observaciones'=>'Persisten zonas de texto sin una lectura fiable; consulta el original.']);
        $paginas=app(TranscripcionDocumento::class)->paginas($doc);
        $this->assertArrayNotHasKey('cobertura_pendiente',$paginas[0]);
        $this->assertTrue($paginas[1]['cobertura_pendiente']);
        $this->assertTrue($this->revisarAutomaticamente($doc));
        $entrada=json_decode(DB::table('lecturas_nube')->value('entrada'),true);
        $this->assertSame([2],$entrada['plan']['visuales']);
        $this->assertSame([],$entrada['plan']['texto']);
        Http::assertNothingSent();
    }

    public function test_correo_ocr_sin_confirmar_muestra_advertencia_sin_exigir_revision_manual(): void
    {
        app(AjustesProcesamiento::class)->guardar(false);
        $doc=$this->doc();$this->activarAutomatica();
        $doc->extracciones()->update(['texto_extraido'=>$this->textoLegible(),'observaciones'=>'No se pudo confirmar ópticamente un correo del bloque de firma; consulta el original.']);
        $this->get(route('documentos.revision',$doc))->assertOk()->assertSee('No se pudo confirmar el correo')
            ->assertDontSee('El control local no detectó señales de errores')->assertDontSee('id="transcription-gate"',false);
        Http::assertNothingSent();
    }

    public function test_abreviatura_de_cedula_no_se_confunde_con_texto_fragmentado(): void
    {
        $revision=$this->activarAutomatica();
        $resultado=$revision->evaluar([['numero'=>1,'texto'=>$this->textoLegible()."\nC.I.: 1234567890"]]);
        $this->assertTrue($resultado['apta']);
    }

    public function test_dato_optico_incierto_no_se_aprueba_ni_envia_imagenes_por_si_solo(): void
    {
        app(AjustesProcesamiento::class)->guardar(false);
        $doc=$this->doc();$revision=$this->activarAutomatica();
        $doc->extracciones()->update(['texto_extraido'=>$this->textoLegible(),'observaciones'=>'No se pudo confirmar ópticamente el nombre del firmante; consulta el original.']);
        $paginas=app(TranscripcionDocumento::class)->paginas($doc);
        $this->assertTrue($paginas[0]['datos_pendientes']);
        $resultado=$revision->evaluar($paginas);
        $this->assertFalse($resultado['apta']);
        $this->assertContains('datos_sin_confirmar',$resultado['motivos']);
        $this->assertSame([],$resultado['plan']['visuales']);
        $this->assertSame([],$resultado['plan']['texto']);
        $this->assertFalse($this->revisarAutomaticamente($doc));
        $this->get(route('documentos.revision',$doc))->assertOk()->assertSee('Hay datos sin confirmar')
            ->assertDontSee('El control local no detectó señales de errores')->assertDontSee('id="transcription-gate"',false);
        $this->assertDatabaseCount('lecturas_nube',0);
        Http::assertNothingSent();
    }

    public function test_tabla_obliga_lectura_visual_aunque_el_texto_sea_legible(): void
    {
        $doc=$this->doc();$this->documentoPdf($doc,2);$this->activarAutomatica();
        $doc->extracciones()->where('numero_pagina',2)->update(['observaciones'=>'Se detectó una tabla con filas y columnas; requiere lectura visual para conservar su estructura.']);
        $paginas=app(TranscripcionDocumento::class)->paginas($doc);
        $resultado=app(\App\Services\RevisionAutomaticaTranscripcion::class)->evaluar($paginas);
        $this->assertSame([2],$resultado['plan']['visuales']);
        $this->assertSame([],$resultado['plan']['texto']);
        $this->assertContains('estructura_tabular',$resultado['motivos']);
        $this->assertFalse($resultado['apta']);Http::assertNothingSent();
    }

    public function test_tabla_markdown_valida_no_se_rechaza_por_sus_separadores(): void
    {
        $this->activarAutomatica();
        $table="\n| Hora | Actividad | Responsable |\n|---|---|---|\n| 09:00 | Registro de participantes | Equipo técnico |\n| 10:00 | Presentación de actividades | Gobierno parroquial |";
        $text=$this->textoLegible().$table;
        $resultado=app(\App\Services\RevisionAutomaticaTranscripcion::class)->evaluarNueva([['numero'=>1,'texto'=>$text,'ilegible'=>false]],[['numero'=>1,'texto'=>$this->textoLegible()]]);
        $this->assertNotContains('signos_inusuales',$resultado['motivos']);
        $this->assertNotContains('fragmentos_danados',$resultado['motivos']);
        $this->assertTrue($resultado['utilizable']);
    }

    public function test_errores_contextuales_solicitan_fragmentos_pero_omision_solicita_imagen(): void
    {
        $revision=$this->activarAutomatica();
        $clean=$this->textoLegible();
        $result=$revision->evaluar([['numero'=>1,'texto'=>$clean.' El cumplimiento de log componentes.'],
            ['numero'=>2,'texto'=>"ASUNTO: Apoyo para la ejecución del\nDe mi consideración:\n".$clean]]);
        $this->assertSame([1],$result['plan']['texto']);
        $this->assertSame([2],$result['plan']['visuales']);
        $after=$revision->evaluarNueva([['numero'=>2,'texto'=>"ASUNTO: Apoyo para la ejecución del\nDe mi consideración:\n".$clean]],[]);
        $this->assertFalse($after['apta']);$this->assertFalse($after['utilizable']);
        Http::assertNothingSent();
    }

    public function test_codigo_mixto_por_si_solo_no_consume_consulta(): void
    {
        $revision=$this->activarAutomatica();
        $result=$revision->evaluar([['numero'=>1,'texto'=>"OFICIO N° ABCD1-428-2029\n".$this->textoLegible()]]);
        $this->assertFalse($result['apta']);
        $this->assertSame([],$result['plan']['visuales']);$this->assertSame([],$result['plan']['texto']);
        Http::assertNothingSent();
    }

    public function test_discrepancia_optica_del_codigo_requiere_la_imagen_de_esa_pagina(): void
    {
        $doc=$this->doc();$revision=$this->activarAutomatica();
        $doc->extracciones()->update(['observaciones'=>'Hay discrepancias ópticas en el identificador del documento; requiere contraste visual.']);
        $pages=app(TranscripcionDocumento::class)->paginas($doc);
        $this->assertTrue($pages[0]['identificador_discrepante']);
        $result=$revision->evaluar($pages);
        $this->assertSame([1],$result['plan']['visuales']);$this->assertSame([],$result['plan']['texto']);
        Http::assertNothingSent();
    }

    public function test_hora_y_asunto_deteriorados_no_se_aceptan_como_detalles_textuales(): void
    {
        $revision=$this->activarAutomatica();
        $text="ASUNTO: Seguimiento de\n\n".$this->textoLegible()."\nA las 11100 am.\ncon Atentamente,\npersonaejemploQqmail.com";
        $pages=[['numero'=>1,'texto'=>$text]];
        $result=$revision->evaluar($pages);
        $this->assertSame([1],$result['plan']['visuales']);$this->assertSame([],$result['plan']['texto']);
        $this->assertContains('hora_deteriorada',$result['motivos']);$this->assertContains('bloque_incompleto',$result['motivos']);
        $after=$revision->evaluarNueva($pages,$pages);
        $this->assertFalse($after['apta']);$this->assertFalse($after['utilizable']);Http::assertNothingSent();
    }

    public function test_aviso_real_de_cobertura_del_procesador_no_se_pierde(): void
    {
        $doc=$this->doc();$revision=$this->activarAutomatica();
        $doc->extracciones()->update(['observaciones'=>'Persisten posibles zonas sin transcribir; coteja la página completa con el original.']);
        $pages=app(TranscripcionDocumento::class)->paginas($doc);
        $this->assertTrue($pages[0]['cobertura_pendiente']);
        $result=$revision->evaluar($pages);
        $this->assertSame([1],$result['plan']['visuales']);
        $this->assertSame([],$result['plan']['texto']);Http::assertNothingSent();
    }

    public function test_respuesta_incompleta_conserva_diagnostico_y_no_cambia_transcripcion(): void
    {
        $doc=$this->doc();$before=app(TranscripcionDocumento::class)->paginas($doc)[0]['texto'];
        $this->decision($doc,'mejorar')->assertRedirect();
        $this->respuesta([]);$this->ejecutar();
        $run=DB::table('lecturas_nube')->first();$data=json_decode($run->resultado,true);
        $this->assertSame('error',$run->estado);
        $this->assertSame([],$data['respuesta_rechazada']['paginas']);
        $this->assertContains('paginas',$data['diagnostico']['campos_invalidos']);
        $this->assertSame($before,app(TranscripcionDocumento::class)->paginas($doc)[0]['texto']);Http::assertSentCount(1);
    }

    public function test_logotipo_devuelto_por_la_nube_no_vuelve_a_la_lectura(): void
    {
        $doc=$this->doc();$this->decision($doc,'mejorar')->assertRedirect();
        $body="OFICIO No ABC-2029-001\nCiudad Nueva, 4 de mayo de 2029\n".$this->textoLegible();
        $this->respuesta([['numero'=>1,'texto'=>"Ciudad Nueva\nMUNICIPIO\n".$body,'ilegible'=>false]]);
        $this->ejecutar();
        $run=DB::table('lecturas_nube')->first();
        $this->assertSame('completado',$run->estado,$run->error??'');
        $this->assertSame($body,app(TranscripcionDocumento::class)->paginas($doc)[0]['texto']);
        $data=json_decode(DB::table('lecturas_nube')->value('resultado'),true);
        $this->assertSame("Ciudad Nueva\nMUNICIPIO\n".$body,$data['limpiezas_locales'][0]['texto_anterior']);
        Http::assertSentCount(1);
    }

    public function test_retirar_periodo_y_telefonos_del_pie_no_parece_perdida_de_cifras_del_cuerpo(): void
    {
        $revision=$this->activarAutomatica();$body=$this->textoLegible();
        $footer="\nAdministración 2024 - 2028\ncontacto@ejemplo.org Gobierno local 2345 123 - 2345 456 www.ejemplo.org/";
        $result=$revision->evaluarNueva([['numero'=>1,'texto'=>$body]],[['numero'=>1,'texto'=>$body.$footer]]);
        $this->assertNotContains('cifras_distintas',$result['motivos']);$this->assertTrue($result['utilizable']);
        Http::assertNothingSent();
    }

    public function test_bloques_del_oficio_cortados_no_se_aprueban_por_un_cuerpo_legible(): void
    {
        $revision=$this->activarAutomatica();
        $text="ngeniera\nPersona Apellido\nPRESIDENTA DEL GAD PARROQU\nPresente.\nDe mi consideración.\n".$this->textoLegible()."\nAtentamente;\nme Aa\n";
        $pages=[['numero'=>1,'texto'=>$text]];$result=$revision->evaluar($pages);
        $this->assertFalse($result['apta']);$this->assertSame([1],$result['plan']['visuales']);
        $this->assertContains('bloque_incompleto',$result['motivos']);$this->assertContains('firma_incompleta',$result['motivos']);
        $this->assertContains('fecha_no_detectada',$result['motivos']);
        $this->assertFalse($revision->evaluarNueva($pages,$pages)['utilizable']);Http::assertNothingSent();
    }

    public function test_fecha_ausente_por_si_sola_no_inventa_fecha_ni_envia_imagen(): void
    {
        $revision=$this->activarAutomatica();
        $text="Ingeniera\nPersona Apellido\nPresente.\nDe mi consideración.\n".$this->textoLegible()."\nAtentamente,\nAna Paz";
        $pages=[['numero'=>1,'texto'=>$text]];$result=$revision->evaluar($pages);
        $this->assertFalse($result['apta']);$this->assertSame([],$result['plan']['visuales']);$this->assertSame([],$result['plan']['texto']);
        $this->assertTrue($revision->evaluarNueva($pages,$pages)['utilizable']);Http::assertNothingSent();
    }

    public function test_listado_espera_mejora_y_metadatos_aunque_la_lectura_no_este_confirmada(): void
    {
        $doc=$this->doc();$this->decision($doc,'mejorar')->assertRedirect();
        $url=route('documentos.estados',['uuids'=>[$doc->uuid]]);
        DB::table('metadatos_documentales')->where('documento_id',$doc->id)->update(['estado'=>'completado']);
        foreach(['en_cola','procesando'] as $state){
            DB::table('lecturas_nube')->where('documento_id',$doc->id)->update(['estado'=>$state]);
            $this->getJson($url)->assertOk()->assertJsonPath('documentos.0.listo_revision',false)
                ->assertJsonPath('documentos.0.estado_general','procesando')
                ->assertJsonPath('documentos.0.estado_etiqueta','Revisando transcripción');
            $html=$this->get(route('documentos.index'))->assertOk()->getContent();
            $dom=new \DOMDocument();@$dom->loadHTML($html);$xpath=new \DOMXPath($dom);
            $this->assertSame(0,$xpath->query('//a[@data-review and not(@hidden)]')->length);
        }
        DB::table('lecturas_nube')->where('documento_id',$doc->id)->update(['estado'=>'descartado']);
        foreach(['en_cola','procesando'] as $state){
            DB::table('metadatos_documentales')->where('documento_id',$doc->id)->update(['estado'=>$state]);
            $this->getJson($url)->assertJsonPath('documentos.0.listo_revision',false)
                ->assertJsonPath('documentos.0.estado_etiqueta','Preparando datos');
        }
        DB::table('metadatos_documentales')->where('documento_id',$doc->id)->update(['estado'=>'requiere_revision']);
        $this->getJson($url)->assertJsonPath('documentos.0.listo_revision',true)
            ->assertJsonPath('documentos.0.estado_general','completado')
            ->assertJsonPath('documentos.0.estado_etiqueta','Listo');
        Http::assertNothingSent();
    }

    public function test_listado_no_usa_metadatos_anteriores_si_hay_nuevo_analisis_activo(): void
    {
        $doc=$this->doc();$url=route('documentos.estados',['uuids'=>[$doc->uuid]]);
        app(\App\Services\ColaClasificacion::class)->encolar($doc);
        DB::table('metadatos_documentales')->where('documento_id',$doc->id)->update(['estado'=>'completado']);
        $this->getJson($url)->assertJsonPath('documentos.0.listo_revision',false)
            ->assertJsonPath('documentos.0.estado_etiqueta','Preparando datos');
        DB::table('ejecuciones_clasificacion')->where('documento_id',$doc->id)->update(['estado'=>'completado']);
        $this->getJson($url)->assertJsonPath('documentos.0.listo_revision',true);
        Http::assertNothingSent();
    }

}
