<?php

namespace Tests\Feature;

use App\Models\DocumentoPrueba;
use App\Services\CaracteresLectura;
use App\Services\LectorGemini;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Caso real (oficio 08-CAB-AG-2026): U+0082 y U+0084 en lugar de «ó» y «ñ» en la lectura de Gemini. */
class CaracteresLecturaTest extends TestCase
{
    use RefreshDatabase;

    private const OCR = "De nuestra consideración.\nReciba un cordial saludo, cantón Cotacachi, éxito.\nIng. Erika Bolaños";

    private const LIMPIO = "De nuestra consideración.\nReciba un cordial saludo, cantón Cotacachi, éxito.\nIng. Erika Bolaños";

    private function danado(string $texto): string
    {
        return strtr($texto, ['ó' => "\u{0082}", 'ñ' => "\u{0084}", 'é' => "\u{0082}"]);
    }

    public function test_repara_cada_palabra_solo_con_una_coincidencia_unica_del_ocr(): void
    {
        $servicio = app(CaracteresLectura::class);
        [$texto, $n] = $servicio->reparar($this->danado(self::LIMPIO), self::OCR);
        $this->assertSame(self::LIMPIO, $texto);
        $this->assertSame(4, $n);
        // Dos palabras posibles en el OCR («pasó» y «paso»): no se adivina.
        [$ambiguo] = $servicio->reparar("pas\u{0082}", 'pasó paso');
        $this->assertTrue($servicio->tieneControles($ambiguo));
        // El texto normal no cambia.
        $this->assertSame([self::LIMPIO, 0], $servicio->reparar(self::LIMPIO, ''));
    }

    public function test_una_respuesta_danada_se_repite_una_vez(): void
    {
        $doc = $this->documento();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()
            ->push($this->respuesta("Texto sin relación con el OCR: asignaci\u{0082}n"))->push($this->respuesta(self::LIMPIO))]);
        $lectura = app(LectorGemini::class)->leer($doc, 'gemini-3.5-flash-lite', [1]);
        $this->assertSame(self::LIMPIO, $lectura['resultado']['paginas'][0]['texto']);
        $this->assertSame(1, $lectura['resultado']['repeticiones_por_caracteres']);
        Http::assertSentCount(2);
    }

    public function test_si_sigue_danada_se_repara_con_el_ocr(): void
    {
        $doc = $this->documento();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->respuesta($this->danado(self::LIMPIO)))]);
        $lectura = app(LectorGemini::class)->leer($doc, 'gemini-3.5-flash-lite', [1]);
        $this->assertSame(self::LIMPIO, $lectura['resultado']['paginas'][0]['texto']);
        $this->assertSame(4, $lectura['resultado']['caracteres_reparados']);
    }

    public function test_si_no_se_puede_reparar_se_rechaza_y_no_se_publica_texto_danado(): void
    {
        $doc = $this->documento();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->respuesta("Solicito la asignaci\u{0082}n de maquinaria."))]);
        $this->expectExceptionMessage('caracteres no válidos');
        app(LectorGemini::class)->leer($doc, 'gemini-3.5-flash-lite', [1]);
    }

    private function respuesta(string $texto): array
    {
        return ['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => json_encode(
            ['paginas' => [['numero' => 1, 'texto' => $texto, 'ilegible' => false]]], JSON_UNESCAPED_UNICODE)]]]]], 'usageMetadata' => []];
    }

    private function documento(): DocumentoPrueba
    {
        Storage::fake('documentos');
        app(\App\Services\AjustesProcesamiento::class)->guardarProveedor('gemini', 'gemini-3.5-flash-lite', 'clave-ficticia-de-pruebas');
        $imagen = UploadedFile::fake()->image('hoja.png', 40, 40);
        $bytes = file_get_contents($imagen->getRealPath());
        $uuid = (string) Str::uuid();
        Storage::disk('documentos')->put('originales/'.$uuid.'.png', $bytes);
        $doc = DocumentoPrueba::create(['uuid' => $uuid, 'nombre_original' => 'hoja.png', 'tipo_archivo' => 'png',
            'tamano_bytes' => strlen($bytes), 'hash_sha256' => hash('sha256', $bytes), 'ruta_privada' => 'originales/'.$uuid.'.png',
            'numero_paginas' => 1, 'estado_procesamiento' => 'completado', 'fecha_carga' => now(), 'modo_ocr' => 'automatico']);
        $doc->extracciones()->create(['numero_pagina' => 1, 'texto_extraido' => self::OCR, 'metodo_extraccion' => 'ocr', 'duracion_ms' => 1]);

        return $doc;
    }
}
