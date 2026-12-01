@extends('layout')
@section('title','Apariencia')
@section('page-description')Elige cómo se muestra la aplicación.@endsection
@section('content')
<x-ruta-navegacion :enlaces="['Configuración'=>route('configuracion')]" actual="Apariencia" />
<section class="card border-0 p-4 settings-form">
    <label class="settings-switch" for="modo-oscuro">
        <input class="settings-switch-input" type="checkbox" role="switch" id="modo-oscuro" aria-describedby="apariencia-ayuda">
        <span class="settings-switch-track" aria-hidden="true"></span>
        <span>Modo oscuro</span>
    </label>
    <p id="apariencia-ayuda" class="mb-0 mt-3">Usa fondos oscuros para reducir el brillo de la pantalla. El cambio se aplica al instante y se guarda en tu cuenta.</p>
    <p id="apariencia-estado" class="mb-0 mt-2" role="status" aria-live="polite"></p>
    <noscript><p class="mt-3 mb-0">Activa JavaScript en tu navegador para cambiar la apariencia.</p></noscript>
</section>
@endsection
