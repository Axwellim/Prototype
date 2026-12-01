<?php

namespace Tests\Feature;

use App\Jobs\ClasificarDocumento;
use App\Jobs\ProcesarDocumento;
use App\Services\ColasDocumentales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PrioridadDocumentalTest extends TestCase
{
    use RefreshDatabase;

    private function insertar(string $clase, string $cola, ?int $reserva = null): int
    {
        return DB::table('jobs')->insertGetId([
            'queue'=>$cola, 'payload'=>json_encode(['displayName'=>$clase]),
            'attempts'=>0, 'reserved_at'=>$reserva, 'available_at'=>time(), 'created_at'=>time(),
        ]);
    }

    public function test_una_clasificacion_nueva_tiene_prioridad_sobre_ocr_que_ya_esperaba(): void
    {
        $ocr = $this->insertar(ProcesarDocumento::class, 'ocr');
        $clasificacion = $this->insertar(ClasificarDocumento::class, 'clasificacion');
        $colas = app(ColasDocumentales::class)->prioridades();
        $this->assertSame('clasificacion', (new ClasificarDocumento(1, 'ejecucion'))->queue);
        $this->assertSame('ocr', (new ProcesarDocumento(1, 'solicitud'))->queue);
        // Laravel consulta las colas en este orden, como queue:work.
        $conexion = Queue::connection('documentos');
        $job = null;
        foreach ($colas as $cola) {
            $job = $conexion->pop($cola);
            if ($job) break;
        }
        $this->assertSame($clasificacion, (int) $job->getJobId());
        $job->delete();
        $siguiente = $conexion->pop('ocr');
        $this->assertSame($ocr, (int) $siguiente->getJobId());
        $siguiente->delete();
    }

    public function test_adapta_solo_clasificaciones_anteriores_sin_reserva_y_conserva_sus_datos(): void
    {
        $clasificacion = $this->insertar(ClasificarDocumento::class, 'ocr');
        $ocr = $this->insertar(ProcesarDocumento::class, 'ocr');
        $reservada = $this->insertar(ClasificarDocumento::class, 'ocr', time());
        $otra = $this->insertar(ClasificarDocumento::class, 'otra');
        $antes = (array) DB::table('jobs')->find($clasificacion);
        $servicio = app(ColasDocumentales::class);
        $this->assertSame(1, $servicio->actualizarPendientes());
        $this->assertSame(array_replace($antes, ['queue'=>'clasificacion']), (array) DB::table('jobs')->find($clasificacion));
        $this->assertDatabaseHas('jobs', ['id'=>$ocr, 'queue'=>'ocr']);
        $this->assertDatabaseHas('jobs', ['id'=>$reservada, 'queue'=>'ocr']);
        $this->assertDatabaseHas('jobs', ['id'=>$otra, 'queue'=>'otra']);
        $this->assertSame(0, $servicio->actualizarPendientes());
    }

    public function test_no_permite_que_ambas_prioridades_se_configuren_en_la_misma_cola(): void
    {
        config(['clasificacion.queue'=>'ocr']);
        $this->expectException(\RuntimeException::class);
        app(ColasDocumentales::class)->prioridades();
    }
}
