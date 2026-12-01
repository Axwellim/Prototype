<?php
namespace Tests\Feature;

use App\Models\DocumentoPrueba;
use App\Models\User;
use App\Services\MetadatosDocumentales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class EstadisticasDocumentalesTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void
    {
        parent::setUp();$this->actingAs(User::factory()->create());Bus::fake();Http::preventStrayRequests();
    }
    private function documento(array $extra=[],?array $metadatos=[]): DocumentoPrueba
    {
        $uuid=(string)Str::uuid();$d=DocumentoPrueba::create(array_replace(['uuid'=>$uuid,'nombre_original'=>'Estadística sintética.pdf',
            'tipo_archivo'=>'pdf','tipo_registro'=>'documento','ruta_privada'=>'originales/'.$uuid.'.pdf','hash_sha256'=>hash('sha256',$uuid),
            'tamano_bytes'=>1,'numero_paginas'=>1,'estado_procesamiento'=>'completado','fecha_carga'=>'2026-11-08 10:00:00'],$extra));
        app(MetadatosDocumentales::class)->inicializar($d,null);
        if($metadatos!==null)$this->post(route('documentos.metadatos.guardar',$d),array_replace(['revision_id'=>null,'comision'=>'Vialidad','tipo_movimiento'=>'Recibido','fecha_documento'=>'2025-01-10'],$metadatos))->assertSessionHasNoErrors();
        return $d;
    }
    public function test_distribuciones_suman_el_mismo_total_y_no_duplican_revisiones(): void
    {
        $d=$this->documento([],['comunidad'=>'Piñán']);$this->documento([],['comision'=>'Ambiente','tipo_movimiento'=>'Enviado','fecha_documento'=>'2025-02-01']);
        $rev=DB::table('archivos_documentales')->where('documento_id',$d->id)->value('revision_id');
        $this->post(route('documentos.metadatos.guardar',$d),['revision_id'=>$rev,'comision'=>'Vialidad','tipo_movimiento'=>'Recibido','comunidad'=>'Piñán','fecha_documento'=>'2025-01-10'])->assertSessionHasNoErrors();
        $r=$this->get(route('estadisticas'))->assertOk()->assertViewHas('total',2);
        foreach(['comisiones','comunidades','tipos','periodos'] as $clave)$this->assertSame(2,$r->viewData($clave)->sum('cantidad'));
        $this->assertSame(2,$r->viewData('distribucion')->sum('cantidad'));
        $this->assertContains('Sin comunidad',$r->viewData('comunidades')->pluck('etiqueta'));
        $r->assertSee('Documentos por comunidad')->assertSee('Documentos por mes')->assertHeader('Cache-Control','no-store, private');
    }
    public function test_filtros_combinados_y_enlace_a_archivo_usando_fecha_documental(): void
    {
        $this->documento([],['comunidad'=>'Piñán']);$this->documento([],['comunidad'=>'Piñán','tipo_movimiento'=>'Enviado']);
        $this->documento([],['comunidad'=>'Piñán','comision'=>'Ambiente']);$this->documento([],['fecha_documento'=>'2026-01-01']);
        $f=['desde'=>'2025-01-01','hasta'=>'2025-12-31','comision'=>'Vialidad','comunidad'=>'Piñán','movimiento'=>'Recibido'];
        $this->get(route('estadisticas',$f))->assertOk()->assertViewHas('total',1)->assertSee(route('gestion-documental',$f));
        $this->get(route('estadisticas',['comunidad'=>'__sin__']))->assertOk()->assertViewHas('total',1);
        $this->get(route('estadisticas',['desde'=>'2027-01-01']))->assertOk()->assertViewHas('total',0)->assertSee('No hay documentos archivados');
    }
    public function test_fecha_de_respaldo_y_agrupacion_anual(): void
    {
        $this->documento([],['fecha_documento'=>null]);$this->documento([],['fecha_documento'=>'2026-01-01']);$this->documento([],['fecha_documento'=>'2025-12-31']);
        $r=$this->get(route('estadisticas',['agrupacion'=>'anio']))->assertOk()->assertViewHas('total',3)->assertSee('Documentos por año');
        $this->assertSame([1,2],$r->viewData('periodos')->pluck('cantidad')->all());
        $this->get(route('estadisticas',['desde'=>'2026-11-08','hasta'=>'2026-11-08']))->assertViewHas('total',1);
    }
    public function test_operacion_global_no_confunde_ocr_clasificacion_y_archivo(): void
    {
        $this->documento([],[]);
        $error=$this->documento([],null);DB::table('metadatos_documentales')->where('documento_id',$error->id)->update(['estado'=>'error']);
        $this->documento(['estado_procesamiento'=>'error'],null);$this->documento(['estado_procesamiento'=>'pendiente'],null);
        $this->documento(['tipo_registro'=>'invitacion'],null);
        $papelera=$this->documento([],[]);$papelera->delete();
        Bus::fake(); // El guardado anterior puede preparar el índice; consultar estadísticas no programa tareas.
        $this->get(route('estadisticas',['desde'=>'2030-01-01']))->assertOk()->assertViewHas('total',0)->assertDontSee('Estado general del sistema');
        $r=$this->get(route('panel'))->assertOk()->assertSee('Estado general del sistema')->assertViewHas('pendientes',4)->assertViewHas('papelera',1)->assertViewHas('sinOcr',1);
        $this->assertSame(4,(int)$r->viewData('ocr')->sum());$this->assertSame(2,(int)$r->viewData('ocr')->get('completado'));
        $this->assertSame(1,(int)$r->viewData('clasificacion')->where('estado','error')->sum('cantidad'));
        $r->assertSee('Error de clasificación')->assertSee('Error de extracción');Http::assertNothingSent();Bus::assertNothingDispatched();
    }
    public function test_periodos_acotados_no_ocultan_el_total_y_estan_ordenados(): void
    {
        for($i=0;$i<25;$i++)$this->documento([],['fecha_documento'=>\Carbon\CarbonImmutable::create(2020,1,1)->addMonths($i)->format('Y-m-d')]);
        $r=$this->get(route('estadisticas'))->assertOk()->assertViewHas('total',25)->assertViewHas('periodosOmitidos',1);
        $p=$r->viewData('periodos');$this->assertCount(24,$p);$this->assertSame('2020-02',$p->first()['etiqueta']);$this->assertSame('2022-01',$p->last()['etiqueta']);
        $this->get(route('estadisticas',['hasta'=>'2020-01-31']))->assertViewHas('total',1)->assertViewHas('periodosOmitidos',0);
    }
    public function test_permiso_y_validacion_de_filtros(): void
    {
        foreach([['comision'=>'Inventada'],['comunidad'=>'Inventada'],['movimiento'=>'Otro'],['agrupacion'=>'dia'],['desde'=>'2026-12-01','hasta'=>'2025-01-01']] as $f)
            $this->get(route('estadisticas',$f))->assertSessionHasErrors();
        $this->actingAs(User::factory()->create(['rol'=>'consulta']))->get(route('estadisticas'))->assertForbidden();
        $this->get(route('panel'))->assertOk()->assertDontSee('Estado general del sistema')->assertViewMissing('pendientes');
    }
    public function test_actualizacion_json_refleja_solo_el_subconjunto_aplicado(): void
    {
        $this->documento([],['comision'=>'Ambiente']);$this->documento([],['tipo_movimiento'=>'Enviado']);
        $r=$this->getJson(route('estadisticas',['comision'=>'Ambiente','movimiento'=>'Recibido']))->assertOk()->assertHeader('Cache-Control','no-store, private');
        $html=$r->json('html');$this->assertStringContainsString('id="stats-total"',$r->json('totales'));$this->assertStringContainsString('>1</strong>',$r->json('totales'));
        $this->assertStringContainsString('Ambiente',$html);$this->assertStringNotContainsString('<td>Vialidad</td>',$html);
        $this->assertStringNotContainsString('Pendientes de archivo',$html);
        $this->assertStringNotContainsString('Resultados del archivo',$html);
        $this->getJson(route('estadisticas',['desde'=>'2026-01-01','hasta'=>'2025-01-01']))->assertUnprocessable()->assertJsonValidationErrors('hasta');
        $this->actingAs(User::factory()->create(['rol'=>'consulta']))->getJson(route('estadisticas'))->assertForbidden();
    }
    public function test_series_de_movimiento_corresponden_a_los_totales_filtrados(): void
    {
        $this->documento();$this->documento([],['tipo_movimiento'=>'Enviado']);$this->documento([],['comision'=>'Ambiente']);
        $r=$this->get(route('estadisticas',['comision'=>'Vialidad']))->assertOk()->assertViewHas('total',2)->assertViewHas('recibidos',1)->assertViewHas('enviados',1);
        $this->assertSame([[1],[1]],array_column($r->viewData('seriesComisiones'),'data'));
        $r=$this->get(route('estadisticas',['movimiento'=>'Enviado']))->assertViewHas('total',1)->assertViewHas('recibidos',0)->assertViewHas('enviados',1);
        $this->assertCount(1,$r->viewData('seriesComisiones'));$this->assertSame('Enviados',$r->viewData('seriesComisiones')[0]['label']);
    }
}
