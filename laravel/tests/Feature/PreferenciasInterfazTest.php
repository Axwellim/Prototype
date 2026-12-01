<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PreferenciasInterfazTest extends TestCase
{
    use RefreshDatabase;

    public function test_guarda_activacion_y_desactivacion_solo_para_el_usuario_actual(): void
    {
        $usuario=User::factory()->create();
        $otro=User::factory()->create();
        $this->actingAs($usuario)->patchJson(route('preferencias.interfaz'), [
            'prefiere_modo_oscuro'=>true, 'prefiere_busqueda_inteligente'=>true,
        ])->assertNoContent();
        $this->assertDatabaseHas('users', ['id'=>$usuario->id,'prefiere_modo_oscuro'=>true,'prefiere_busqueda_inteligente'=>true]);
        $this->patchJson(route('preferencias.interfaz'), ['prefiere_busqueda_inteligente'=>false])->assertNoContent();
        $this->assertDatabaseHas('users', ['id'=>$usuario->id,'prefiere_modo_oscuro'=>true,'prefiere_busqueda_inteligente'=>false]);
        $this->patchJson(route('preferencias.interfaz'), ['prefiere_modo_oscuro'=>false])->assertNoContent();
        $this->assertDatabaseHas('users', ['id'=>$usuario->id,'prefiere_modo_oscuro'=>false,'prefiere_busqueda_inteligente'=>false]);
        $this->assertDatabaseHas('users', ['id'=>$otro->id,'prefiere_modo_oscuro'=>null,'prefiere_busqueda_inteligente'=>null]);
        $this->patchJson(route('preferencias.interfaz'), ['prefiere_modo_oscuro'=>'oscuro'])->assertUnprocessable();
    }

    public function test_la_preferencia_se_recupera_al_abrir_el_archivo_sin_buscar_automaticamente(): void
    {
        $usuario=User::factory()->create(['rol'=>'administrador']);
        $this->actingAs($usuario)->patchJson(route('preferencias.interfaz'), ['prefiere_busqueda_inteligente'=>true])->assertNoContent();
        $this->get(route('panel'))->assertOk()->assertSee('data-saved-smart="1"',false);
        $this->get(route('gestion-documental'))->assertOk()->assertViewHas('inteligente',true)->assertViewHas('mostrarResultados',false);
        $this->patchJson(route('preferencias.interfaz'), ['prefiere_busqueda_inteligente'=>false])->assertNoContent();
        $this->get(route('gestion-documental'))->assertOk()->assertViewHas('inteligente',false)->assertViewHas('mostrarResultados',false);
    }

    public function test_no_permite_guardar_preferencias_sin_sesion(): void
    {
        $this->patchJson(route('preferencias.interfaz'), ['prefiere_modo_oscuro'=>true])->assertUnauthorized();
    }
}
