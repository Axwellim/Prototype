<?php
namespace Tests\Feature;
use Tests\TestCase;
use App\Services\LimpiezaLogotipo;
class RuidoCierreTest extends TestCase
{
    public function test_segundo_control_no_publica_una_lectura_con_la_misma_lista_deteriorada():void {
        $this->mock(\App\Services\RevisionLenguaje::class)->shouldReceive('evaluar')->once()->andReturn([
            1=>['motivos'=>['lista_incompleta','fragmento_corto_deteriorado','residuo_grafico']],
        ]);
        $text='Las instituciones acuerdan coordinar actividades de asistencia técnica para mejorar las condiciones de producción y comercialización de las familias participantes. Cada parte facilitará los medios disponibles para ejecutar los compromisos establecidos mediante reuniones de seguimiento y evaluación de resultados.';
        $result=app(\App\Services\RevisionAutomaticaTranscripcion::class)->evaluarNueva([['numero'=>1,'texto'=>$text]],[]);
        $this->assertFalse($result['apta']);$this->assertFalse($result['utilizable']);
        $this->assertContains('lista_incompleta',$result['motivos']);
    }

    public function test_pie_de_logos_con_web_deteriorada_no_borra_direcciones_del_cuerpo():void {
        $service=app(LimpiezaLogotipo::class);
        $body="Consulte www.ejemplo.gob.ec para más información.\n\nReiteramos nuestros sentimientos de consideración y estima.\n";
        $footer="\nWaw.ejemplo > Festival de la ciudad SELLOS GRAFICOS\nY\n";
        $this->assertSame($body,$service->limpiar($body.$footer));
        $this->assertSame($body,$service->limpiar($body));
        $annex=$body."\nAnexo: www.ejemplo.gob.ec > programa de actividades\n";
        $this->assertSame($annex,$service->limpiar($annex));
    }

    public function test_consonante_aislada_entre_fecha_y_destinatario_se_limpia_sin_tocar_iniciales():void {
        $service=app(LimpiezaLogotipo::class);
        $date="Villa Nueva, 18 de abril del 2029\n";
        $recipient="\nIngeniera\nRosa Castillo\nPresente.\nTexto intacto.";
        $this->assertSame($date.$recipient,$service->limpiar($date."g\n".$recipient));
        foreach(['G','a','y','g.','Grado'] as $valid){$text=$date.$valid."\n".$recipient;$this->assertSame($text,$service->limpiar($text));}
        $body=$date.$recipient."\n\ng\n";$this->assertSame($body,$service->limpiar($body));
    }

    public function test_ruido_marginal_y_pie_deteriorado_requieren_contraste_visual():void {
        $this->mock(\App\Services\RevisionLenguaje::class)->shouldReceive('evaluar')->once()->andReturn([
            2=>['motivos'=>['glifos_marginales']],4=>['motivos'=>['pie_grafico_deteriorado']],
        ]);
        $text='Las instituciones acuerdan coordinar actividades de asistencia técnica para mejorar las condiciones de producción y comercialización de las familias participantes. Cada parte facilitará los medios disponibles para ejecutar los compromisos establecidos mediante reuniones de seguimiento y evaluación de resultados.';
        $result=app(\App\Services\RevisionAutomaticaTranscripcion::class)->evaluar([['numero'=>2,'texto'=>$text],['numero'=>4,'texto'=>$text]]);
        $this->assertSame([2,4],$result['plan']['visuales']);
        $this->assertSame([],$result['plan']['texto']);
        $this->assertFalse($result['apta']);
    }

    public function test_quita_solo_letra_suelta_despues_del_cierre_y_los_cargos():void {
        $service=app(LimpiezaLogotipo::class);
        $base="ACEPTACIÓN Y SUSCRIPCIÓN\nFirman las partes.\nPresidenta - GADPRI Directora / Representante Legal";
        $this->assertSame($base."\n",$service->limpiar($base."\n\nE\n"));
        foreach([$base."\n\nAnexo\nE\n","Variable del cálculo\n\nE\n",$base."\nCorreo: persona@example.org\n"] as $text)$this->assertSame($text,$service->limpiar($text));
    }
    public function test_banda_deteriorada_se_retira_sin_borrar_contacto_del_cuerpo():void {
        $service=app(LimpiezaLogotipo::class);
        $base="Dirección institucional.\nEmail persona@ejemplo.org\n";
        $band='ión 2028-2021 O O localidadOcorreo EJ Gad Parroquíd $8) 2510 130-2510105 E> sitio com';
        $this->assertSame($base,$service->limpiar($base."\n".$band."\n"));
        $valid=$base."Vigencia 2028-2032. Contacto parroquial 2510 130-2510 105.\n";
        $this->assertSame($valid,$service->limpiar($valid));
    }
}
