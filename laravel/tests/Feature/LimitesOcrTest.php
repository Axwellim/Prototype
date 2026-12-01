<?php

namespace Tests\Feature;

use App\Jobs\ProcesarDocumento;
use App\Models\User;
use App\Services\LimitesOcr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LimitesOcrTest extends TestCase
{
    use RefreshDatabase;

    private function datos(array $extra = []): array
    {
        return array_replace(['max_upload_mb'=>5,'http_timeout'=>60,'job_timeout'=>100,
            'version'=>app(LimitesOcr::class)->version()], $extra);
    }

    public function test_guarda_y_aplica_limites_en_carga_y_en_nuevas_tareas_sin_cambiar_ia(): void
    {
        Storage::fake('documentos');
        $this->actingAs(User::factory()->create());
        DB::table('ajustes_procesamiento')->insert(['clave'=>'proveedor_ia','activo'=>true,'valor'=>'gemini']);
        $this->get(route('configuracion.ocr'))->assertOk()->assertSee('Guardar límites');
        $this->put(route('configuracion.ocr.guardar'), $this->datos())->assertRedirect(route('configuracion.ocr'))->assertSessionHasNoErrors();
        $job = new ProcesarDocumento(1, 'prueba');
        $this->assertSame(100,$job->timeout);
        $this->assertSame(60,$job->httpTimeout);
        $this->get(route('documentos.index'))->assertOk()->assertSee('data-max-bytes="5210112"',false);
        $this->put(route('configuracion.ocr.guardar'), $this->datos(['max_upload_mb'=>1,'http_timeout'=>80,'job_timeout'=>120]))->assertSessionHasNoErrors();
        $this->post(route('documentos.store'),['archivo'=>UploadedFile::fake()->create('grande.pdf',2048,'application/pdf')])->assertSessionHasErrors('archivo');
        $nuevo = new ProcesarDocumento(1, 'otra');
        $this->assertSame(120,$nuevo->timeout);
        $this->assertSame(80,$nuevo->httpTimeout);
        $previo = unserialize(serialize($job));
        $this->assertSame(100,$previo->timeout);
        $this->assertSame(60,$previo->httpTimeout);
        $this->assertDatabaseHas('ajustes_procesamiento',['clave'=>'proveedor_ia','valor'=>'gemini']);
        $this->assertDatabaseHas('actividades_documentales',['accion'=>'limites_ocr_actualizados']);
    }

    public function test_rechaza_tiempos_incompatibles_excesos_y_formularios_obsoletos(): void
    {
        $this->actingAs(User::factory()->create());
        foreach ([['http_timeout'=>90,'job_timeout'=>100],['max_upload_mb'=>9999],['job_timeout'=>99999],['max_upload_mb'=>0]] as $extra) {
            $this->put(route('configuracion.ocr.guardar'), $this->datos($extra))->assertSessionHasErrors();
        }
        $this->assertDatabaseMissing('ajustes_procesamiento',['clave'=>'limites_ocr']);
        $viejos = $this->datos();
        $this->put(route('configuracion.ocr.guardar'),$viejos)->assertSessionHasNoErrors();
        $this->put(route('configuracion.ocr.guardar'),array_replace($viejos,['http_timeout'=>50]))->assertSessionHasErrors('version');
        $this->assertSame(60,app(LimitesOcr::class)->valores()['http_timeout']);
    }

    public function test_solo_administrador_puede_consultar_y_guardar(): void
    {
        $this->get(route('configuracion.ocr'))->assertRedirect(route('login'));
        $this->put(route('configuracion.ocr.guardar'),[])->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['rol'=>'consulta']));
        $this->get(route('configuracion.ocr'))->assertForbidden();
        $this->put(route('configuracion.ocr.guardar'),$this->datos())->assertForbidden();
        $this->assertDatabaseMissing('ajustes_procesamiento',['clave'=>'limites_ocr']);
    }

    public function test_el_procesador_recibe_el_tiempo_capturado_al_encolar(): void
    {
        Storage::fake('documentos');
        $this->actingAs(User::factory()->create());
        $this->put(route('configuracion.ocr.guardar'), $this->datos())->assertSessionHasNoErrors();
        config(['documentos.processor_token'=>str_repeat('x',32),'documentos.processor_url'=>'http://127.0.0.1:8002']);
        $uuid = (string) \Illuminate\Support\Str::uuid();
        $imagen = UploadedFile::fake()->image('original.png');
        $bytes = file_get_contents($imagen->getRealPath());
        $ruta = 'originales/'.$uuid.'.png';
        Storage::disk('documentos')->put($ruta,$bytes);
        $doc = \App\Models\DocumentoPrueba::create(['uuid'=>$uuid,'nombre_original'=>'original.png','tipo_archivo'=>'png',
            'ruta_privada'=>$ruta,'hash_sha256'=>hash('sha256',$bytes),'tamano_bytes'=>strlen($bytes),
            'estado_procesamiento'=>'pendiente','solicitud_uuid'=>$uuid,'fecha_carga'=>now(),'modo_ocr'=>'automatico']);
        $job = new ProcesarDocumento($doc->id,$uuid);
        $this->put(route('configuracion.ocr.guardar'),$this->datos(['http_timeout'=>80,'job_timeout'=>120]))->assertSessionHasNoErrors();
        $tiempo = null;
        \Illuminate\Support\Facades\Http::fake(function ($request,$options) use (&$tiempo) {
            $tiempo = $options['timeout'];
            return \Illuminate\Support\Facades\Http::response([],500);
        });
        try {
            $job->handle(app(\App\Services\ProcesadorDocumental::class));
            $this->fail('Se esperaba el error simulado del procesador.');
        } catch (\App\Exceptions\ProcesamientoFallido $e) {
            $this->assertSame(60,(int)$tiempo);
            $this->assertSame(100,$job->timeout);
        }
    }
}
