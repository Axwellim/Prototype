@props(['enlaces' => [], 'actual'])
<nav aria-label="Ruta de navegación" class="route-navigation mb-4">
    <ol class="list-unstyled d-flex flex-wrap align-items-center gap-2 mb-0">
        @foreach($enlaces as $nombre => $destino)
            <li><a class="route-link" href="{{ $destino }}">{{ $nombre }}</a></li>
            <li aria-hidden="true" class="route-separator">›</li>
        @endforeach
        <li><span class="route-current" aria-current="page">{{ $actual }}</span></li>
    </ol>
</nav>
