<?php

namespace Tests\Feature;

use App\Exceptions\ProcesamientoFallido;
use App\Jobs\ProcesarDocumento;
use App\Models\DocumentoPrueba;
use App\Services\DeteccionInvitacion;
use App\Services\ProcesadorDocumental;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DeteccionInvitacionTest extends TestCase
{
    use RefreshDatabase;

    private const INVITACION = "[Página 1]\nEl Gobierno Autónomo Descentralizado\ntiene el honor de invitar a usted\na la ceremonia de inauguración del Parque Central\nLugar: Plaza principal\nFecha: 4 de abril de 2026\nHora: 10:00";

    private const OFICIO_QUE_INVITA = "[Página 1]\nIbarra, 08 de octubre de 2026\nOficio N°509 -2026- PR.\nIngeniera\nPRESIDENTA DEL GAD PARROQUIAL\nPresente. –\nDe mi consideración:\nLa Universidad celebra cincuenta años de vida institucional.\nTengo el honor de invitar a usted a acompañarnos en los actos conmemorativos, conforme al programa que adjuntamos.\nSerá un honor contar con su presencia en la Sesión Solemne, el jueves 29 de octubre, a las 10h00.\nAgradeceremos confirmar su asistencia.\nAtentamente,\nPRORRECTORA\n[Página 2]\nLa Universidad tiene el honor de invitar a usted a los actos conmemorativos\nSesión Solemne\nCentro de Convenciones";

    private const OFICIO_REUNION = "[Página 1]\nIbarra, 2 de abril de 2026\nOficio Nro. GADIM-2026-0123-O\nSeñor\nJuan Pérez\nPresente.\nDe mi consideración:\nMe permito invitarle a la reunión de seguimiento del proyecto de riego, en el salón parroquial a las 10:00.\nAtentamente,\nMaría López";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('documentos');
        Http::preventStrayRequests();
        config(['documentos.processor_token' => str_repeat('t', 64), 'documentos.processor_url' => 'http://127.0.0.1:8002']);
    }

    public function test_reconoce_invitaciones_sin_confundir_oficios(): void
    {
        $deteccion = app(DeteccionInvitacion::class);
        $this->assertTrue($deteccion->esInvitacion(self::INVITACION));
        $this->assertTrue($deteccion->esInvitacion("INVITACIÓN\nAcompáñenos en la celebración por el aniversario\nSalón de eventos, 19h00\nR.S.V.P."));
        $this->assertTrue($deteccion->esInvitacion(self::OFICIO_QUE_INVITA), 'Una carta formal que invita a un acto ceremonial es invitación.');
        $this->assertFalse($deteccion->esInvitacion(self::OFICIO_REUNION), 'Convocar a una reunión de trabajo sigue siendo oficio.');
        $this->assertFalse($deteccion->esInvitacion("Oficio Nro. 45-2026\nPresente.\nTenemos el honor de invitar a usted a la inauguración del coliseo, a las 10h00.\nAsimismo, solicitamos de la manera más comedida su apoyo con transporte.\nAtentamente,"), 'Si pide apoyo, es oficio.');
        $this->assertFalse($deteccion->esInvitacion("OFICIO Nro. GADIM-2026-0123-O\nPresente.\nEn atención a su invitación, informamos el avance de obra a la fecha.\nAtentamente,"));
        $this->assertFalse($deteccion->esInvitacion("Ibarra, 2 de abril de 2026\nSolicito apoyo con transporte para la comunidad.\nAtentamente,"));
        $this->assertFalse($deteccion->esInvitacion("CONVENIO de cooperación\nSe invita a las partes a la firma en el salón"));
        $this->assertFalse($deteccion->esInvitacion('   '));
    }

    public function test_documento_detectado_como_invitacion_sigue_el_flujo_de_invitaciones(): void
    {
        Bus::fake();
        app(\App\Services\AjustesProcesamiento::class)->guardarProveedor('gemini', 'gemini-3.5-flash-lite', 'clave-ficticia-de-pruebas');
        $doc = $this->procesar(self::OFICIO_QUE_INVITA);
        $this->assertSame('completado', $doc->estado_procesamiento, (string) $doc->error_procesamiento);
        $this->assertSame('invitacion', $doc->tipo_registro);
        $this->assertDatabaseMissing('metadatos_documentales', ['documento_id' => $doc->id, 'componente' => 'documento']);
        $registro = DB::table('metadatos_documentales')->where('documento_id', $doc->id)->where('componente', 'invitacion')->first();
        $this->assertSame('en_cola', $registro->estado);
        $this->assertSame(DeteccionInvitacion::METODO, json_decode($registro->diagnostico, true)['tipo_registro_origen']);
        $this->assertSame('Político Institucional', json_decode($registro->automaticos, true)['comision']);
        Bus::assertDispatched(\App\Jobs\AnalizarInvitacion::class, 1);
        Bus::assertNotDispatched(\App\Jobs\ClasificarDocumento::class);
        $this->assertDatabaseCount('ejecuciones_clasificacion', 0);
        // La revisión de la invitación muestra la vista previa del PDF, como los oficios.
        $this->actingAs(\App\Models\User::factory()->create(['rol' => 'administrador']))
            ->get(route('documentos.revision', ['documento' => $doc, 'pagina' => 1]))->assertOk()
            ->assertSee('id="invitation-preview"', false)->assertSee(route('documentos.pdf', $doc), false)->assertSee('invitacion-preview.js', false);
    }

    public function test_oficio_sigue_clasificandose_como_antes(): void
    {
        Bus::fake();
        app(\App\Services\AjustesProcesamiento::class)->guardarProveedor('gemini', 'gemini-3.5-flash-lite', 'clave-ficticia-de-pruebas');
        $doc = $this->procesar(self::OFICIO_REUNION);
        $this->assertSame('documento', $doc->tipo_registro);
        $this->assertDatabaseMissing('metadatos_documentales', ['documento_id' => $doc->id, 'componente' => 'invitacion']);
        Bus::assertNotDispatched(\App\Jobs\AnalizarInvitacion::class);
        Bus::assertDispatched(\App\Jobs\ClasificarDocumento::class, 1);
    }

    public function test_segunda_revision_tras_clasificar_convierte_y_conserva_el_movimiento(): void
    {
        Bus::fake();
        // OCR deficiente: la primera revisión no reconoce la invitación.
        $doc = $this->procesar("[Página 1]\nOfic N509 2026\nPresen te\nT ngo el hon r de inv tar\nAtentamente");
        $this->assertSame('documento', $doc->tipo_registro);
        DB::table('ejecuciones_clasificacion')->insert(['id' => (string) Str::uuid(), 'documento_id' => $doc->id, 'estado' => 'completado',
            'modelo' => 'gemini:prueba', 'version_prompt' => 'v', 'created_at' => now(), 'updated_at' => now()]);
        $convertido = DB::transaction(fn () => app(DeteccionInvitacion::class)->convertirSiCorresponde(
            DocumentoPrueba::whereKey($doc->id)->lockForUpdate()->first(), self::OFICIO_QUE_INVITA, 'Recibido', 'clasificacion'));
        $this->assertTrue($convertido);
        $this->assertSame('invitacion', $doc->fresh()->tipo_registro);
        $registro = DB::table('metadatos_documentales')->where('documento_id', $doc->id)->where('componente', 'invitacion')->first();
        $this->assertSame('Recibido', json_decode($registro->automaticos, true)['tipo_movimiento']);
        $diagnostico = json_decode($registro->diagnostico, true);
        $this->assertSame('clasificacion', $diagnostico['etapa_deteccion']);
        $this->assertSame('clasificacion', $diagnostico['movimiento_origen']);
        // La ejecución completada se conserva; la que seguía en cola se cierra.
        $this->assertDatabaseHas('ejecuciones_clasificacion', ['documento_id' => $doc->id, 'estado' => 'completado']);
        $this->assertDatabaseMissing('ejecuciones_clasificacion', ['documento_id' => $doc->id, 'estado' => 'en_cola']);
    }

    public function test_no_convierte_documentos_con_datos_revisados(): void
    {
        $doc = $this->procesar(self::OFICIO_REUNION);
        $meta = DB::table('metadatos_documentales')->where('documento_id', $doc->id)->where('componente', 'documento')->value('id');
        DB::table('revisiones_metadatos')->insert(['metadato_id' => $meta, 'usuario_id' => \App\Models\User::factory()->create()->id,
            'valores' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertFalse(app(DeteccionInvitacion::class)->convertirSiCorresponde($doc->fresh(), self::OFICIO_QUE_INVITA, 'Recibido', 'clasificacion'));
        $this->assertSame('documento', $doc->fresh()->tipo_registro);
    }

    private function procesar(string $texto): DocumentoPrueba
    {
        $file = UploadedFile::fake()->image('carga.png', 40, 40);
        $bytes = file_get_contents($file->getRealPath());
        $uuid = (string) Str::uuid();
        Storage::disk('documentos')->put('originales/'.$uuid.'.png', $bytes);
        $doc = DocumentoPrueba::create(['uuid' => $uuid, 'nombre_original' => 'carga.png', 'tipo_archivo' => 'png',
            'tamano_bytes' => strlen($bytes), 'hash_sha256' => hash('sha256', $bytes), 'ruta_privada' => 'originales/'.$uuid.'.png',
            'estado_procesamiento' => 'pendiente', 'fecha_carga' => now(), 'solicitud_uuid' => Str::uuid(), 'modo_ocr' => 'automatico']);
        app(\App\Services\MetadatosDocumentales::class)->inicializar($doc, null);
        $resultado = ['estado' => 'completado', 'numero_paginas' => 1, 'duracion_total_ms' => 60, 'texto_completo' => $texto,
            'paginas' => [['numero' => 1, 'metodo' => 'ocr', 'texto' => $texto, 'duracion_ms' => 50, 'observaciones' => [],
                'variantes_ocr' => [['modo' => 'original', 'texto' => $texto, 'duracion_ms' => 20, 'operaciones' => []],
                    ['modo' => 'preprocesado', 'texto' => $texto, 'duracion_ms' => 25, 'operaciones' => ['gris']]]]]];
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

        return $doc->fresh();
    }
}
