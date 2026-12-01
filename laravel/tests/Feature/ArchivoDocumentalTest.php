<?php

namespace Tests\Feature;

use App\Models\DocumentoPrueba;
use App\Models\User;
use App\Services\MetadatosDocumentales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ArchivoDocumentalTest extends TestCase
{
    use RefreshDatabase;
    public function test_seleccion_multiple_envia_solo_los_marcados_y_conserva_sus_archivos(): void
    {
        $uno=$this->documento();$dos=$this->documento();$otro=$this->documento();
        $this->get(route('gestion-documental',['ubicacion'=>'pendientes','vista'=>'lista']))->assertOk()->assertSee('data-archive-check',false)->assertSee('archive-bulk-trash',false);
        $this->from(route('gestion-documental',['ubicacion'=>'pendientes']))->post(route('archivo.papelera-seleccion'),['confirmacion'=>1,'documentos'=>[$uno->uuid,$dos->uuid]])->assertRedirect()->assertSessionHas('status');
        $this->assertSoftDeleted($uno);$this->assertSoftDeleted($dos);$this->assertNotSoftDeleted($otro);
        Storage::disk('documentos')->assertExists($uno->ruta_privada);
        $this->assertDatabaseHas('actividades_documentales',['documento_id'=>$uno->id,'accion'=>'enviado_papelera']);
        $this->get(route('gestion-documental',['ubicacion'=>'papelera']))->assertOk()->assertDontSee('data-archive-check',false);
    }

    public function test_seleccion_multiple_es_atomica_y_exige_confirmacion_y_permisos(): void
    {
        $uno=$this->documento();$dos=$this->documento();$dos->forceFill(['estado_procesamiento'=>'procesando'])->save();
        $datos=['confirmacion'=>1,'documentos'=>[$uno->uuid,$dos->uuid]];
        $this->post(route('archivo.papelera-seleccion'),$datos)->assertSessionHasErrors('documentos');
        $this->assertNotSoftDeleted($uno);$this->assertNotSoftDeleted($dos);
        $this->post(route('archivo.papelera-seleccion'),['documentos'=>[$uno->uuid]])->assertSessionHasErrors('confirmacion');
        $this->post(route('archivo.papelera-seleccion'),['confirmacion'=>1,'documentos'=>[$uno->uuid,(string)Str::uuid()]])->assertSessionHasErrors('documentos');
        $this->assertNotSoftDeleted($uno);
        $this->actingAs(User::factory()->create(['rol'=>'consulta']))->post(route('archivo.papelera-seleccion'),$datos)->assertForbidden();
    }

    public function test_papelera_abre_aunque_la_cuenta_recuerde_busqueda_inteligente_activada(): void
    {
        auth()->user()->forceFill(['prefiere_busqueda_inteligente'=>true])->save();
        $this->get(route('gestion-documental',['ubicacion'=>'papelera']))->assertOk()
            ->assertViewHas('ubicacion','papelera')->assertViewHas('inteligente',false);
        $this->assertTrue((bool)auth()->user()->fresh()->prefiere_busqueda_inteligente);
    }
    public function test_papelera_muestra_y_aplica_consulta_comision_movimiento_y_fechas(): void
    {
        $uno=$this->documento();$dos=$this->documento();
        $this->guardar($uno,['comision'=>'Bienes','tipo_movimiento'=>'Enviado','fecha_documento'=>'2026-10-19','resumen'=>'Solicitud de carpas'])->assertRedirect();
        $this->guardar($dos,['comision'=>'Vialidad','tipo_movimiento'=>'Recibido','fecha_documento'=>'2026-09-08','resumen'=>'Mantenimiento vial'])->assertRedirect();
        $uno->delete();$dos->delete();
        $pagina=$this->get(route('gestion-documental',['ubicacion'=>'papelera']))->assertOk();
        foreach(['archive-search','archive-from','archive-to','archive-commission','archive-movement'] as $id)$pagina->assertSee('id="'.$id.'"',false);
        $pagina->assertDontSee('id="archive-search" disabled',false)->assertDontSee('id="archive-smart-toggle"',false)->assertSee('data-normal-search',false);
        $this->get(route('gestion-documental',['ubicacion'=>'papelera','buscar'=>1,'q'=>'carpas','comision'=>'Bienes','movimiento'=>'Enviado','desde'=>'2026-10-01','hasta'=>'2026-10-31']))
            ->assertOk()->assertSee($uno->fresh()->codigo_visible)->assertDontSee($dos->fresh()->codigo_visible);
        $this->get(route('gestion-documental',['ubicacion'=>'papelera','q'=>'carpas','movimiento'=>'Recibido']))->assertOk()->assertDontSee($uno->fresh()->codigo_visible);
    }
    public function test_pendientes_filtra_por_comision_y_movimiento_sugeridos(): void
    {
        $uno=$this->documento();$dos=$this->documento();
        foreach ([[$uno,'Vialidad','Recibido'],[$dos,'Ambiente','Enviado']] as [$doc,$comision,$movimiento]) {
            DB::table('metadatos_documentales')->where('documento_id',$doc->id)->update([
                'automaticos'=>json_encode(['comision'=>$comision,'tipo_movimiento'=>$movimiento]),
            ]);
        }
        $this->get(route('gestion-documental',['ubicacion'=>'pendientes']))->assertOk()
            ->assertSee('data-always-filter',false)->assertSee(route('documentos.revision',$uno))->assertSee(route('documentos.revision',$dos))
            ->assertDontSee('name="comision" disabled',false)->assertDontSee('name="movimiento" disabled',false);
        $this->get(route('gestion-documental',['ubicacion'=>'pendientes','comision'=>'Vialidad','movimiento'=>'Recibido']))
            ->assertOk()->assertSee(route('documentos.revision',$uno))->assertDontSee(route('documentos.revision',$dos));
        $this->get(route('gestion-documental',['ubicacion'=>'pendientes','comision'=>'Vialidad','movimiento'=>'Enviado']))
            ->assertOk()->assertDontSee(route('documentos.revision',$uno))->assertDontSee(route('documentos.revision',$dos));
    }
    public function test_inicio_solo_muestra_carpetas_y_resultados_al_buscar_o_navegar(): void
    {
        $doc=$this->documento();
        $this->guardar($doc)->assertRedirect();
        $this->get(route('gestion-documental'))->assertOk()
            ->assertSee('id="archive-search" disabled',false)
            ->assertSee('id="archive-from" data-folder-filter disabled',false)
            ->assertSee('id="archive-to" data-folder-filter disabled',false)
            ->assertDontSee('id="archive-community"',false)
            ->assertSee('data-smart-search',false)
            ->assertSee('data-folder',false)->assertDontSee($doc->fresh()->codigo_visible)
            ->assertDontSee('id="archive-files"',false)
            ->assertViewHas('documentos',fn($documentos)=>$documentos->total()===0);
        $this->get(route('gestion-documental',['buscar'=>1]))->assertOk()->assertSee($doc->fresh()->codigo_visible);
        $this->get(route('gestion-documental',['comision'=>'Vialidad']))->assertOk()->assertDontSee($doc->fresh()->codigo_visible)
            ->assertSee('Recibidos')->assertSee('Enviados')->assertDontSee('id="archive-files"',false)
            ->assertSee('aria-label="Buscar documentos"',false);
        $this->get(route('gestion-documental',['comision'=>'Vialidad','movimiento'=>'Recibido']))->assertOk()->assertSee($doc->fresh()->codigo_visible)
            ->assertSee('aria-label="Buscar documentos"',false);
        $this->get(route('gestion-documental',['vista'=>'lista']))->assertOk()->assertDontSee($doc->fresh()->codigo_visible);
        $this->get(route('gestion-documental',['buscar'=>1,'q'=>'sin coincidencias']))->assertOk()
            ->assertDontSee($doc->fresh()->codigo_visible)->assertSee('id="archive-files"',false);
    }
    public function test_historial_muestra_cambios_legibles_y_conserva_los_datos_guardados(): void
    {
        $antes = json_encode(['nombre'=>'<script>nombre de prueba</script>','comision'=>'Vialidad','hash'=>'NO_MOSTRAR_HUELLA_INTERNA']);
        $despues = json_encode(['nombre'=>'Nombre corregido','comision'=>'Ambiente','http_timeout'=>650,'activo'=>true]);
        $id = DB::table('actividades_documentales')->insertGetId([
            'accion'=>'metadatos_editados','usuario_id'=>auth()->id(),'documento_id'=>null,
            'antes'=>$antes,'despues'=>$despues,'created_at'=>now(),
        ]);
        $this->get(route('historial-actividad'))->assertOk()->assertSee('Datos del documento actualizados')
            ->assertSee('Comisión')->assertSee('Vialidad')->assertSee('Ambiente')->assertSee('650 segundos')
            ->assertSee('&lt;script&gt;nombre de prueba&lt;/script&gt;',false)
            ->assertDontSee('<script>nombre de prueba</script>',false)
            ->assertDontSee('NO_MOSTRAR_HUELLA_INTERNA')->assertDontSee('&quot;comision&quot;',false);
        $evento = DB::table('actividades_documentales')->find($id);
        $this->assertSame($antes,$evento->antes);
        $this->assertSame($despues,$evento->despues);
    }
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('documentos');Bus::fake();Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['rol'=>'administrador']));
    }
    private function documento(): DocumentoPrueba
    {
        $uuid=(string)Str::uuid();$image=UploadedFile::fake()->image('archivo.png');
        $bytes=file_get_contents($image->getRealPath());$path='originales/'.$uuid.'.png';
        Storage::disk('documentos')->put($path,$bytes);
        $doc=DocumentoPrueba::create(['uuid'=>$uuid,'nombre_original'=>'archivo-'.$uuid.'.png','tipo_archivo'=>'png',
            'ruta_privada'=>$path,'hash_sha256'=>hash('sha256',$bytes),'tamano_bytes'=>strlen($bytes),
            'estado_procesamiento'=>'completado','fecha_carga'=>now(),'numero_paginas'=>1]);
        $doc->extracciones()->create(['numero_pagina'=>1,'texto_extraido'=>'Secreto exclusivo del OCR','metodo_extraccion'=>'ocr','duracion_ms'=>1]);
        app(MetadatosDocumentales::class)->inicializar($doc,null);
        app(\App\Services\TranscripcionDocumento::class)->confirmar($doc,auth()->id());
        return $doc;
    }
    private function guardar(DocumentoPrueba $doc,array $extra=[])
    {
        app(\App\Services\TranscripcionDocumento::class)->confirmar($doc,auth()->id());
        $meta=app(MetadatosDocumentales::class)->exportar($doc);
        return $this->post(route('documentos.metadatos.guardar',$doc),array_merge([
            'revision_id'=>$meta['evaluacion']['revision_id'],'comision'=>'Vialidad','tipo_movimiento'=>'Recibido',
            'fecha_documento'=>null,'comunidad'=>null,'tipo_documental'=>'Oficio','resumen'=>'Reparación del puente',
        ],$extra));
    }
    public function test_solo_guardar_revision_humana_archiva_y_aplica_fecha_de_carga(): void
    {
        $doc=$this->documento();
        DB::table('metadatos_documentales')->where('documento_id',$doc->id)->update(['estado'=>'completado','automaticos'=>'{"comision":"Vialidad"}']);
        $this->get(route('gestion-documental'))->assertDontSee($doc->fresh()->codigo_visible);
        $this->get(route('gestion-documental',['ubicacion'=>'pendientes']))->assertSee($doc->fresh()->codigo_visible);
        $this->get(route('documentos.revision',$doc))->assertOk()->assertSee('id="metadata-confirm-dialog"',false);
        $this->get(route('documentos.index'))->assertOk()->assertSee('btn-outline-primary mt-2',false)->assertSee('>Revisar</a>',false);
        $this->guardar($doc)->assertRedirect();
        $this->get(route('documentos.revision',$doc))->assertOk()
            ->assertSee('Documento revisado y archivado.')
            ->assertDontSee('id="metadata-confirm-dialog"',false)
            ->assertDontSee('<button class="btn btn-primary">Guardar</button>',false);
        $this->get(route('archivo.editar',$doc))->assertOk()->assertSee('<button type="submit" class="btn btn-primary">Guardar</button>',false);
        $this->get(route('documentos.index'))->assertOk()->assertSee('btn-outline-success mt-2',false)->assertSee('>Archivado</a>',false)->assertDontSee('>Revisar</a>',false);
        $this->assertDatabaseHas('archivos_documentales',['documento_id'=>$doc->id,'comision'=>'Vialidad','fecha_documento'=>$doc->fecha_carga->format('Y-m-d'),'tipo_documental'=>'Oficio']);
        $this->get(route('gestion-documental',['comision'=>'Vialidad','movimiento'=>'Recibido']))->assertSee($doc->fresh()->codigo_visible);
        $this->get(route('gestion-documental',['ubicacion'=>'pendientes']))->assertDontSee($doc->fresh()->codigo_visible);
        $this->assertDatabaseHas('actividades_documentales',['documento_id'=>$doc->id,'accion'=>'documento_archivado']);
    }
    public function test_mover_cambia_una_sola_ubicacion_y_conserva_codigo_original_y_prediccion(): void
    {
        $doc=$this->documento();$hash=$doc->hash_sha256;$this->guardar($doc)->assertRedirect();
        $codigo=app(MetadatosDocumentales::class)->exportar($doc)['codigo_sistema'];
        $this->guardar($doc,['comision'=>'Ambiente','tipo_movimiento'=>'Enviado','fecha_documento'=>'2025-01-01','origen'=>'archivo'])->assertRedirect(route('archivo.ver',$doc));
        $this->assertDatabaseCount('archivos_documentales',1);
        $this->assertDatabaseHas('archivos_documentales',['documento_id'=>$doc->id,'comision'=>'Ambiente','tipo_movimiento'=>'Enviado']);
        $this->assertSame($codigo,app(MetadatosDocumentales::class)->exportar($doc)['codigo_sistema']);
        $this->assertSame($hash,hash('sha256',Storage::disk('documentos')->get($doc->ruta_privada)));
        $this->get(route('gestion-documental',['comision'=>'Vialidad']))->assertDontSee($doc->fresh()->codigo_visible);
        $this->get(route('gestion-documental',['comision'=>'Ambiente','movimiento'=>'Enviado']))->assertSee($doc->fresh()->codigo_visible);
        $this->assertDatabaseHas('actividades_documentales',['accion'=>'metadatos_editados','documento_id'=>$doc->id]);
    }
    public function test_consulta_no_puede_escribir_acceder_a_pendientes_o_configuracion_ni_a_sus_archivos_directos(): void
    {
        $doc=$this->documento();$consulta=User::factory()->create(['rol'=>'consulta']);$this->actingAs($consulta);
        $this->get(route('gestion-documental'))->assertOk()->assertDontSee('href="'.route('documentos.index').'"',false);
        $this->get(route('archivo.ver',$doc))->assertNotFound();
        $this->get(route('documentos.original',$doc))->assertNotFound();
        foreach(['documentos.index','configuracion','estadisticas','historial-actividad'] as $ruta) $this->get(route($ruta))->assertForbidden();
        $this->get(route('gestion-documental',['ubicacion'=>'pendientes']))->assertForbidden();
        $this->get(route('gestion-documental',['ubicacion'=>'papelera']))->assertForbidden();
        $this->post(route('documentos.metadatos.guardar',$doc),[])->assertForbidden();
        $this->post(route('documentos.referencia',$doc),[])->assertForbidden();
        $this->post(route('documentos.clasificar',$doc))->assertForbidden();
        $this->delete(route('documentos.destroy',$doc),['confirmacion'=>1])->assertForbidden();
        $this->delete(route('documentos.destroy-many'),['confirmacion'=>1,'alcance'=>'todos'])->assertForbidden();
        $this->post(route('configuracion.procesamiento'),['metadatos_ia'=>0])->assertForbidden();
        $this->assertDatabaseCount('archivos_documentales',0);$this->assertDatabaseCount('revisiones_metadatos',0);
    }
    public function test_consulta_previsualiza_y_descarga_un_archivado_sin_herramientas_de_edicion(): void
    {
        $doc=$this->documento();$this->guardar($doc);
        $this->actingAs(User::factory()->create(['rol'=>'consulta']));
        $this->get(route('archivo.ver',$doc))->assertOk()->assertSee('Propiedades')->assertDontSee('Editar metadatos / mover');
        $this->get(route('archivo.descargar',$doc))->assertOk()->assertDownload($doc->codigo_archivo.'.'.$doc->tipo_archivo);
        $this->get(route('documentos.original',$doc))->assertOk();
        $this->get(route('archivo.editar',$doc))->assertForbidden();
    }
    public function test_papelera_restaura_sin_perder_archivos_codigo_o_revisiones(): void
    {
        $doc=$this->documento();$this->guardar($doc);$codigo=app(MetadatosDocumentales::class)->exportar($doc)['codigo_sistema'];
        $this->delete(route('archivo.eliminar',$doc),['confirmacion'=>1])->assertRedirect();
        $this->assertSoftDeleted($doc);Storage::disk('documentos')->assertExists($doc->ruta_privada);
        $this->get(route('gestion-documental'))->assertDontSee($doc->fresh()->codigo_visible);
        $this->get(route('gestion-documental',['ubicacion'=>'papelera']))->assertSee($doc->fresh()->codigo_visible);
        $this->get(route('archivo.ver',$doc))->assertNotFound();
        $this->post(route('archivo.restaurar',$doc),['confirmacion'=>1])->assertRedirect();
        $this->assertNotSoftDeleted($doc);
        $this->assertSame($codigo,app(MetadatosDocumentales::class)->exportar($doc)['codigo_sistema']);
        $this->assertDatabaseCount('revisiones_metadatos',1);
        $this->assertDatabaseHas('actividades_documentales',['accion'=>'documento_restaurado','documento_id'=>$doc->id]);
    }
    public function test_busqueda_solo_metadatos_y_filtros_en_ambas_vistas(): void
    {
        $doc=$this->documento();$this->guardar($doc,['resumen'=>'Solicitud 100% de reparación']);
        $this->get(route('gestion-documental',['q'=>'Secreto exclusivo del OCR']))->assertDontSee($doc->fresh()->codigo_visible);
        $this->get(route('gestion-documental',['q'=>'100%','vista'=>'lista']))->assertSee($doc->fresh()->codigo_visible);
        $this->get(route('gestion-documental',['comision'=>'Ambiente']))->assertDontSee($doc->fresh()->codigo_visible);
        $this->get(route('gestion-documental',['desde'=>'2099-01-01','hasta'=>'2099-12-31']))->assertDontSee($doc->fresh()->codigo_visible);
        $this->get(route('gestion-documental',['comision'=>'Inexistente']))->assertSessionHasErrors('comision');
        $this->get(route('archivo.editar',$doc))->assertOk()->assertSee('name="numero_documento"',false);
    }
    public function test_correccion_de_transcripcion_conserva_ocr_y_advierte_metadatos_pendientes(): void
    {
        $doc=$this->documento();$this->guardar($doc);
        $this->post(route('documentos.referencia',$doc),['numero_pagina'=>1,'texto_referencia'=>'Texto verificado','revision'=>null])->assertRedirect();
        $this->assertDatabaseHas('archivos_documentales',['documento_id'=>$doc->id,'texto_revision_pendiente'=>true]);
        $this->assertSame('Secreto exclusivo del OCR',$doc->extracciones()->first()->texto_extraido);
        $this->get(route('archivo.ver',$doc))->assertSee('El texto cambió después de archivar');
        $this->guardar($doc)->assertRedirect();
        $this->assertDatabaseHas('archivos_documentales',['documento_id'=>$doc->id,'texto_revision_pendiente'=>false]);
        $this->assertDatabaseCount('archivos_documentales',1);
    }

    public function test_estadisticas_cuentan_confirmados_y_excluyen_papelera_con_filtro_documental(): void
    {
        $uno=$this->documento();$this->guardar($uno,['fecha_documento'=>'2025-06-12']);
        $dos=$this->documento();$this->guardar($dos,['comision'=>'Ambiente','fecha_documento'=>'2026-01-01']);
        $this->documento();
        $this->get(route('estadisticas',['desde'=>'2025-01-01','hasta'=>'2025-12-31']))->assertOk()->assertViewHas('total',1);
        $this->get(route('panel'))->assertOk()->assertViewHas('pendientes',1);
        $this->delete(route('archivo.eliminar',$uno),['confirmacion'=>1]);
        $this->get(route('estadisticas'))->assertOk()->assertViewHas('total',1);
        $this->get(route('panel'))->assertOk()->assertViewHas('papelera',1);
        $this->get(route('estadisticas',['hasta'=>'2025-12-31']))->assertOk()->assertViewHas('total',0);
    }

    public function test_historial_muestra_actor_y_cambios_persistidos_con_filtros(): void
    {
        $doc=$this->documento();$this->guardar($doc);
        $this->guardar($doc,['comision'=>'Ambiente']);
        $this->get(route('historial-actividad',['accion'=>'metadatos_editados']))->assertOk()->assertSee($doc->fresh()->codigo_visible)
            ->assertSee('Vialidad')->assertSee('Ambiente')->assertViewHas('actividades',fn($eventos)=>$eventos->total()===1);
        $this->assertDatabaseCount('actividades_documentales',2);
    }

    public function test_invitacion_independiente_conserva_su_tipo_sin_ocr_ni_cambio_de_codigo(): void
    {
        $doc=$this->documento();
        DB::table('metadatos_documentales')->where('documento_id',$doc->id)->delete();
        $doc->extracciones()->delete();
        $doc->update(['tipo_registro'=>'invitacion']);
        $servicio=app(MetadatosDocumentales::class);
        $servicio->inicializar($doc,'Recibido');
        // Simular una sugerencia anterior a la regla institucional, sin reescribir su evidencia.
        $registro=DB::table('metadatos_documentales')->where('documento_id',$doc->id)->where('componente','invitacion')->first();
        $legado=json_decode($registro->automaticos,true);$legado['tipo_documental']='Invitación';
        DB::table('metadatos_documentales')->where('id',$registro->id)->update(['automaticos'=>json_encode($legado)]);
        $antes=$servicio->exportar($doc,'invitacion');
        $this->assertSame('Invitación',$antes['tipo_documental']);
        $this->assertSame('Invitación',$antes['evaluacion']['automaticos']['tipo_documental']);
        $this->get(route('archivo.editar',$doc))->assertOk()->assertSee('name="revision_id"',false)->assertSee($antes['codigo_sistema']);
        $this->get(route('gestion-documental',['ubicacion'=>'pendientes']))->assertSee($doc->fresh()->codigo_visible)->assertSee($antes['codigo_sistema']);
        $this->post(route('documentos.metadatos.guardar',$doc),[
            'revision_id'=>null,'comision'=>'Sociocultura','tipo_movimiento'=>'Enviado','fecha_documento'=>null,
            'tipo_documental'=>'Invitación','resumen'=>'Participación en actividad cultural','origen'=>'archivo',
        ])->assertRedirect(route('archivo.ver',$doc));
        $despues=$servicio->exportar($doc,'invitacion');
        $this->assertSame('Invitación',$despues['tipo_documental']);
        $this->assertSame($antes['codigo_sistema'],$despues['codigo_sistema']);
        $this->assertSame($antes['evaluacion']['automaticos'],$despues['evaluacion']['automaticos']);
        $this->assertDatabaseHas('archivos_documentales',['documento_id'=>$doc->id,'comision'=>'Sociocultura','tipo_movimiento'=>'Enviado','tipo_documental'=>'Invitación','fecha_documento'=>$doc->fecha_carga->format('Y-m-d')]);
        $this->assertDatabaseMissing('metadatos_documentales',['documento_id'=>$doc->id,'componente'=>'documento']);
        $this->assertDatabaseCount('extracciones_documento',0);
        $this->get(route('gestion-documental',['q'=>$antes['codigo_sistema']]))->assertSee($doc->fresh()->codigo_visible);
        $this->assertSame($doc->hash_sha256,hash('sha256',Storage::disk('documentos')->get($doc->ruta_privada)));
        $this->post(route('documentos.metadatos.guardar',$doc),['revision_id'=>null,'comision'=>'Ambiente','tipo_movimiento'=>'Recibido'])->assertStatus(409);
        $this->assertDatabaseCount('revisiones_metadatos',1);
        $this->actingAs(User::factory()->create(['rol'=>'consulta']));
        $this->get(route('archivo.ver',$doc))->assertOk()->assertSee($antes['codigo_sistema']);
        $this->get(route('archivo.editar',$doc))->assertForbidden();
        $this->post(route('documentos.metadatos.guardar',$doc),[])->assertForbidden();
        Bus::assertNothingDispatched();Http::assertNothingSent();
    }

    public function test_metadatos_manuales_son_editables_cuando_la_ia_esta_desactivada(): void
    {
        $doc=$this->documento();
        app(\App\Services\AjustesProcesamiento::class)->guardar(false);
        DB::table('metadatos_documentales')->where('documento_id',$doc->id)->update(['estado'=>'ia_desactivada']);
        $this->get(route('archivo.editar',$doc))->assertOk()->assertSee('id="metadata-form"',false)->assertSee('Solo transcripción');
        $this->guardar($doc,['origen'=>'archivo'])->assertRedirect(route('archivo.ver',$doc));
        $this->assertDatabaseHas('archivos_documentales',['documento_id'=>$doc->id]);
        Http::assertNothingSent();Bus::assertNotDispatched(\App\Jobs\ClasificarDocumento::class);Bus::assertNotDispatched(\App\Jobs\ProcesarDocumento::class);
    }

    public function test_filtros_visibles_por_comision_movimiento_y_comunidad_incluyen_sin_comunidad(): void
    {
        $uno=$this->documento();$this->guardar($uno,['comunidad'=>'Perafán']);
        $dos=$this->documento();$this->guardar($dos,['comision'=>'Ambiente','tipo_movimiento'=>'Enviado']);
        $this->get(route('gestion-documental',['comunidad'=>'Perafán','comision'=>'Vialidad','movimiento'=>'Recibido']))
            ->assertOk()->assertSee($uno->fresh()->codigo_visible)->assertDontSee($dos->fresh()->codigo_visible)
            ->assertDontSee('id="archive-community"',false)->assertDontSee('id="archive-commission"',false)->assertDontSee('id="archive-movement"',false)
            ->assertSee('type="hidden" name="comision" value="Vialidad"',false)
            ->assertSee('type="hidden" name="movimiento" value="Recibido"',false);
        $this->get(route('gestion-documental',['comunidad'=>'__sin__']))->assertOk()->assertSee($dos->fresh()->codigo_visible)->assertDontSee($uno->fresh()->codigo_visible);
        $this->get(route('gestion-documental',['comunidad'=>'NoExiste']))->assertSessionHasErrors('comunidad');
        $this->get(route('gestion-documental',['comision'=>'Ambiente','movimiento'=>'Enviado','vista'=>'lista','q'=>'inexistente']))
            ->assertSee(route('gestion-documental',['ubicacion'=>'todos','comision'=>'Ambiente','movimiento'=>'Enviado','vista'=>'lista']));
    }
}
