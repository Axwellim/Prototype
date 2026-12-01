<?php
namespace Tests\Feature;

use App\Jobs\ClasificarDocumento;
use App\Models\DocumentoPrueba;
use App\Models\User;
use App\Services\CatalogosInstitucionales;
use App\Services\ClasificadorLocal;
use App\Services\MetadatosDocumentales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CatalogosInstitucionalesTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void
    {
        parent::setUp();$this->actingAs(User::factory()->create());Bus::fake();Http::preventStrayRequests();
    }
    private function comision(): int { return DB::table('catalogos_institucionales')->where('nombre','Vialidad')->value('id'); }
    private function competencia(array $extra=[]): array
    {
        return array_replace(['version_competencia'=>0,'estado'=>'publicada','texto'=>'Texto exclusivamente sintético para verificar versiones.',
            'fuente'=>'Resolución ficticia de pruebas, 2026','ubicacion'=>'Artículo ficticio 3','url'=>null,
            'vigente_desde'=>'2026-01-01','vigente_hasta'=>null,'confirmacion'=>1],$extra);
    }
    public function test_migracion_conserva_catalogos_y_no_inventa_competencias(): void
    {
        $this->assertDatabaseCount('catalogos_institucionales',17);$this->assertDatabaseCount('versiones_competencias',0);
        $this->assertDatabaseHas('catalogos_institucionales',['tipo'=>'comision','nombre'=>'Vialidad','codigo'=>'VIA']);
        $this->get(route('configuracion.catalogos'))->assertOk()->assertSee('Catálogos y competencias');
        $this->get(route('configuracion.catalogos.editar',$this->comision()))->assertOk()->assertSee('No se han registrado competencias');
    }
    public function test_consulta_no_administra_catalogos_ni_competencias(): void
    {
        $this->actingAs(User::factory()->create(['rol'=>'consulta']));$id=$this->comision();
        $this->get(route('configuracion.catalogos'))->assertForbidden();
        $this->get(route('configuracion.catalogos.editar',$id))->assertForbidden();
        $this->post(route('configuracion.catalogos.crear'),[])->assertForbidden();
        $this->put(route('configuracion.catalogos.guardar',$id),['version'=>1,'descripcion'=>'Cambio'])->assertForbidden();
        $this->post(route('configuracion.catalogos.competencias',$id),$this->competencia())->assertForbidden();
        $this->assertDatabaseCount('catalogos_institucionales',17);$this->assertDatabaseCount('versiones_competencias',0);
    }
    public function test_nueva_comunidad_aparece_en_formularios_y_esquema(): void
    {
        $this->post(route('configuracion.catalogos.crear'),['tipo'=>'comunidad','nombre'=>'Comunidad Sintética','codigo'=>'CST','descripcion'=>'Dato de prueba'])->assertSessionHasNoErrors();
        $this->get(route('configuracion.catalogos'))->assertOk()->assertSee('Comunidad Sintética');
        $this->assertSame('CST',config('clasificacion.comunidades.Comunidad Sintética'));
        $this->assertContains('Comunidad Sintética',app(ClasificadorLocal::class)->esquema()['properties']['comunidad']['enum']);
        $this->assertDatabaseHas('actividades_documentales',['accion'=>'catalogo_creado']);
    }
    public function test_codigos_reservados_duplicados_y_nombres_equivalentes_se_rechazan(): void
    {
        foreach([
            ['tipo'=>'comunidad','nombre'=>'PÍÑÁN','codigo'=>'NUE','error'=>'nombre'],
            ['tipo'=>'comunidad','nombre'=>'Nueva','codigo'=>'PIN','error'=>'codigo'],
            ['tipo'=>'comision','nombre'=>'Otra','codigo'=>'SCO','error'=>'codigo'],
            ['tipo'=>'comunidad','nombre'=>'Otra','codigo'=>'inv','error'=>'codigo'],
            ['tipo'=>'comunidad','nombre'=>'Imantag','codigo'=>'IMA','error'=>'nombre'],
            ['tipo'=>'comunidad','nombre'=>'__sin__','codigo'=>'SIN','error'=>'nombre'],
        ] as $datos){$campo=$datos['error'];unset($datos['error']);$this->post(route('configuracion.catalogos.crear'),$datos)->assertSessionHasErrors($campo);}
        $this->assertDatabaseCount('catalogos_institucionales',17);
    }
    public function test_descripcion_se_edita_sin_renombrar_ni_recodificar_y_rechaza_version_obsoleta(): void
    {
        $id=$this->comision();$datos=['version'=>1,'descripcion'=>'Descripción revisada','nombre'=>'Nombre alterado','codigo'=>'XXX'];
        $this->put(route('configuracion.catalogos.guardar',$id),$datos)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('catalogos_institucionales',['id'=>$id,'nombre'=>'Vialidad','codigo'=>'VIA','descripcion'=>'Descripción revisada','version'=>2]);
        $this->put(route('configuracion.catalogos.guardar',$id),$datos)->assertSessionHasErrors('version');
        $this->assertDatabaseCount('actividades_documentales',1);
    }
    public function test_competencias_exigen_fuente_ubicacion_fechas_y_confirmacion(): void
    {
        $id=$this->comision();
        $this->post(route('configuracion.catalogos.competencias',$id),$this->competencia(['fuente'=>'','ubicacion'=>'','confirmacion'=>0,'vigente_hasta'=>'2025-01-01','url'=>'javascript:alert(1)']))
            ->assertSessionHasErrors(['fuente','ubicacion','confirmacion','vigente_hasta','url']);
        $this->post(route('configuracion.catalogos.competencias',$id),$this->competencia(['estado'=>'retirada']))->assertSessionHasErrors('estado');
        $this->assertDatabaseCount('versiones_competencias',0);
    }
    public function test_publicar_retirar_y_republicar_crea_versiones_inmutables_sin_llamar_ia(): void
    {
        $id=$this->comision();$this->post(route('configuracion.catalogos.competencias',$id),$this->competencia())->assertSessionHasNoErrors();
        $primera=(array)DB::table('versiones_competencias')->where('catalogo_id',$id)->first();
        $this->post(route('configuracion.catalogos.competencias',$id),$this->competencia(['version_competencia'=>1,'estado'=>'retirada']))->assertSessionHasNoErrors();
        $this->post(route('configuracion.catalogos.competencias',$id),$this->competencia(['version_competencia'=>2,'texto'=>'Texto sintético corregido','vigente_hasta'=>'2027-12-31']))->assertSessionHasNoErrors();
        $this->assertSame($primera,(array)DB::table('versiones_competencias')->where('id',$primera['id'])->first());
        $this->assertDatabaseCount('versiones_competencias',3);$this->assertDatabaseCount('actividades_documentales',3);
        $this->get(route('configuracion.catalogos.editar',$id))->assertOk()->assertSee('Versión 1')->assertSee('Versión 3')->assertSee('Artículo ficticio 3');
        Http::assertNothingSent();Bus::assertNothingDispatched();
    }
    public function test_version_obsoleta_no_sobrescribe_competencias_y_comunidades_no_las_admiten(): void
    {
        $id=$this->comision();$this->post(route('configuracion.catalogos.competencias',$id),$this->competencia())->assertSessionHasNoErrors();
        $this->post(route('configuracion.catalogos.competencias',$id),$this->competencia(['texto'=>'Sobrescritura']))->assertSessionHasErrors('version_competencia');
        $comunidad=DB::table('catalogos_institucionales')->where('tipo','comunidad')->value('id');
        $this->post(route('configuracion.catalogos.competencias',$comunidad),$this->competencia())->assertNotFound();
        $this->get(route('configuracion.catalogos.editar',99999))->assertNotFound();
        $this->assertDatabaseCount('versiones_competencias',1);
    }
    public function test_worker_recarga_catalogo_en_cada_tarea(): void
    {
        $job=\Mockery::mock(\Illuminate\Contracts\Queue\Job::class);$job->shouldReceive('resolveName')->andReturn(ClasificarDocumento::class);
        $job->shouldReceive('payload')->andReturn([]);
        foreach(['Primera'=>'PR1','Segunda'=>'PR2'] as $nombre=>$codigo){
            DB::table('catalogos_institucionales')->insert(['tipo'=>'comunidad','nombre'=>$nombre,'codigo'=>$codigo,'version'=>1,'created_at'=>now(),'updated_at'=>now()]);
            event(new JobProcessing('documentos',$job));
            $this->assertSame($codigo,config('clasificacion.comunidades.'.$nombre));
        }
        $this->assertSame('PIN',config('clasificacion.comunidades.Piñán'));
    }
    public function test_archivo_acepta_catalogo_nuevo_y_conserva_identidad_al_mover(): void
    {
        Storage::fake('documentos');$uuid=(string)Str::uuid();
        $doc=DocumentoPrueba::create(['uuid'=>$uuid,'nombre_original'=>'Prueba catálogo.pdf','tipo_archivo'=>'pdf','ruta_privada'=>'originales/'.$uuid.'.pdf',
            'hash_sha256'=>hash('sha256','prueba'),'tamano_bytes'=>6,'estado_procesamiento'=>'completado','fecha_carga'=>now(),'numero_paginas'=>1]);
        app(MetadatosDocumentales::class)->inicializar($doc,null);
        $this->post(route('configuracion.catalogos.crear'),['tipo'=>'comision','nombre'=>'Comisión Sintética','codigo'=>'CST'])->assertSessionHasNoErrors();
        $this->post(route('documentos.metadatos.guardar',$doc),['revision_id'=>null,'comision'=>'Comisión Sintética','tipo_movimiento'=>'Recibido'])->assertSessionHasNoErrors();
        $registro=DB::table('metadatos_documentales')->where('documento_id',$doc->id)->first();$codigo=$registro->codigo_sistema;
        $this->assertStringContainsString('CST',$codigo);
        $this->get(route('gestion-documental',['comision'=>'Comisión Sintética']))->assertOk()->assertSee($doc->nombre_original);
        $revision=DB::table('revisiones_metadatos')->where('metadato_id',$registro->id)->max('id');
        $this->post(route('documentos.metadatos.guardar',$doc),['revision_id'=>$revision,'comision'=>'Vialidad','tipo_movimiento'=>'Enviado'])->assertSessionHasNoErrors();
        $this->assertSame($codigo,DB::table('metadatos_documentales')->where('id',$registro->id)->value('codigo_sistema'));
    }
}
