<?php
namespace Tests\Feature;

use App\Models\User;
use App\Models\DocumentoPrueba;
use App\Services\BusquedaSemantica;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ComisionesUsuarioTest extends TestCase
{
    use RefreshDatabase;
    private function datos(User $u, array $extra=[]): array
    {
        $u->refresh();return array_replace(['name'=>$u->name,'username'=>$u->username,'email'=>$u->email,'rol'=>$u->rol,'activo'=>1,'version_cuenta'=>$u->version_cuenta],$extra);
    }
    private function archivado(string $comision): DocumentoPrueba
    {
        $uuid=(string)Str::uuid();$pdf="%PDF-1.4\nprueba\n%%EOF";$ruta='normalizados/'.$uuid.'/'.Str::uuid().'.pdf';
        Storage::disk('documentos')->put($ruta,$pdf);Storage::disk('documentos')->put('originales/'.$uuid.'.pdf',$pdf);
        $d=DocumentoPrueba::create(['uuid'=>$uuid,'nombre_original'=>'documento.pdf','tipo_archivo'=>'pdf','estado_procesamiento'=>'completado','numero_paginas'=>1,'fecha_carga'=>now(),
            'ruta_privada'=>'originales/'.$uuid.'.pdf','ruta_pdf'=>$ruta,'tamano_bytes'=>strlen($pdf),'tamano_pdf'=>strlen($pdf),'hash_sha256'=>hash('sha256',$pdf),'hash_pdf'=>hash('sha256',$pdf)]);
        $valores=['comision'=>$comision,'tipo_movimiento'=>'Recibido','fecha_documento'=>'2026-11-30','resumen'=>'Texto de prueba'];
        $m=DB::table('metadatos_documentales')->insertGetId(['documento_id'=>$d->id,'componente'=>'documento','codigo_sistema'=>'PRUEBA-'.$d->id,'estado'=>'revisado','automaticos'=>json_encode($valores),'created_at'=>now(),'updated_at'=>now()]);
        $r=DB::table('revisiones_metadatos')->insertGetId(['metadato_id'=>$m,'usuario_id'=>auth()->id(),'valores'=>json_encode($valores),'created_at'=>now(),'updated_at'=>now()]);
        DB::table('archivos_documentales')->insert($valores+['documento_id'=>$d->id,'revision_id'=>$r,'archivado_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        return $d;
    }
    public function test_admin_asigna_una_varias_o_todas_y_cambiar_permisos_revoca_sesiones(): void
    {
        $admin=User::factory()->create();$u=User::factory()->create(['rol'=>'consulta']);$this->actingAs($admin);
        $this->get(route('configuracion.usuarios.editar',$u))->assertOk()->assertSee('Comisiones que puede consultar');
        $u->refresh();
        foreach([['Vialidad'],['Ambiente','Vialidad'],null] as $seleccion){
            $version=$u->version_acceso;
            $this->put(route('configuracion.usuarios.actualizar',$u),$this->datos($u,['acceso_comisiones'=>$seleccion===null?'todas':'seleccionadas'] + ($seleccion===null?[]:['comisiones'=>$seleccion])))
                ->assertRedirect(route('configuracion.usuarios'))->assertSessionHasNoErrors();
            $u->refresh();$this->assertSame($seleccion,$u->comisiones_consulta);$this->assertSame($version+1,$u->version_acceso);
        }
        $this->assertDatabaseHas('actividades_documentales',['accion'=>'usuario_actualizado']);
        $this->actingAs($u)->withSession(['version_acceso'=>$u->version_acceso-1])->get(route('gestion-documental'))->assertRedirect(route('login'));
    }
    public function test_rechaza_lista_vacia_comisiones_inexistentes_y_autoconcesion(): void
    {
        $admin=User::factory()->create();$u=User::factory()->create(['rol'=>'consulta']);$this->actingAs($admin);
        foreach([[],['Comisión inexistente']] as $lista)$this->putJson(route('configuracion.usuarios.actualizar',$u),$this->datos($u,['acceso_comisiones'=>'seleccionadas','comisiones'=>$lista]))->assertUnprocessable();
        $this->actingAs($u)->putJson(route('configuracion.usuarios.actualizar',$u),$this->datos($u,['acceso_comisiones'=>'todas']))->assertForbidden();
    }
    public function test_crear_cuenta_guarda_su_asignacion_y_todas_incluye_comisiones_nuevas(): void
    {
        $this->actingAs(User::factory()->create());
        $this->post(route('configuracion.usuarios.guardar'),['name'=>'Consulta limitada','username'=>'consulta.limitada','rol'=>'consulta','activo'=>1,'password'=>'ClaveLargaSoloPruebas','password_confirmation'=>'ClaveLargaSoloPruebas','acceso_comisiones'=>'seleccionadas','comisiones'=>['Ambiente','Vialidad']])->assertSessionHasNoErrors();
        $u=User::where('username','consulta.limitada')->firstOrFail();$this->assertSame(['Ambiente','Vialidad'],$u->comisiones_consulta);
        $this->get(route('configuracion.usuarios.editar',$u))->assertOk()->assertSee('Seleccionar una o varias comisiones');
        $todas=User::factory()->create(['rol'=>'consulta']);
        config(['clasificacion.comisiones.Nueva Comisión'=>'NUE']);
        $this->assertContains('Nueva Comisión',$todas->comisionesVisibles());
        $this->assertNotContains('Nueva Comisión',$u->comisionesVisibles());
    }
    public function test_filtra_carpetas_resultados_y_bloquea_archivos_por_url_directa(): void
    {
        Storage::fake('documentos');$admin=User::factory()->create();$this->actingAs($admin);
        $permitido=$this->archivado('Vialidad');$otro=$this->archivado('Ambiente');
        $consulta=User::factory()->create(['rol'=>'consulta','comisiones_consulta'=>['Vialidad']]);$this->actingAs($consulta);
        $this->get(route('gestion-documental',['modo'=>'normal']))->assertOk()->assertSee('Vialidad')->assertDontSee('Ambiente');
        $this->get(route('gestion-documental',['modo'=>'normal','buscar'=>1]))->assertOk()->assertSee($permitido->codigo_visible)->assertDontSee($otro->codigo_visible);
        $this->get(route('gestion-documental',['comision'=>'Ambiente']))->assertForbidden();
        foreach(['archivo.ver','archivo.descargar','documentos.original','documentos.pdf','documentos.invitacion'] as $ruta)$this->get(route($ruta,$otro))->assertNotFound();
        $this->get(route('archivo.ver',$permitido))->assertOk();
        $this->get(route('documentos.pdf',$permitido))->assertOk();
        $this->actingAs($admin)->get(route('archivo.ver',$otro))->assertOk();
        $consulta->comisiones_consulta=null;$consulta->save();$this->actingAs($consulta)->get(route('archivo.ver',$otro))->assertOk();
    }
    public function test_busqueda_inteligente_solo_recibe_candidatos_permitidos(): void
    {
        Storage::fake('documentos');$this->actingAs(User::factory()->create());
        $a=$this->archivado('Vialidad');$this->archivado('Ambiente');
        $this->actingAs(User::factory()->create(['rol'=>'consulta','comisiones_consulta'=>['Vialidad']]));
        $this->mock(BusquedaSemantica::class,function($mock)use($a){$mock->shouldReceive('activa')->andReturn(true);$mock->shouldReceive('buscar')->once()->with([$a->id],'maquinaria')->andReturn(['coincidencias'=>[],'omitidos'=>0]);});
        $this->get(route('gestion-documental',['modo'=>'inteligente','q'=>'maquinaria','buscar'=>1]))->assertOk();
    }
    public function test_administrador_limitado_no_puede_leer_modificar_ni_eliminar_documentos_ajenos(): void
    {
        Storage::fake('documentos');$root=User::factory()->create(['es_superusuario'=>true]);$this->actingAs($root);
        $a=$this->archivado('Vialidad');$b=$this->archivado('Ambiente');
        $u=User::factory()->create(['rol'=>'administrador','comisiones_consulta'=>['Vialidad']]);$this->actingAs($u);
        $this->get(route('documentos.index'))->assertOk()->assertSee($a->codigo_visible)->assertDontSee($b->codigo_visible);
        $this->getJson(route('documentos.estados',['uuids'=>[$a->uuid,$b->uuid]]))->assertOk()->assertJsonCount(1,'documentos')->assertJsonPath('documentos.0.uuid',$a->uuid);
        foreach(['archivo.ver','archivo.editar','archivo.descargar','documentos.original','documentos.pdf','documentos.revision'] as $ruta)$this->get(route($ruta,$b))->assertNotFound();
        $this->post(route('documentos.metadatos.guardar',$b),['revision_id'=>null,'comision'=>'Vialidad','tipo_movimiento'=>'Recibido'])->assertNotFound();
        $this->post(route('documentos.metadatos.guardar',$a),['revision_id'=>null,'comision'=>'Ambiente','tipo_movimiento'=>'Recibido'])->assertForbidden();
        $this->post(route('archivo.papelera-seleccion'),['confirmacion'=>1,'documentos'=>[$a->uuid,$b->uuid]])->assertNotFound();
        $this->assertNotSoftDeleted($a);$this->assertNotSoftDeleted($b);
        $this->delete(route('documentos.destroy-many'),['confirmacion'=>1,'alcance'=>'todos'])->assertRedirect();
        $this->assertNotNull($a->fresh()->historial_oculto_at);$this->assertNull($b->fresh()->historial_oculto_at);
        $this->get(route('configuracion.usuarios'))->assertForbidden();
        $this->put(route('configuracion.usuarios.actualizar',$u),$this->datos($u,['acceso_comisiones'=>'todas']))->assertForbidden();
        $this->assertSame(1,app(\App\Services\EstadisticasDocumentales::class)->consultar([],$u)['total']);
        $this->get(route('estadisticas'))->assertOk();
    }

    public function test_superusuario_es_permanente_y_no_puede_ser_restringido_por_otro_administrador(): void
    {
        $root=User::factory()->create(['name'=>'Operador Imantag','username'=>'operador','es_superusuario'=>true]);
        $admin=User::factory()->create();$this->actingAs($admin);
        $this->get(route('configuracion.usuarios.editar',$root))->assertForbidden();
        $this->put(route('configuracion.usuarios.actualizar',$root),$this->datos($root,['acceso_comisiones'=>'seleccionadas','comisiones'=>['Vialidad']]))->assertForbidden();
        $this->actingAs($root);
        foreach([['activo'=>0],['rol'=>'consulta'],['acceso_comisiones'=>'seleccionadas','comisiones'=>['Vialidad']]] as $cambio)
            $this->put(route('configuracion.usuarios.actualizar',$root),$this->datos($root,$cambio))->assertSessionHasErrors('rol');
        $this->put(route('configuracion.usuarios.actualizar',$root),$this->datos($root,['name'=>'Nombre modificado']))->assertSessionHasNoErrors();
        $this->assertTrue($root->fresh()->esSuperusuario());$this->assertFalse($root->fresh()->accesoLimitado());
        $root->comisiones_consulta=['Vialidad'];$this->assertFalse($root->accesoLimitado());
    }

    public function test_nuevo_admin_admite_comisiones_y_no_puede_autoproclamarse_superusuario(): void
    {
        $this->actingAs(User::factory()->create(['es_superusuario'=>true]));
        $this->post(route('configuracion.usuarios.guardar'),['name'=>'Administrador limitado','username'=>'admin.limitado','rol'=>'administrador','activo'=>1,'password'=>'ClaveLargaSoloPruebas','password_confirmation'=>'ClaveLargaSoloPruebas','acceso_comisiones'=>'seleccionadas','comisiones'=>['Vialidad'],'es_superusuario'=>true])->assertSessionHasNoErrors();
        $u=User::where('username','admin.limitado')->firstOrFail();$this->assertTrue($u->accesoLimitado());$this->assertFalse($u->esSuperusuario());
        $this->assertSame(['Vialidad'],$u->comisiones_consulta);
    }

    public function test_cargas_pendientes_solo_se_muestran_al_administrador_que_las_subio(): void
    {
        Storage::fake('documentos');$this->actingAs(User::factory()->create());
        $propia=$this->archivado('Vialidad');$ajena=$this->archivado('Vialidad');
        $u=User::factory()->create(['comisiones_consulta'=>['Vialidad']]);
        foreach([$propia,$ajena] as $d){DB::table('archivos_documentales')->where('documento_id',$d->id)->delete();DB::table('metadatos_documentales')->where('documento_id',$d->id)->update(['automaticos'=>null]);$d->forceFill(['estado_procesamiento'=>'pendiente','creado_por'=>$d->id===$propia->id?$u->id:auth()->id()])->save();}
        $this->actingAs($u)->getJson(route('documentos.estados',['uuids'=>[$propia->uuid,$ajena->uuid]]))->assertJsonCount(1,'documentos')->assertJsonPath('documentos.0.uuid',$propia->uuid);
    }
}
