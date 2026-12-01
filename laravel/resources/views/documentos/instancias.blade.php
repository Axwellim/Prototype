@php
    $instancias = app(\App\Services\ComposicionDocumental::class)->instancias($documento);
    if(auth()->user()->esAdministrador() && auth()->user()->accesoLimitado()) {
        $permitidos=auth()->user()->limitarDocumentos(\App\Models\DocumentoPrueba::whereIn('id',$instancias->pluck('id')))->pluck('id');
        $instancias=$instancias->whereIn('id',$permitidos)->values();
    }
    if(!auth()->user()->esAdministrador()) {
        $archivadas=auth()->user()->limitarComisiones(\Illuminate\Support\Facades\DB::table('archivos_documentales as a')->whereIn('a.documento_id',$instancias->pluck('id')))->pluck('a.documento_id');
        $instancias=$instancias->whereIn('id',$archivadas)->values();
    }
    $posicion=$instancias->search(fn($d)=>$d->id===$documento->id);
    $modoArchivo=($origenArchivo??false)||request()->routeIs('archivo.*');
@endphp
@if($instancias->count()>1 && $posicion!==false)
<nav class="d-flex align-items-center gap-2 ms-auto" aria-label="Instancias de la misma carga" data-instance-navigation>
    @if($posicion>0)
        <a class="btn btn-sm btn-outline-secondary" href="{{ route($modoArchivo?'archivo.ver':'documentos.revision',$instancias[$posicion-1]) }}" aria-label="Instancia anterior: {{ \App\Services\ComposicionDocumental::ETIQUETAS[$instancias[$posicion-1]->composicion['tipo_forzado']] }}">←</a>
    @else <span class="btn btn-sm btn-outline-secondary disabled" aria-hidden="true">←</span> @endif
    <span class="small text-nowrap"><strong>{{ \App\Services\ComposicionDocumental::ETIQUETAS[$documento->composicion['tipo_forzado']] }}</strong> · {{ $posicion+1 }} de {{ $instancias->count() }}</span>
    @if($posicion<$instancias->count()-1)
        <a class="btn btn-sm btn-outline-secondary" href="{{ route($modoArchivo?'archivo.ver':'documentos.revision',$instancias[$posicion+1]) }}" aria-label="Instancia siguiente: {{ \App\Services\ComposicionDocumental::ETIQUETAS[$instancias[$posicion+1]->composicion['tipo_forzado']] }}">→</a>
    @else <span class="btn btn-sm btn-outline-secondary disabled" aria-hidden="true">→</span> @endif
</nav>
@endif
