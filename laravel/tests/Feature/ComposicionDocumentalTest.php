<?php

namespace Tests\Feature;

use App\Exceptions\ProcesamientoFallido;
use App\Jobs\ProcesarDocumento;
use App\Models\DocumentoPrueba;
use App\Models\User;
use App\Services\ComposicionDocumental;
use App\Services\ProcesadorDocumental;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ComposicionDocumentalTest extends TestCase
{
    use RefreshDatabase;

    private const OFICIO = "Ibarra, 2 de abril de 2026\nOficio Nro. GADIM-2026-0123-O\nSeñor Presidente\nPresente.\nDe mi consideración:\nSolicito de la manera más comedida su apoyo con maquinaria para rehabilitar la vía.\nAtentamente,\nMaría López";

    private const INVITACION = "INVITACIÓN\nLa comunidad tiene el honor de invitar a usted a la inauguración del coliseo\nLugar: plaza central\nHora: 10h00";

    private const CONTINUACION = "con el propósito de atender a las familias del sector, tal como se detalló en la reunión anterior.";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('documentos');
        Http::preventStrayRequests();
        config(['documentos.processor_token' => str_repeat('t', 64), 'documentos.processor_url' => 'http://127.0.0.1:8002']);
        app(\App\Services\AjustesProcesamiento::class)->guardarProveedor('gemini', 'gemini-3.5-flash-lite', 'clave-ficticia-de-pruebas');
    }

    public function test_detecta_el_tipo_de_cada_pagina_y_agrupa_las_continuaciones(): void
    {
        $servicio = app(ComposicionDocumental::class);
        $mixto = $servicio->analizar([1 => self::OFICIO, 2 => self::CONTINUACION, 3 => self::INVITACION]);
        $this->assertTrue($mixto['mixto']);
        $this->assertSame([['tipo' => 'oficio', 'paginas' => [1, 2]], ['tipo' => 'invitacion', 'paginas' => [3]]], $mixto['segmentos']);
        $this->assertSame('continuacion', $mixto['paginas'][1]['origen']);

        // Carta que invita a un acto ceremonial y su tarjeta: todo es invitación, no hay mezcla.
        $carta = "Oficio N°509 -2026- PR.\nPresente.\nDe mi consideración:\nTengo el honor de invitar a usted a los actos conmemorativos del aniversario, el jueves a las 10h00.\nAtentamente,";
        $solo = $servicio->analizar([1 => $carta, 2 => self::INVITACION]);
        $this->assertFalse($solo['mixto']);
        $this->assertSame('invitacion', $solo['segmentos'][0]['tipo']);

        $this->assertFalse($servicio->analizar([1 => self::OFICIO, 2 => self::CONTINUACION])['mixto']);
    }

    public function test_mixto_encola_separacion_automatica_sin_pedir_una_decision(): void
    {
        Bus::fake();$doc=$this->procesar([self::OFICIO,self::INVITACION]);
        Bus::assertDispatched(\App\Jobs\SepararDocumentoCompuesto::class,1);
        Bus::assertNotDispatched(\App\Jobs\ClasificarDocumento::class);
        $this->actingAs($this->admin())->get(route('documentos.revision',$doc))->assertOk()
            ->assertSee('Se están separando los documentos independientes')->assertDontSee('Guardar todo como oficio');
        Bus::assertDispatched(\App\Jobs\SepararDocumentoCompuesto::class,1);
        $this->getJson(route('documentos.estados',['uuids'=>[$doc->uuid]]))->assertOk();
        $this->post(route('documentos.metadatos.guardar',$doc),['revision_id'=>null,'comision'=>'Vialidad','tipo_movimiento'=>'Recibido','composicion'=>'oficio'])->assertSessionHasErrors('composicion');
        $this->assertDatabaseCount('archivos_documentales',0);
    }

    private function separadorFalso(bool $fallar=false): ComposicionDocumental
    {
        $s=new class($fallar) extends ComposicionDocumental {
            public array $llamadas=[];
            public function __construct(private bool $fallar) {}
            protected function extraerPaginas(string $archivo,array $paginas,int $total): string {
                $this->llamadas[]=[$paginas,$total];
                if($this->fallar && count($this->llamadas)===2)throw new \RuntimeException('fallo simulado');
                return "%PDF-1.4\npaginas ".implode(',',$paginas)."\n%%EOF\n";
            }
        };
        $this->app->instance(ComposicionDocumental::class,$s);return $s;
    }

    public function test_separa_en_dos_instancias_con_datos_pdf_y_navegacion_independientes(): void
    {
        Bus::fake();$doc=$this->procesar([self::OFICIO,self::CONTINUACION,self::INVITACION]);
        $this->marcarClasificado($doc);$doc=$doc->fresh();
        $anterior=$doc->ruta_pdf;$codigo=DB::table('metadatos_documentales')->where('documento_id',$doc->id)->value('codigo_sistema');
        $s=$this->separadorFalso();$partes=$s->separarAutomaticamente($doc);
        $this->assertSame([[[1,2],3],[[3],3]],$s->llamadas);
        $this->assertCount(2,$partes);$this->assertSame($doc->id,$partes[0]->id);
        $this->assertSame('documento',$partes[0]->tipo_registro);$this->assertSame('invitacion',$partes[1]->tipo_registro);
        $this->assertSame(2,$partes[0]->numero_paginas);$this->assertSame(1,$partes[1]->numero_paginas);
        $this->assertSame([1,2],$partes[0]->composicion['paginas_origen']);
        $this->assertSame([3],$partes[1]->composicion['paginas_origen']);
        $this->assertSame(self::INVITACION,$partes[1]->extracciones()->first()->texto_extraido);
        $this->assertSame($codigo,DB::table('metadatos_documentales')->where('documento_id',$doc->id)->value('codigo_sistema'));
        Storage::disk('documentos')->assertExists($anterior);
        Storage::disk('documentos')->assertExists($partes[0]->composicion['respaldo']);
        $this->assertNotSame($partes[0]->ruta_pdf,$partes[1]->ruta_pdf);
        $this->actingAs($this->admin());
        foreach($partes as $p){
            $this->get(route('documentos.pdf',$p))->assertOk()->assertHeader('Content-Type','application/pdf');
            $this->get(route('documentos.original',$p))->assertOk();
        }
        $this->assertCount(2,$s->separarAutomaticamente($doc->fresh()));
        $this->assertDatabaseCount('documentos_prueba',2);
        $this->assertNotSoftDeleted($doc);
        $this->marcarClasificado($partes[0]);
        $this->actingAs($this->admin())->get(route('documentos.revision',$partes[0]))->assertOk()
            ->assertSee('1 de 2')->assertSee(route('documentos.revision',$partes[1]))
            ->assertSee('Datos del documento')->assertDontSee('Guardar todo como oficio');
        $this->get(route('documentos.revision',$partes[1]))->assertOk()->assertSee('2 de 2')->assertSee(route('documentos.revision',$partes[0]));
        Bus::assertDispatched(\App\Jobs\AnalizarInvitacion::class,1);
    }

    public function test_no_fusiona_oficios_separados_por_otra_pieza_y_revierte_si_falla(): void
    {
        Bus::fake();$doc=$this->procesar([self::OFICIO,self::INVITACION,self::OFICIO]);
        $ruta=$doc->ruta_pdf;$archivos=Storage::disk('documentos')->allFiles();
        try {$this->separadorFalso(true)->separarAutomaticamente($doc);$this->fail('Debió fallar');}
        catch(\RuntimeException $e){$this->assertSame('fallo simulado',$e->getMessage());}
        $this->assertDatabaseCount('documentos_prueba',1);$this->assertSame(3,$doc->fresh()->numero_paginas);
        $this->assertSame($ruta,$doc->fresh()->ruta_pdf);$this->assertSame($archivos,Storage::disk('documentos')->allFiles());
        $s=$this->separadorFalso();$p=$s->separarAutomaticamente($doc->fresh());
        $this->assertCount(3,$p);
        $this->assertSame([1],$p[0]->composicion['paginas_origen']);
        $this->assertSame([2],$p[1]->composicion['paginas_origen']);
        $this->assertSame([3],$p[2]->composicion['paginas_origen']);
        $this->assertSame(1,$p[0]->extracciones()->count());
    }

    public function test_separa_varios_oficios_del_mismo_tipo_conservando_continuaciones_y_codigos_propios(): void
    {
        Bus::fake();
        $otro=str_replace('GADIM-2026-0123-O','GADIM-2026-0124-O',self::OFICIO);
        $doc=$this->procesar([self::OFICIO,self::CONTINUACION,$otro,self::CONTINUACION]);
        $this->assertFalse($doc->composicion['mixto']);
        $this->assertTrue($doc->composicion['documentos_multiples']);
        Bus::assertDispatched(\App\Jobs\SepararDocumentoCompuesto::class,1);
        Bus::assertNotDispatched(\App\Jobs\ClasificarDocumento::class);
        $s=$this->separadorFalso();$p=$s->separarAutomaticamente($doc);
        $this->assertCount(2,$p);
        $this->assertSame([1,2],$p[0]->composicion['paginas_origen']);
        $this->assertSame([3,4],$p[1]->composicion['paginas_origen']);
        $this->assertStringContainsString('0124',$p[1]->extracciones()->first()->texto_extraido);
        $this->assertDatabaseCount('metadatos_documentales',2);
        $this->assertNotSame($p[0]->uuid,$p[1]->uuid);
    }

    public function test_repetir_el_codigo_en_una_cabecera_no_corta_la_continuacion(): void
    {
        $c=app(ComposicionDocumental::class)->analizar([1=>self::OFICIO,2=>"Oficio Nro. GADIM-2026-0123-O\n".self::CONTINUACION]);
        $this->assertFalse($c['documentos_multiples']);
        $this->assertSame([1,2],$c['segmentos'][0]['paginas']);
    }

    public function test_una_carga_que_empieza_con_invitacion_crea_todos_los_destinos_sin_reutilizar_el_oficio(): void
    {
        Bus::fake();
        $otra="INVITACIÓN\nInvitamos a la feria de semillas y productos agrícolas.\nLugar: plaza de productores\nHora: 15h30";
        $doc=$this->procesar([self::INVITACION,$otra,self::OFICIO,self::CONTINUACION]);
        $s=$this->separadorFalso();$p=$s->separarAutomaticamente($doc);
        $this->assertCount(3,$p);
        $this->assertSame($doc->id,$p[0]->id);
        $this->assertSame(['invitacion','invitacion','documento'],array_map(fn($d)=>$d->tipo_registro,$p));
        $this->assertSame([[1],[2],[3,4]],array_map(fn($d)=>$d->composicion['paginas_origen'],$p));
        $this->assertDatabaseCount('metadatos_documentales',3);
        $this->assertDatabaseMissing('metadatos_documentales',['documento_id'=>$p[0]->id,'componente'=>'documento']);
        $this->assertDatabaseHas('metadatos_documentales',['documento_id'=>$p[2]->id,'componente'=>'documento']);
        Bus::assertDispatched(\App\Jobs\AnalizarInvitacion::class,2);
    }

    public function test_separa_cartas_sin_numero_y_no_separa_por_referencias_a_otro_oficio(): void
    {
        $a="Imantag, 2 de abril de 2026\nSeñora Presidenta\nPresente.\nDe mi consideración:\nSolicito apoyo con maquinaria.\nAtentamente,";
        $b="Señor Director\nPresente.\nAsunto: Solicitud de equipos\nDe mi consideración:\nSolicitamos la compra de computadoras.\nAtentamente,";
        $continuacion="Según el oficio Nro. ABC-567-2026 citado en antecedentes, corresponde preparar el informe.\nAtentamente,";
        $c=app(ComposicionDocumental::class)->analizar([1=>$a,2=>$continuacion,3=>$b]);
        $this->assertSame([['tipo'=>'oficio','paginas'=>[1,2]],['tipo'=>'oficio','paginas'=>[3]]],$c['segmentos']);
    }

    public function test_cierre_de_invitacion_no_se_reclasifica_como_un_oficio_independiente(): void
    {
        $c=app(ComposicionDocumental::class)->analizar([1=>self::INVITACION,2=>"Esperamos contar con su presencia.\nAtentamente,\nEl comité organizador"]);
        $this->assertSame([['tipo'=>'invitacion','paginas'=>[1,2]]],$c['segmentos']);
    }

    public function test_invitaciones_de_eventos_distintos_se_separan_y_carta_del_mismo_evento_se_conserva(): void
    {
        $a="INVITACIÓN\nEl Centro Cultural invita al Festival Internacional de Teatro Comunitario.\nFecha: 12 de mayo de 2026\nLugar: Auditorio";
        $b="INVITACIÓN\nLa Asociación invita al encuentro de productores para la feria de semillas y cosechas.\nFecha: 25 de junio de 2026\nLugar: Plaza";
        $carta="Oficio N° 123-2026\nPresente.\nDe mi consideración:\nTenemos el honor de invitar a usted al Festival Internacional de Teatro Comunitario del Centro Cultural, a celebrarse el 12 de mayo de 2026 en el auditorio.\nAtentamente,";
        $c=app(ComposicionDocumental::class)->analizar([1=>$a,2=>$carta,3=>$b]);
        $this->assertTrue($c['documentos_multiples']);
        $this->assertFalse($c['mixto']);
        $this->assertSame([['tipo'=>'invitacion','paginas'=>[1,2]],['tipo'=>'invitacion','paginas'=>[3]]],$c['segmentos']);
    }

    public function test_las_partes_separadas_conservan_el_tipo_elegido_al_procesarse(): void
    {
        Bus::fake();
        // Una parte de invitación se convierte aunque su texto no lo indique por sí solo.
        $invitacion = $this->procesar([self::CONTINUACION], ['tipo_forzado' => 'invitacion', 'origen_uuid' => (string) Str::uuid(), 'paginas_origen' => [2], 'movimiento' => 'Recibido']);
        $this->assertSame('invitacion', $invitacion->tipo_registro);
        $meta = DB::table('metadatos_documentales')->where('documento_id', $invitacion->id)->where('componente', 'invitacion')->first();
        $this->assertSame('Recibido', json_decode($meta->automaticos, true)['tipo_movimiento']);
        // Una parte de oficio no se convierte aunque mencione una invitación.
        $oficio = $this->procesar([self::INVITACION], ['tipo_forzado' => 'oficio', 'origen_uuid' => (string) Str::uuid(), 'paginas_origen' => [1]]);
        $this->assertSame('documento', $oficio->tipo_registro);
        $this->assertFalse(app(ComposicionDocumental::class)->pendiente($oficio));
    }

    public function test_una_nueva_lectura_ocr_sustituye_la_lectura_de_gemini_anterior(): void
    {
        Bus::fake();
        // La lectura OCR mejorada ya no trae ruido; solo la lectura de Gemini anterior lo conserva.
        $doc = $this->procesar([self::OFICIO]);
        DB::table('lecturas_nube')->insert(['solicitud' => (string) Str::uuid(), 'documento_id' => $doc->id, 'estado' => 'completado',
            'modelo' => 'gemini-3.5-flash-lite', 'huella_origen' => str_repeat('a', 64), 'entrada' => '{}',
            'resultado' => json_encode(['paginas' => [['numero' => 1, 'texto' => self::OFICIO."\nAS Ve A Y A y 102", 'ilegible' => false]]]),
            'created_at' => now(), 'updated_at' => now()]);
        $this->assertMatchesRegularExpression('/AS\s+Ve\s+A/u', app(\App\Services\TranscripcionDocumento::class)->paginas($doc)[0]['texto']);

        // Se vuelve a leer con el OCR mejorado: la lectura de Gemini anterior queda sustituida.
        app(\App\Services\ColaDocumental::class)->encolar($doc->fresh());
        (new ProcesarDocumento($doc->id, $doc->fresh()->solicitud_uuid))->handle(app(ProcesadorDocumental::class));
        $nuevo = $doc->fresh();
        $this->assertSame('completado', $nuevo->estado_procesamiento, (string) $nuevo->error_procesamiento);
        $this->assertDatabaseMissing('lecturas_nube', ['documento_id' => $doc->id, 'estado' => 'completado']);
        $pagina = app(\App\Services\TranscripcionDocumento::class)->paginas($nuevo)[0];
        $this->assertSame('ocr', $pagina['origen']);
        $this->assertDoesNotMatchRegularExpression('/AS\s+Ve\s+A/u', $pagina['texto']);
    }

    private function admin(): User
    {
        return User::factory()->create(['rol' => 'administrador']);
    }

    private function marcarClasificado(DocumentoPrueba $doc, string $movimiento = 'Recibido'): void
    {
        DB::table('metadatos_documentales')->where('documento_id', $doc->id)->where('componente', 'documento')->update([
            'estado' => 'requiere_revision', 'updated_at' => now(),
            'automaticos' => json_encode(['comision' => 'Vialidad', 'tipo_movimiento' => $movimiento, 'tipo_documental' => 'Oficio']),
        ]);
        DB::table('ejecuciones_clasificacion')->where('documento_id', $doc->id)->update(['estado' => 'completado']);
        // La persona ya confirmó la transcripción; los datos del documento quedan visibles.
        app(\App\Services\TranscripcionDocumento::class)->confirmar($doc->fresh(), null);
    }

    /** @param  list<string>  $textos */
    private function procesar(array $textos, ?array $composicion = null): DocumentoPrueba
    {
        $file = UploadedFile::fake()->image('carga.png', 40, 40);
        $bytes = file_get_contents($file->getRealPath());
        $uuid = (string) Str::uuid();
        Storage::disk('documentos')->put('originales/'.$uuid.'.png', $bytes);
        $doc = DocumentoPrueba::create(['uuid' => $uuid, 'nombre_original' => 'carga.png', 'tipo_archivo' => 'png',
            'tamano_bytes' => strlen($bytes), 'hash_sha256' => hash('sha256', $bytes), 'ruta_privada' => 'originales/'.$uuid.'.png',
            'estado_procesamiento' => 'pendiente', 'fecha_carga' => now(), 'solicitud_uuid' => Str::uuid(), 'modo_ocr' => 'automatico',
            'composicion' => $composicion]);
        app(\App\Services\MetadatosDocumentales::class)->inicializar($doc, null);
        $paginas = [];
        foreach ($textos as $i => $texto) {
            $paginas[] = ['numero' => $i + 1, 'metodo' => 'ocr', 'texto' => $texto, 'duracion_ms' => 10, 'observaciones' => [],
                'variantes_ocr' => [['modo' => 'original', 'texto' => $texto, 'duracion_ms' => 5, 'operaciones' => []],
                    ['modo' => 'preprocesado', 'texto' => $texto, 'duracion_ms' => 5, 'operaciones' => ['gris']]]];
        }
        $resultado = ['estado' => 'completado', 'numero_paginas' => count($textos), 'duracion_total_ms' => 30,
            'texto_completo' => implode("\f", $textos), 'paginas' => $paginas];
        $path = tempnam(sys_get_temp_dir(), 'imantag-test-');
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('resultado.json', json_encode($resultado));
        $zip->addFromString('documento.pdf', "%PDF-1.4\nPDF sintetico\n%%EOF\n");
        $zip->close();
        Http::fake(['*' => Http::response(file_get_contents($path), 200, ['Content-Type' => 'application/zip'])]);
        unlink($path);
        try {
            (new ProcesarDocumento($doc->id, $doc->solicitud_uuid))->handle(app(ProcesadorDocumental::class));
        } catch (ProcesamientoFallido) {
        }
        $doc = $doc->fresh();
        $this->assertSame('completado', $doc->estado_procesamiento, (string) $doc->error_procesamiento);

        return $doc;
    }
}
