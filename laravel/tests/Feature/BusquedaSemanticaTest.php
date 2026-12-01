<?php
namespace Tests\Feature;
use App\Jobs\IndexarDocumento;
use App\Models\DocumentoPrueba;
use App\Models\User;
use App\Services\BusquedaSemantica;
use App\Services\MetadatosDocumentales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;
class BusquedaSemanticaTest extends TestCase
{
    use RefreshDatabase;
    /** Vectores fijos para consultas concretas: permiten simular similitudes bajas. */
    private array $consultas=[];
    public function test_notificaciones_respetan_comisiones_de_consulta_incluso_si_el_aviso_ya_existia(): void {
        $u=User::factory()->create(['rol'=>'consulta','comisiones_consulta'=>['Vialidad']]);
        $via=$this->doc();$ambiente=$this->doc();
        DB::table('archivos_documentales')->where('documento_id',$ambiente->id)->update(['comision'=>'Ambiente']);
        $this->indexar($via);$this->indexar($ambiente);
        $this->actingAs($u)->get(route('notificaciones'))->assertOk()->assertJsonPath('pendientes',1)->assertJsonCount(1,'items')->assertJsonPath('items.0.url',route('archivo.ver',$via));
        $prohibido=DB::table('avisos_busqueda')->where('usuario_id',$u->id)->where('documento_id',$ambiente->id)->value('id');
        $this->postJson(route('notificaciones.leidas'),['ids'=>[$prohibido]])->assertNoContent();
        $this->assertDatabaseHas('avisos_busqueda',['id'=>$prohibido,'leido_at'=>null]);
        $u->comisiones_consulta=['Ambiente'];$u->save();
        $this->get(route('notificaciones'))->assertJsonPath('items.0.url',route('archivo.ver',$ambiente))->assertJsonCount(1,'items');
    }
    public function test_notificaciones_solo_al_terminar_indice_y_lectura_por_usuario(): void {
        $usuario=auth()->user();$otro=User::factory()->create(['rol'=>'consulta']);
        $inactivo=User::factory()->create(['activo'=>false]);
        $d=$this->doc();
        $this->get(route('notificaciones'))->assertOk()->assertJsonPath('pendientes',0);
        $this->indexar($d);
        $r=$this->get(route('notificaciones'))->assertOk()->assertJsonPath('pendientes',1)
            ->assertJsonPath('items.0.url',route('archivo.ver',$d));
        $id=$r->json('items.0.id');
        $this->indexar($d); // Reintentar el mismo contenido no duplica el aviso.
        $this->assertDatabaseCount('avisos_busqueda',2);
        $this->assertDatabaseMissing('avisos_busqueda',['usuario_id'=>$inactivo->id]);
        $this->postJson(route('notificaciones.leidas'),['ids'=>[$id]])->assertNoContent();
        $this->get(route('notificaciones'))->assertJsonPath('pendientes',0);
        $this->actingAs($otro)->get(route('notificaciones'))->assertJsonPath('pendientes',1);
        $ajeno=DB::table('avisos_busqueda')->where('usuario_id',$otro->id)->value('id');
        $this->actingAs($usuario)->postJson(route('notificaciones.leidas'),['ids'=>[$ajeno]])->assertNoContent();
        $this->assertDatabaseHas('avisos_busqueda',['id'=>$ajeno,'leido_at'=>null]);
        $s=app(BusquedaSemantica::class);$s->encolar($d->id);
        $this->get(route('notificaciones'))->assertJsonPath('pendientes',0)->assertJsonCount(0,'items');
        $this->indexar($d);$d->delete();
        $this->get(route('notificaciones'))->assertJsonCount(0,'items');
    }
    public function test_indice_sin_texto_y_fallo_no_crean_notificaciones(): void {
        $d=$this->doc('');$this->indexar($d);
        $this->assertDatabaseCount('avisos_busqueda',0);
        $d=$this->doc();$s=app(BusquedaSemantica::class);$s->encolar($d->id);
        Http::swap(new \Illuminate\Http\Client\Factory);Http::preventStrayRequests();
        Http::fake(['*/api/tags'=>Http::response([],503)]);
        try {$s->indexar($d->id,DB::table('indices_busqueda')->where('documento_id',$d->id)->value('solicitud'));}
        catch(\RuntimeException) {}
        $this->assertDatabaseCount('avisos_busqueda',0);
    }
    public function test_pendientes_busca_con_todos_los_filtros_sin_exponerlos_a_consulta(): void {
        $d=$this->doc();$archivado=$this->doc();
        DB::table('archivos_documentales')->where('documento_id',$d->id)->delete();
        DB::table('metadatos_documentales')->where('documento_id',$d->id)->update(['automaticos'=>json_encode([
            'comision'=>'Vialidad','tipo_movimiento'=>'Recibido','comunidad'=>'Perafán','fecha_documento'=>'2026-10-20',
        ])]);
        $this->indexar($d);$this->indexar($archivado);
        $filtros=['ubicacion'=>'pendientes','modo'=>'inteligente','q'=>'caminos','comision'=>'Vialidad',
            'movimiento'=>'Recibido','comunidad'=>'Perafán','desde'=>'2026-10-01','hasta'=>'2026-10-31'];
        $this->get(route('gestion-documental',$filtros))->assertOk()->assertSee($d->fresh()->codigo_visible)
            ->assertDontSee($archivado->fresh()->codigo_visible)->assertSee('id="archive-mode"',false)
            ->assertSee(route('documentos.revision',['documento'=>$d->uuid,'pagina'=>1]));
        foreach(['comision'=>'Ambiente','movimiento'=>'Enviado','comunidad'=>'__sin__','desde'=>'2026-10-21','hasta'=>'2026-10-19'] as $campo=>$valor) {
            $this->get(route('gestion-documental',array_replace($filtros,[$campo=>$valor])))->assertOk()
                ->assertDontSee($d->fresh()->codigo_visible);
        }
        $this->get(route('gestion-documental',['modo'=>'inteligente','q'=>'caminos']))->assertOk()->assertDontSee($d->fresh()->codigo_visible);
        $this->actingAs(User::factory()->create(['rol'=>'consulta']))
            ->get(route('gestion-documental',$filtros))->assertForbidden();
    }
    protected function setUp(): void {
        parent::setUp();$this->actingAs(User::factory()->create());Bus::fake();
        Http::preventStrayRequests();Http::fake([
            '*/api/tags'=>Http::response(['models'=>[['name'=>'embeddinggemma:300m','digest'=>str_repeat('a',64)]]]),
            '*/api/embed'=>function($r){$v=[];foreach($r['input'] as $t){
                $fijo=null;foreach($this->consultas as $texto=>$vector)if(str_contains($t,'query: '.$texto))$fijo=$vector;
                $v[]=array_pad($fijo??(str_contains($t,'fútbol')?[0,1]:[1,0]),768,0);
            }return Http::response(['embeddings'=>$v]);},
        ]);
    }
    private function doc(string $texto='Solicitud de maquinaria para mantener la vía.',string $comision='Vialidad'): DocumentoPrueba {
        $uuid=(string)Str::uuid();$d=DocumentoPrueba::create(['uuid'=>$uuid,'nombre_original'=>'Documento '.$uuid.'.pdf','tipo_archivo'=>'pdf','ruta_privada'=>'originales/'.$uuid,
            'hash_sha256'=>hash('sha256',$uuid),'tamano_bytes'=>1,'numero_paginas'=>1,'estado_procesamiento'=>'completado','fecha_carga'=>now()]);
        $d->extracciones()->create(['numero_pagina'=>1,'texto_extraido'=>$texto,'metodo_extraccion'=>'digital','duracion_ms'=>1]);
        app(MetadatosDocumentales::class)->inicializar($d,null);
        $this->post(route('documentos.metadatos.guardar',$d),['revision_id'=>null,'comision'=>$comision,'tipo_movimiento'=>'Recibido'])->assertSessionHasNoErrors();return $d;
    }
    private function indexar(DocumentoPrueba $d): void {
        $s=app(BusquedaSemantica::class);$s->encolar($d->id);$s->indexar($d->id,DB::table('indices_busqueda')->where('documento_id',$d->id)->value('solicitud'));
    }
    public function test_busca_por_vectores_y_devuelve_evidencia_con_filtros_y_consulta(): void {
        $d=$this->doc();$otro=$this->doc('Partido de fútbol comunitario.','Sociocultura');$this->indexar($d);$this->indexar($otro);
        $r=$this->get(route('gestion-documental',['modo'=>'inteligente','q'=>'reparar caminos']))->assertOk()->assertSee('Texto automático sin revisar');
        $this->assertSame($d->id,array_key_first($r->viewData('coincidencias')));
        $this->get(route('gestion-documental',['modo'=>'inteligente','q'=>'reparar caminos','comision'=>'Vialidad']))->assertSee($d->fresh()->codigo_visible)->assertDontSee($otro->fresh()->codigo_visible);
        $this->actingAs(User::factory()->create(['rol'=>'consulta']))->get(route('gestion-documental',['modo'=>'inteligente','q'=>'reparar caminos']))->assertOk()->assertSee('Ver página relacionada');
    }
    public function test_normal_no_busca_ocr_y_no_consulta_ia(): void {
        $this->doc('secretoexclusivodelcontenido');Http::fake();
        $this->get(route('gestion-documental',['q'=>'secretoexclusivodelcontenido']))->assertOk()->assertViewHas('documentos',fn($p)=>$p->total()===0);Http::assertNothingSent();
    }
    public function test_texto_corregido_invalida_indice_y_se_prioriza_tras_confirmar(): void {
        $d=$this->doc();$this->indexar($d);
        $this->post(route('documentos.referencia',$d),['numero_pagina'=>1,'texto_referencia'=>'Texto humano corregido sobre riego.','revision'=>null])->assertSessionHasNoErrors();
        $r=$this->get(route('gestion-documental',['modo'=>'inteligente','q'=>'riego']))->assertOk();$this->assertSame([],$r->viewData('coincidencias'));$this->assertSame(1,$r->viewData('omitidos'));
        $revision=DB::table('archivos_documentales')->where('documento_id',$d->id)->value('revision_id');
        $this->post(route('documentos.metadatos.guardar',$d),['revision_id'=>$revision,'comision'=>'Ambiente','tipo_movimiento'=>'Recibido'])->assertSessionHasNoErrors();
        $this->indexar($d);$this->assertDatabaseHas('fragmentos_busqueda',['documento_id'=>$d->id,'origen'=>'revision_humana','texto'=>'Texto humano corregido sobre riego.']);
    }
    public function test_papelera_y_no_confirmados_no_participan_y_solicitud_antigua_no_sobrescribe(): void {
        $d=$this->doc();$this->indexar($d);$s=app(BusquedaSemantica::class);$vieja=DB::table('indices_busqueda')->where('documento_id',$d->id)->value('solicitud');
        $s->encolar($d->id);$s->indexar($d->id,$vieja);$this->assertDatabaseHas('indices_busqueda',['documento_id'=>$d->id,'estado'=>'en_cola']);
        $this->indexar($d);$d->delete();
        $this->get(route('gestion-documental',['modo'=>'inteligente','q'=>'caminos']))->assertOk()->assertViewHas('documentos',fn($p)=>$p->total()===0);
    }
    public function test_modelo_incompatible_y_servicio_caido_no_simulan_resultados(): void {
        $d=$this->doc();$this->indexar($d);Http::swap(new \Illuminate\Http\Client\Factory);Http::preventStrayRequests();Http::fake(['*/api/tags'=>Http::response([],503)]);
        $this->get(route('gestion-documental',['modo'=>'inteligente','q'=>'caminos']))->assertOk()->assertSee('servicio local de búsqueda no está disponible')->assertViewHas('documentos',fn($p)=>$p->total()===0);
        Http::swap(new \Illuminate\Http\Client\Factory);Http::preventStrayRequests();Http::fake(['*/api/tags'=>Http::response(['models'=>[['name'=>'embeddinggemma:300m','digest'=>str_repeat('b',64)]]])]);
        $r=$this->get(route('gestion-documental',['modo'=>'inteligente','q'=>'caminos']))->assertOk();$this->assertSame(1,$r->viewData('omitidos'));
    }
    public function test_administra_indice_con_permisos_y_cola_de_menor_prioridad(): void {
        $this->get(route('configuracion.busqueda'))->assertOk();$d=$this->doc();
        $this->post(route('configuracion.busqueda.preparar'),['confirmacion'=>1])->assertSessionHasNoErrors();Bus::assertDispatched(IndexarDocumento::class);
        $this->assertSame('busqueda',(new IndexarDocumento($d->id,(string)Str::uuid()))->queue);
        $this->assertSame(['clasificacion','ocr','busqueda'],app(\App\Services\ColasDocumentales::class)->prioridades());
        $this->actingAs(User::factory()->create(['rol'=>'consulta']))->get(route('configuracion.busqueda'))->assertForbidden();
        $this->post(route('configuracion.busqueda.preparar'),['confirmacion'=>1])->assertForbidden();
    }
    public function test_respuesta_vectorial_invalida_no_se_guarda(): void {
        $d=$this->doc();$s=app(BusquedaSemantica::class);$s->encolar($d->id);
        Http::swap(new \Illuminate\Http\Client\Factory);Http::preventStrayRequests();Http::fake(['*/api/tags'=>Http::response(['models'=>[['name'=>'embeddinggemma:300m','digest'=>str_repeat('a',64)]]]),'*/api/embed'=>Http::response(['embeddings'=>[[0,0]]])]);
        (new IndexarDocumento($d->id,DB::table('indices_busqueda')->where('documento_id',$d->id)->value('solicitud')))->handle();
        $this->assertDatabaseHas('indices_busqueda',['documento_id'=>$d->id,'estado'=>'error']);$this->assertDatabaseCount('fragmentos_busqueda',0);
    }
    public function test_rechaza_corpus_excesivo_y_busqueda_fuera_del_archivo(): void {
        $d=$this->doc();$s=app(BusquedaSemantica::class);
        $this->get(route('gestion-documental',['modo'=>'inteligente','q'=>'texto','ubicacion'=>'pendientes']))->assertOk();
        $this->get(route('gestion-documental',['modo'=>'inteligente','q'=>'texto','ubicacion'=>'papelera']))->assertSessionHasErrors('modo');
        $this->expectException(\App\Exceptions\BusquedaNoDisponible::class);$s->buscar(range(1,201),'texto');
    }
    public function test_consola_encola_solo_el_lote_confirmado_sin_ocr_nuevo(): void {
        $this->doc();Bus::fake();
        $this->artisan('documentos:indexar-busqueda',['--limite'=>1])->assertSuccessful();Bus::assertDispatched(IndexarDocumento::class,1);Bus::assertNotDispatched(\App\Jobs\ProcesarDocumento::class);
        $this->artisan('documentos:indexar-busqueda',['--limite'=>501])->assertFailed();
    }
    public function test_paginas_incompletas_y_texto_excesivo_no_producen_indice_parcial(): void {
        $d=$this->doc();$s=app(BusquedaSemantica::class);$s->encolar($d->id);$d->numero_paginas=2;$d->save();
        (new IndexarDocumento($d->id,DB::table('indices_busqueda')->where('documento_id',$d->id)->value('solicitud')))->handle();
        $this->assertDatabaseHas('indices_busqueda',['documento_id'=>$d->id,'estado'=>'error']);$this->assertDatabaseCount('fragmentos_busqueda',0);
        $d->numero_paginas=1;$d->save();$d->extracciones()->update(['texto_extraido'=>str_repeat('x',200001)]);$s->encolar($d->id);
        (new IndexarDocumento($d->id,DB::table('indices_busqueda')->where('documento_id',$d->id)->value('solicitud')))->handle();
        $this->assertDatabaseHas('indices_busqueda',['documento_id'=>$d->id,'estado'=>'error']);$this->assertDatabaseCount('fragmentos_busqueda',0);Http::assertNothingSent();
    }
    public function test_desactivar_oculta_la_modalidad_y_detiene_la_preparacion_automatica(): void {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $d=$this->doc();$this->indexar($d);
        $this->get(route('configuracion.busqueda'))->assertOk()->assertSee('Usar la búsqueda inteligente');
        $this->put(route('configuracion.busqueda.guardar'),[])->assertRedirect(route('configuracion.busqueda'));
        $this->assertFalse(app(BusquedaSemantica::class)->activa());
        $this->assertDatabaseHas('actividades_documentales',['accion'=>'busqueda_inteligente_configurada']);
        $this->get(route('gestion-documental'))->assertOk()->assertDontSee('id="archive-mode"',false);
        $this->get(route('gestion-documental',['modo'=>'inteligente','q'=>'caminos']))->assertOk()->assertViewHas('inteligente',false);
        $this->post(route('configuracion.busqueda.preparar'),['confirmacion'=>1])->assertStatus(409);
        Bus::fake();$nuevo=$this->doc();app(BusquedaSemantica::class)->encolar($nuevo->id);
        Bus::assertNotDispatched(IndexarDocumento::class);
        $this->assertDatabaseMissing('indices_busqueda',['documento_id'=>$nuevo->id]);
        $this->put(route('configuracion.busqueda.guardar'),['activa'=>1])->assertSessionHas('status');
        $this->assertTrue(app(BusquedaSemantica::class)->activa());
        Bus::assertDispatchedTimes(IndexarDocumento::class,1);
        $this->assertDatabaseHas('indices_busqueda',['documento_id'=>$nuevo->id,'estado'=>'en_cola']);
        $this->assertDatabaseHas('indices_busqueda',['documento_id'=>$d->id,'estado'=>'listo']);
        $this->actingAs(User::factory()->create(['rol'=>'consulta']))->put(route('configuracion.busqueda.guardar'),['activa'=>1])->assertForbidden();
    }
    public function test_consulta_sin_relacion_no_devuelve_documentos(): void {
        $d=$this->doc();$this->indexar($d);
        $this->consultas['compra de computadoras']=[0,0,1];
        $resultado=app(BusquedaSemantica::class)->buscar([$d->id],'compra de computadoras');
        $this->assertSame([],$resultado['coincidencias']);
        $this->get(route('gestion-documental',['modo'=>'inteligente','q'=>'compra de computadoras']))->assertOk()
            ->assertDontSee($d->fresh()->codigo_visible)->assertSee('Ningún documento trata claramente');
    }
    public function test_nombre_propio_presente_se_encuentra_aunque_la_similitud_sea_baja(): void {
        $con=$this->doc('Inspección de la vía Imantag-Peribuela por relleno de tierra.');$sin=$this->doc('Solicitud de carpas para un evento.');
        $this->indexar($con);$this->indexar($sin);
        $this->consultas['Peribuela']=[0.2,0,sqrt(1-0.04)];
        $resultado=app(BusquedaSemantica::class)->buscar([$con->id,$sin->id],'Peribuela');
        $this->assertSame([$con->id],array_keys($resultado['coincidencias']));
        $this->assertStringContainsString('Peribuela',$resultado['coincidencias'][$con->id]['fragmento']);
    }
    public function test_solo_devuelve_los_cercanos_al_mejor_resultado(): void {
        $cercano=$this->doc('Mantenimiento de la vía principal.');$lejano=$this->doc('Partido de fútbol comunitario.','Sociocultura');
        $this->indexar($cercano);$this->indexar($lejano);
        $this->consultas['mantenimiento vial']=[0.8,0.6];
        $resultado=app(BusquedaSemantica::class)->buscar([$cercano->id,$lejano->id],'mantenimiento vial');
        $this->assertSame([$cercano->id],array_keys($resultado['coincidencias']));
    }
    public function test_reactivar_vuelve_a_preparar_indices_desactualizados(): void {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $d=$this->doc();$this->indexar($d);
        DB::table('indices_busqueda')->where('documento_id',$d->id)->update(['huella'=>str_repeat('0',64)]);
        $this->put(route('configuracion.busqueda.guardar'),[]);Bus::fake();
        $this->put(route('configuracion.busqueda.guardar'),['activa'=>1]);
        Bus::assertDispatchedTimes(IndexarDocumento::class,1);
        $this->assertDatabaseHas('indices_busqueda',['documento_id'=>$d->id,'estado'=>'en_cola']);
    }
}
