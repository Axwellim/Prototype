<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ConexionHttpsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Route::get('/prueba-conexion-segura', fn (Request $request) => response()->json([
            'segura' => $request->isSecure(),
            'ingreso' => url('/ingresar'),
            'ip' => $request->ip(),
        ]));
    }

    public function test_reconoce_https_del_proxy_local_sin_confiar_en_su_cabecera_host(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Port' => '443', 'X-Forwarded-Host' => 'ajeno.invalid', 'X-Forwarded-For' => '192.168.2.55'])
            ->get('http://localhost/prueba-conexion-segura')
            ->assertOk()->assertJsonPath('segura', true)
            ->assertJsonPath('ingreso', 'https://localhost/ingresar')
            ->assertJsonPath('ip', '192.168.2.55');
    }

    public function test_no_confia_en_cabeceras_enviadas_directamente_desde_la_red(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '192.168.2.99'])
            ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Port' => '443', 'X-Forwarded-For' => '192.168.2.55'])
            ->get('http://localhost/prueba-conexion-segura')
            ->assertOk()->assertJsonPath('segura', false)
            ->assertJsonPath('ingreso', 'http://localhost/ingresar')
            ->assertJsonPath('ip', '192.168.2.99');
    }
}
