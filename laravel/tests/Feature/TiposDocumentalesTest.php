<?php
namespace Tests\Feature;
use App\Models\User;
use App\Models\DocumentoPrueba;
use App\Services\TiposDocumentales;
use App\Services\ClasificadorLocal;
use App\Services\MetadatosDocumentales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;
class TiposDocumentalesTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp():void { parent::setUp();$this->actingAs(User::factory()->create(['rol'=>'administrador']));Bus::fake();Http::preventStrayRequests(); }
    public function test_catalogo_agrega_tipos_y_rechaza_duplicados_y_usuarios_de_consulta():void {
        $this->get(route('configuracion'))->assertOk()->assertDontSee('href="'.route('configuracion.tipos-documentales').'"',false);
        $this->get(route('configuracion.catalogos'))->assertOk()->assertSee('value="tipo_documental"',false)->assertSee('id="tipos-documentales"',false)->assertSee('Oficio')->assertDontSee('href="'.route('configuracion.tipos-documentales').'"',false);
        $this->get(route('configuracion.tipos-documentales'))->assertRedirect(route('configuracion.catalogos').'#tipos-documentales');
        $this->post(route('configuracion.catalogos.crear'),['tipo'=>'tipo_documental','nombre'=>'  Acta  '])->assertRedirect(route('configuracion.catalogos'));
        $this->assertSame(['Oficio','Invitación','Acta'],app(TiposDocumentales::class)->nombres());
        $this->post(route('configuracion.tipos-documentales.crear'),['nombre'=>'ÁCTA'])->assertSessionHasErrors('nombre');
        $this->post(route('configuracion.tipos-documentales.crear'),['nombre'=>['Acta']])->assertSessionHasErrors('nombre');
        $this->actingAs(User::factory()->create(['rol'=>'consulta']));
        $this->get(route('configuracion.tipos-documentales'))->assertForbidden();
        $this->post(route('configuracion.tipos-documentales.crear'),['nombre'=>'Convenio'])->assertForbidden();
    }
    public function test_tipo_nuevo_llega_al_esquema_y_se_conserva_al_guardar_y_exportar():void {
        $this->post(route('configuracion.tipos-documentales.crear'),['nombre'=>'Acta'])->assertRedirect();
        $this->assertSame(['Oficio','Acta'],app(ClasificadorLocal::class)->esquema()['properties']['tipo_documental']['enum']);
        $clasificador=app(ClasificadorLocal::class);
        $solicitud=$clasificador->solicitud('ACTA de la sesión de trabajo.','modelo-prueba');
        $this->assertStringContainsString('["Oficio","Acta"]',$solicitud['messages'][0]['content']);
        $this->assertStringContainsString('["Oficio","Acta"]',$clasificador->solicitudConvenio($solicitud)['messages'][0]['content']);
        $meta=array_fill_keys(array_keys(config('clasificacion.campos')),null);
        $meta=array_merge($meta,['tipo_documental'=>'Acta','tipo_movimiento'=>'Recibido']);
        $validado=$clasificador->validar(['done'=>true,'message'=>['content'=>json_encode($meta)]],$clasificador->esquema());
        $this->assertSame('Acta',$validado['tipo_documental']);
        $doc=DocumentoPrueba::create(['uuid'=>(string)Str::uuid(),'nombre_original'=>'acta.pdf','tipo_archivo'=>'pdf','ruta_privada'=>'originales/prueba.pdf','hash_sha256'=>str_repeat('a',64),'tamano_bytes'=>10,'estado_procesamiento'=>'completado','fecha_carga'=>now(),'numero_paginas'=>1]);
        $doc->extracciones()->create(['numero_pagina'=>1,'texto_extraido'=>'ACTA de la sesión.','metodo_extraccion'=>'digital','duracion_ms'=>1]);
        app(MetadatosDocumentales::class)->inicializar($doc,null);
        app(\App\Services\TranscripcionDocumento::class)->confirmar($doc,auth()->id());
        $data=['revision_id'=>null,'comision'=>'Bienes','tipo_movimiento'=>'Recibido','tipo_documental'=>'Acta'];
        $this->post(route('documentos.metadatos.guardar',$doc),$data)->assertRedirect();
        $this->assertDatabaseHas('archivos_documentales',['documento_id'=>$doc->id,'tipo_documental'=>'Acta']);
        $this->assertSame('Acta',app(MetadatosDocumentales::class)->exportar($doc)['tipo_documental']);
        $this->get(route('archivo.editar',$doc))->assertOk()->assertSee('value="Acta" selected',false);
        $data['tipo_documental']='Tipo no configurado';
        $this->post(route('documentos.metadatos.guardar',$doc),$data)->assertSessionHasErrors('tipo_documental');
        $this->assertDatabaseHas('archivos_documentales',['documento_id'=>$doc->id,'tipo_documental'=>'Acta']);
    }
}
