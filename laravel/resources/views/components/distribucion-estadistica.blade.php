@props(['filas','titulo','orientacion'=>'vertical','color'=>'#267568','series'=>null])
<div class="stats-chart" data-stats-chart="{{ json_encode(['labels'=>$filas->pluck('etiqueta')->values()->all(),'values'=>$filas->pluck('cantidad')->map(fn($n)=>(int)$n)->values()->all(),'datasets'=>$series,'title'=>$titulo,'horizontal'=>false,'color'=>$color],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE) }}">
    <div class="stats-canvas" hidden><canvas role="img" aria-label="{{ $titulo }}. Valores exactos disponibles en la tabla de esta sección.">@foreach($filas as $fila){{ $fila['etiqueta'] }}: {{ $fila['cantidad'] }}. @endforeach</canvas></div>
    <p class="small text-secondary" data-chart-fallback>Los valores están disponibles en la tabla de esta sección. Activa JavaScript para ver el gráfico.</p>
</div>
