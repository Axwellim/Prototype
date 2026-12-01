<?php

namespace Tests\Unit;

use App\Support\TextoInterfaz;
use PHPUnit\Framework\TestCase;

class TextoInterfazTest extends TestCase
{
    public function test_los_mensajes_de_usuario_se_conservan_y_los_errores_internos_no_se_muestran(): void
    {
        $this->assertSame('La imagen supera las dimensiones permitidas.',TextoInterfaz::mensaje('La imagen supera las dimensiones permitidas.'));
        $this->assertSame('El PDF está protegido con contraseña.',TextoInterfaz::mensaje('El PDF está protegido con contraseña.'));
        $this->assertStringNotContainsString('SQLSTATE',TextoInterfaz::mensaje('SQLSTATE 23505 users_username_lower_unique'));
        $this->assertStringNotContainsString('{"token"',TextoInterfaz::mensaje('{"token":"valor-interno"}'));
        $this->assertStringNotContainsString('C:\\xampp',TextoInterfaz::mensaje('Error C:\\xampp\\htdocs\\ruta.php'));
        $this->assertStringContainsString('búsqueda',TextoInterfaz::mensaje('El vector de embeddings no es válido.'));
        $this->assertStringContainsString('manualmente',TextoInterfaz::mensaje('El JSON no cumple el esquema de clasificación.'));
        $this->assertStringNotContainsString('hash',TextoInterfaz::mensaje('No coincide el hash del original.'));
        $this->assertStringNotContainsString('validation.',TextoInterfaz::mensaje('validation.required'));
    }

    public function test_el_historial_muestra_campos_con_nombre_y_excluye_datos_internos(): void
    {
        $campos = TextoInterfaz::detalles(json_encode([
            'nombre'=>'Nombre de prueba','usuario'=>'operador','rol'=>'consulta','activo'=>true,
            'max_upload_kb'=>20480,'http_timeout'=>650,'hash'=>'no mostrar','usuario_id'=>42,
            'token'=>'no mostrar','password'=>'no mostrar','version_acceso'=>2,
        ]));
        $this->assertSame('Nombre de prueba',$campos['Nombre']);
        $this->assertSame('operador',$campos['Usuario de acceso']);
        $this->assertSame('Consulta',$campos['Rol']);
        $this->assertSame('Sí',$campos['Activo']);
        $this->assertSame('20 MB',$campos['Tamaño máximo de carga']);
        $this->assertSame('650 segundos',$campos['Tiempo de respuesta']);
        $this->assertCount(6,$campos);
        $this->assertSame([],TextoInterfaz::detalles('texto no válido'));
    }
}
