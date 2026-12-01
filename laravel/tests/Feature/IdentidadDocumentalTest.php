<?php
namespace Tests\Feature;

use App\Models\DocumentoPrueba;
use App\Models\User;
use App\Services\MetadatosDocumentales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class IdentidadDocumentalTest extends TestCase
{
    use RefreshDatabase;
    private const CODIGO='GADIM-2026-0526-AGR-VIA-08-CAB-AG-2026-0084';
    protected function setUp(): void { parent::setUp();Storage::fake('documentos');Bus::fake();$this->actingAs(User::factory()->create()); }
    private function documento(string $tipo='documento'): DocumentoPrueba {
        $uuid=(string)Str::uuid();$pdf="%PDF-1.4\n%%EOF";$ruta='normalizados/'.$uuid.'/'.Str::uuid().'.pdf';
        Storage::disk('documentos')->put($ruta,$pdf);Storage::disk('documentos')->put('originales/'.$uuid.'.pdf',$pdf);
        $d=DocumentoPrueba::create(['uuid'=>$uuid,'nombre_original'=>'nombre-antiguo-que-no-debe-aparecer.pdf','tipo_archivo'=>'pdf',
            'tipo_registro'=>$tipo,'estado_procesamiento'=>'completado','numero_paginas'=>1,'fecha_carga'=>now(),
            'ruta_privada'=>'originales/'.$uuid.'.pdf','ruta_pdf'=>$ruta,'tamano_bytes'=>strlen($pdf),'tamano_pdf'=>strlen($pdf),
            'hash_sha256'=>hash('sha256',$pdf),'hash_pdf'=>hash('sha256',$pdf)]);
        $d->extracciones()->create(['numero_pagina'=>1,'texto_extraido'=>'Contenido digital del documento.','metodo_extraccion'=>'digital','duracion_ms'=>1]);
        app(MetadatosDocumentales::class)->inicializar($d,null);
        DB::table('metadatos_documentales')->where('documento_id',$d->id)->update(['codigo_sistema'=>self::CODIGO,'estado'=>'requiere_revision']);
        return $d;
    }
    public function test_historial_y_revision_muestran_codigo_sin_nombre_del_archivo(): void {
        $d=$this->documento();
        $this->get(route('documentos.index'))->assertOk()->assertSee(self::CODIGO)->assertSee('Código / fecha')->assertDontSee($d->nombre_original);
        $this->get(route('documentos.revision',$d))->assertOk()->assertSee(self::CODIGO)->assertDontSee($d->nombre_original);
        $this->get(route('gestion-documental',['ubicacion'=>'pendientes']))->assertOk()->assertSee(self::CODIGO)->assertDontSee($d->nombre_original);
        $this->get(route('archivo.ver',$d))->assertOk()->assertSee(self::CODIGO)->assertDontSee($d->nombre_original);
        $this->getJson(route('documentos.estados',['uuids'=>[$d->uuid]]))->assertJsonPath('documentos.0.codigo_visible',self::CODIGO);
    }
    public function test_descargas_usan_codigo_sin_renombrar_ni_modificar_archivos_guardados(): void {
        $d=$this->documento();$ruta=$d->ruta_privada;$hash=$d->hash_sha256;
        $this->get(route('archivo.descargar',$d))->assertOk()->assertDownload(self::CODIGO.'.pdf');
        $this->get(route('documentos.pdf',$d))->assertOk()->assertHeader('Content-Disposition','inline; filename="'.self::CODIGO.'.pdf"');
        $this->assertSame($ruta,$d->fresh()->ruta_privada);$this->assertSame($hash,$d->fresh()->hash_sha256);
    }
    public function test_sin_codigo_no_recurre_al_nombre_y_la_invitacion_usa_su_propio_codigo(): void {
        $d=$this->documento();DB::table('metadatos_documentales')->where('documento_id',$d->id)->update(['codigo_sistema'=>null]);
        $this->assertSame('Código pendiente',$d->fresh()->codigo_visible);
        $inv=$this->documento('invitacion');
        $this->assertSame(self::CODIGO,$inv->codigo_visible);
        $this->get(route('documentos.revision',$inv))->assertOk()->assertSee(self::CODIGO)->assertDontSee($inv->nombre_original);
    }
}
