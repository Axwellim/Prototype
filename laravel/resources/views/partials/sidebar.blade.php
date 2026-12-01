@php
    $grupos = [
        'Principal' => [['panel', 'Panel principal', 'panel'], ['documentos.index', 'Registrar documento', 'registrar']],
        'Gestión documental' => [['gestion-documental', 'Gestión documental', 'carpeta']],
        'Administración' => [['estadisticas', 'Estadísticas', 'estadisticas'], ['historial-actividad', 'Historial de actividad', 'historial'], ['gestion-documental', 'Papelera', 'papelera']],
    ];
@endphp
<aside id="app-sidebar" class="app-sidebar" aria-label="Menú de la aplicación">
    <div class="sidebar-brand-row">
        <a class="brand text-decoration-none" href="{{ route('panel') }}"><span class="brand-mark">I</span><span>GAD IMANTAG<small class="d-block fw-normal">Gestión documental</small></span></a>
        <button type="button" class="sidebar-close app-icon-button" id="sidebar-close" aria-label="Cerrar menú"><x-icono nombre="cerrar" /></button>
    </div>
    <nav class="sidebar-navigation" aria-label="Navegación principal">
        @foreach ($grupos as $grupo => $entradas)
            @php
                $entradas = array_values(array_filter($entradas, fn($e) => auth()->user()->esAdministrador() || ($e[2] !== 'papelera' && in_array($e[0], ['panel','gestion-documental','perfil'], true))));
            @endphp
            @continue(!$entradas)
            <div class="sidebar-group">
                <p class="sidebar-group-title">{{ $grupo }}</p>
                @foreach ($entradas as [$ruta, $etiqueta, $icono])
                    @php
                        $esPapelera = $icono === 'papelera';
                        $enPapelera = request()->routeIs('gestion-documental') && request()->query('ubicacion') === 'papelera';
                        $activo = $esPapelera ? $enPapelera : ($ruta === 'documentos.index' ? request()->routeIs('documentos.*') : ($ruta==='gestion-documental' ? (!$enPapelera && request()->routeIs('gestion-documental','archivo.*')) : request()->routeIs($ruta,$ruta.'.*')));
                    @endphp
                    <a href="{{ route($ruta, $esPapelera ? ['ubicacion'=>'papelera'] : []) }}" class="sidebar-link {{ $activo ? 'is-active' : '' }}" @if($activo) aria-current="page" @endif><x-icono :nombre="$icono" /><span>{{ $etiqueta }}</span></a>
                @endforeach
            </div>
        @endforeach
    </nav>
    <div class="sidebar-institution"><span class="institution-dot" aria-hidden="true"></span><span>Gobierno parroquial<br><strong>Imantag · Cotacachi</strong></span></div>
</aside>
