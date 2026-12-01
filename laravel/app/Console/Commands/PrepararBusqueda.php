<?php
namespace App\Console\Commands;
use App\Services\BusquedaSemantica;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
class PrepararBusqueda extends Command
{
    protected $signature='documentos:indexar-busqueda {--desde=0 : ID del último documento del lote anterior} {--limite=100 : Entre 1 y 500 documentos}';
    protected $description='Prepara por lotes el índice local de documentos activos con lectura terminada';
    public function handle(BusquedaSemantica $busqueda): int
    {
        $desde=filter_var($this->option('desde'),FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
        $limite=filter_var($this->option('limite'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>500]]);
        if($desde===false||$limite===false){$this->error('Usa desde >= 0 y limite entre 1 y 500.');return self::FAILURE;}
        $ids=DB::table('documentos_prueba as d')->where('d.estado_procesamiento','completado')->whereNull('d.deleted_at')->where('d.id','>',$desde)->orderBy('d.id')->limit($limite)->pluck('d.id');
        DB::transaction(function()use($ids,$busqueda){foreach($ids as $id)$busqueda->encolar($id);});
        $this->info($ids->count().' documentos encolados. Último ID: '.($ids->last()??$desde));return self::SUCCESS;
    }
}
