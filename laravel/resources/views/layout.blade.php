<!doctype html>
<html lang="es" @auth data-preferences-url="{{ route('preferencias.interfaz') }}" data-preferences-user="{{ auth()->id() }}" data-saved-dark="{{ is_null(auth()->user()->prefiere_modo_oscuro) ? '' : (auth()->user()->prefiere_modo_oscuro ? '1' : '0') }}" data-saved-smart="{{ is_null(auth()->user()->prefiere_busqueda_inteligente) ? '' : (auth()->user()->prefiere_busqueda_inteligente ? '1' : '0') }}" @endauth>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Gestión documental') · GAD Imantag</title>
    <script src="{{ asset('apariencia.js').'?v='.filemtime(public_path('apariencia.js')) }}"></script>
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('documentos.css') }}">
    <link rel="stylesheet" href="{{ asset('app-shell.css') }}">
    <link rel="stylesheet" href="{{ asset('archivo.css').'?v='.filemtime(public_path('archivo.css')) }}">
    @stack('styles')
    <link rel="stylesheet" href="{{ asset('apariencia.css') }}">
</head>
<body class="@auth app-authenticated @else app-guest @endauth">
<a class="skip-link" href="#main-content">Saltar al contenido</a>
@auth
    @include('partials.sidebar')
    <div class="sidebar-backdrop" id="sidebar-backdrop" hidden></div>
    <div class="app-main">
        <header class="app-topbar">
            <div class="topbar-location">
                <button type="button" class="app-icon-button sidebar-toggle" id="sidebar-toggle" aria-controls="app-sidebar" aria-expanded="false" aria-label="Abrir menú"><x-icono nombre="menu" /></button>
                <div class="topbar-heading">
                    <h1 class="topbar-title">@yield('page-title', $__env->yieldContent('title', 'Gestión documental'))</h1>
                    @hasSection('page-description')<p class="topbar-description">@yield('page-description')</p>@endif
                </div>
            </div>
            <div class="topbar-actions">
                @include('partials.notificaciones')
            <details class="account-dropdown" id="account-dropdown">
                <summary class="topbar-account" aria-label="Opciones de cuenta de {{ auth()->user()->name }}">
                    <span class="account-avatar" aria-hidden="true">@if(auth()->user()->foto_perfil)<img src="{{ route('perfil.foto', ['v'=>auth()->user()->version_cuenta]) }}" alt="">@else<x-icono nombre="usuario" />@endif</span>
                    <span class="account-name">{{ auth()->user()->name }}</span>
                    <svg class="account-chevron" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="m4 6 4 4 4-4" /></svg>
                </summary>
                <nav class="account-dropdown-panel" aria-label="Mi cuenta">
                    <a href="{{ route('perfil') }}" class="account-dropdown-item" @if(request()->routeIs('perfil')) aria-current="page" @endif><x-icono nombre="usuario" /><span>Perfil</span></a>
                    @if(auth()->user()->esAdministrador())
                        @unless(auth()->user()->accesoLimitado())<a href="{{ route('configuracion') }}" class="account-dropdown-item" @if(request()->routeIs('configuracion','configuracion.*')) aria-current="page" @endif><x-icono nombre="configuracion" /><span>Configuración</span></a>@endunless
                    @endif
                    <form method="post" action="{{ route('logout') }}">@csrf<button type="submit" class="account-dropdown-item account-logout"><x-icono nombre="salir" /><span>Cerrar sesión</span></button></form>
                </nav>
            </details>
            </div>
        </header>
@else
    <header class="guest-header border-bottom bg-white"><nav class="container py-3" aria-label="Principal"><a class="brand text-decoration-none" href="{{ route('documentos.index') }}"><span class="brand-mark">I</span><span>GAD IMANTAG<small class="d-block text-secondary fw-normal">Gestión documental</small></span></a></nav></header>
@endauth
<main id="main-content" class="@auth app-content @else container py-5 @endauth" tabindex="-1">
    @auth
        @if (request()->routeIs('documentos.*') && !request()->routeIs('documentos.index')) @include('documentos.navegacion') @endif
    @endauth
    @if (session('status')) <div class="alert alert-success" role="status">{{ \App\Support\TextoInterfaz::mensaje(session('status')) }}</div> @endif
    @if ($errors->any()) <div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ \App\Support\TextoInterfaz::mensaje($error) }}</li>@endforeach</ul></div> @endif
    @yield('content')
</main>
<footer id="app-footer" class="@auth app-footer @else container pb-4 @endauth text-secondary small">Gobierno Autónomo Descentralizado Parroquial Rural de Imantag</footer>
@auth
    </div>
    <script src="{{ asset('app-shell.js') }}" defer></script>
    <script src="{{ asset('notificaciones.js').'?v='.filemtime(public_path('notificaciones.js')) }}" defer></script>
@endauth
@stack('scripts')
</body>
</html>
