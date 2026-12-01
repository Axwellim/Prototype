@extends('layout')
@section('title', 'Acceso al módulo')
@section('content')
<div class="mx-auto card border-0 shadow-sm p-4 login-card">
    <span class="eyebrow">ACCESO INSTITUCIONAL</span>
    <h1 class="h3 mt-2">Digitalización documental</h1>
    <p class="text-secondary">Ingresa con tu usuario y contraseña.</p>
    <form method="post" action="{{ route('login.store') }}" id="login-form" data-refresh-url="{{ route('login') }}">
        @csrf
        <label class="form-label" for="username">Nombre de usuario</label>
        <input class="form-control mb-2" id="username" type="text" name="username" value="{{ old('username') }}" placeholder="Tu nombre de usuario" aria-describedby="username-help" required minlength="3" maxlength="50" autocomplete="username" autocapitalize="none" spellcheck="false" autofocus>
        <p class="small text-secondary mb-3" id="username-help">Usa el usuario asignado a tu cuenta. El correo electrónico no permite iniciar sesión.</p>
        <label class="form-label" for="password">Contraseña</label>
        <input class="form-control mb-4" id="password" type="password" name="password" required autocomplete="current-password">
        <button class="btn btn-primary w-100">Ingresar</button>
    </form>
    <p class="small text-secondary mt-3 mb-0">Las cuentas se habilitan desde la administración local.</p>
</div>
@endsection
@push('scripts')<script type="module" src="{{ asset('ingreso.js') }}?v={{ filemtime(public_path('ingreso.js')) }}"></script>@endpush
