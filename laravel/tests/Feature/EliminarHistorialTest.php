<?php

namespace Tests\Feature;

use App\Models\DocumentoPrueba;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class EliminarHistorialTest extends TestCase
{
    use RefreshDatabase;

    public function test_elimina_solo_los_seleccionados_y_conserva_archivos_y_transcripciones(): void
    {
        Storage::fake('documentos');
        $this->actingAs(User::factory()->create());
        $primero = $this->documento();
        $segundo = $this->documento();
        $otro = $this->documento();
        $this->archivar($primero);
        $this->archivar($segundo);
        Storage::disk('documentos')->put($primero->ruta_privada, 'original');
        $primero->extracciones()->create(['numero_pagina' => 1, 'texto_extraido' => 'Transcripción conservada', 'metodo_extraccion' => 'ocr', 'duracion_ms' => 10]);
        $this->get('/documentos')->assertOk()->assertSee('Quitar seleccionados del historial')->assertSee('Limpiar historial');
        $this->delete('/documentos', ['alcance' => 'seleccionados', 'confirmacion' => 1, 'documentos' => [$primero->uuid, $segundo->uuid]])->assertRedirect('/documentos');
        $this->assertNotSoftDeleted($primero);
        $this->assertNotSoftDeleted($segundo);
        $this->assertNotNull($primero->fresh()->historial_oculto_at);
        $this->assertNotNull($segundo->fresh()->historial_oculto_at);
        $this->assertNotSoftDeleted($otro);
        Storage::disk('documentos')->assertExists($primero->ruta_privada);
        $this->assertSame('Transcripción conservada', $primero->extracciones()->firstOrFail()->texto_extraido);
        $this->get('/documentos')->assertDontSee($primero->uuid)->assertSee($otro->uuid);
    }

    public function test_todo_incluye_otras_paginas_y_omite_documentos_en_procesamiento(): void
    {
        $this->actingAs(User::factory()->create());
        for ($i = 0; $i < 17; $i++) $this->archivar($this->documento());
        $ocupado = $this->documento('procesando');
        $this->delete('/documentos', ['alcance' => 'todos', 'confirmacion' => 1])->assertRedirect('/documentos')
            ->assertSessionHas('status', fn ($mensaje) => str_contains($mensaje, '17 documento(s)') && str_contains($mensaje, '1 documento(s) permanecen'));
        $this->assertSame(18, DocumentoPrueba::count());
        $this->assertSame(1, DocumentoPrueba::whereNull('historial_oculto_at')->count());
        $this->assertNotSoftDeleted($ocupado);
        $this->assertSame(0, DocumentoPrueba::onlyTrashed()->count());
    }

    public function test_no_se_puede_borrar_sin_sesion_confirmacion_o_seleccion_valida(): void
    {
        $doc = $this->documento();
        $this->delete('/documentos', ['alcance' => 'todos', 'confirmacion' => 1])->assertRedirect('/ingresar');
        $this->actingAs(User::factory()->create());
        $this->deleteJson('/documentos', ['alcance' => 'todos'])->assertUnprocessable();
        $this->deleteJson('/documentos', ['alcance' => 'seleccionados', 'confirmacion' => 1])->assertUnprocessable();
        $this->deleteJson('/documentos', ['alcance' => 'seleccionados', 'confirmacion' => 1, 'documentos' => ['invalido']])->assertUnprocessable();
        $this->assertNotSoftDeleted($doc);
    }

    public function test_limpiar_historial_conserva_documento_archivado_fuera_de_la_papelera(): void
    {
        Storage::fake('documentos');\Illuminate\Support\Facades\Bus::fake();
        $this->actingAs(User::factory()->create(['rol'=>'administrador']));
        $doc=$this->documento();
        $doc->extracciones()->create(['numero_pagina'=>1,'texto_extraido'=>'Oficio conservado','metodo_extraccion'=>'digital','duracion_ms'=>1]);
        app(\App\Services\MetadatosDocumentales::class)->inicializar($doc,null);
        $this->post(route('documentos.metadatos.guardar',$doc),['revision_id'=>null,'comision'=>'Vialidad','tipo_movimiento'=>'Recibido'])->assertRedirect();
        $this->delete('/documentos',['alcance'=>'todos','confirmacion'=>1])->assertRedirect();
        $this->get('/documentos')->assertDontSee($doc->uuid);
        $this->get(route('gestion-documental',['buscar'=>1]))->assertOk()->assertSee($doc->fresh()->codigo_visible);
        $this->get(route('gestion-documental',['ubicacion'=>'papelera']))->assertOk()->assertDontSee($doc->fresh()->codigo_visible);
        $this->assertDatabaseHas('archivos_documentales',['documento_id'=>$doc->id]);
        $this->assertNotSoftDeleted($doc);
    }
    public function test_no_permite_quitar_un_documento_listo_sin_archivar(): void
    {
        $this->actingAs(User::factory()->create());
        $listo=$this->documento();
        $this->getJson('/documentos/estados?uuids[]='.$listo->uuid)->assertJsonPath('documentos.0.puede_quitar_historial',false);
        $this->delete('/documentos',['alcance'=>'seleccionados','confirmacion'=>1,'documentos'=>[$listo->uuid]])->assertRedirect('/documentos');
        $this->assertNull($listo->fresh()->historial_oculto_at);
        $this->assertNotSoftDeleted($listo);
        $otro=$this->documento();
        $this->deleteJson('/documentos/'.$otro->uuid,['confirmacion'=>1])->assertConflict();
        $this->assertNull($otro->fresh()->historial_oculto_at);
        $this->delete('/documentos',['alcance'=>'todos','confirmacion'=>1])->assertRedirect('/documentos');
        $this->assertNull($listo->fresh()->historial_oculto_at);
        $this->assertNull($otro->fresh()->historial_oculto_at);
    }

    public function test_limpieza_conserva_documentos_en_proceso_y_las_revisiones_pendientes(): void
    {
        $this->actingAs(User::factory()->create(['rol'=>'administrador']));
        $pendientes=[];
        foreach(['pendiente','procesando','error','ilegible'] as $estado) {
            $doc=$this->documento($estado);$pendientes[]=$doc;
            $this->deleteJson('/documentos/'.$doc->uuid,['confirmacion'=>1])->assertConflict();
        }
        $revisar=$this->documento();$this->archivar($revisar);
        \Illuminate\Support\Facades\DB::table('archivos_documentales')->where('documento_id',$revisar->id)->update(['texto_revision_pendiente'=>true]);
        $pendientes[]=$revisar;
        $clasificando=$this->documento();$this->archivar($clasificando);
        \Illuminate\Support\Facades\DB::table('metadatos_documentales')->where('documento_id',$clasificando->id)->update(['estado'=>'en_cola']);
        $pendientes[]=$clasificando;
        $terminado=$this->documento();$this->archivar($terminado);
        $this->delete('/documentos',['alcance'=>'todos','confirmacion'=>1])->assertRedirect();
        foreach($pendientes as $doc) {
            $this->assertNull($doc->fresh()->historial_oculto_at);
            $this->getJson('/documentos/estados?uuids[]='.$doc->uuid)->assertJsonPath('documentos.0.puede_quitar_historial',false);
        }
        $this->assertNotNull($terminado->fresh()->historial_oculto_at);
    }

    private function archivar(DocumentoPrueba $doc): void
    {
        $db=\Illuminate\Support\Facades\DB::class;
        $meta=$db::table('metadatos_documentales')->insertGetId(['documento_id'=>$doc->id,'componente'=>'documento','estado'=>'revisado','created_at'=>now(),'updated_at'=>now()]);
        $revision=$db::table('revisiones_metadatos')->insertGetId(['metadato_id'=>$meta,'usuario_id'=>auth()->id(),'valores'=>'{}','created_at'=>now(),'updated_at'=>now()]);
        $db::table('archivos_documentales')->insert(['documento_id'=>$doc->id,'revision_id'=>$revision,'comision'=>'Vialidad','tipo_movimiento'=>'Recibido','fecha_documento'=>'2026-11-21','archivado_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
    }

    private function documento(string $estado = 'completado'): DocumentoPrueba
    {
        $uuid = (string) Str::uuid();
        return DocumentoPrueba::create([
            'uuid' => $uuid, 'nombre_original' => 'prueba-'.$uuid.'.png', 'tipo_archivo' => 'png',
            'tamano_bytes' => 10, 'hash_sha256' => str_repeat('a', 64), 'ruta_privada' => 'originales/'.$uuid.'.png',
            'estado_procesamiento' => $estado, 'fecha_carga' => now(), 'modo_ocr' => 'automatico',
        ]);
    }
}
