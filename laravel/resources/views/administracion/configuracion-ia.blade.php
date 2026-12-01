@extends('layout')
@section('title', 'Inteligencia artificial')
@section('page-description')Elige cómo se completarán automáticamente los datos de los documentos.@endsection
@section('content')
@php
    $ajustesIa = app(\App\Services\AjustesProcesamiento::class);
    $iaDebugActiva = old('metadatos_ia', $ajustesIa->iaActiva());
@endphp
<x-ruta-navegacion :enlaces="['Configuración' => route('configuracion')]" actual="Inteligencia artificial" />
<section class="card border-0 shadow-sm p-4">
    
        <form class="settings-form ia-settings-form" method="post" action="{{ route('configuracion.procesamiento') }}">
            @csrf
            <input type="hidden" name="metadatos_ia" value="0">
            <label class="settings-switch" for="metadatos-ia">
                <input id="metadatos-ia" class="settings-switch-input" type="checkbox" role="switch" name="metadatos_ia" value="1" @checked($iaDebugActiva)>
                <span class="settings-switch-track" aria-hidden="true"></span>
                <span>Completar datos con IA</span>
            </label>
            <div class="ia-settings-field">
            <label for="proveedor-ia" class="form-label mb-2">Servicio de análisis</label>
            <select class="form-select form-select-sm" id="proveedor-ia" name="proveedor_ia">
                <option value="local" @selected(old('proveedor_ia', $ajustesIa->proveedor()) === 'local')>Ollama · Local</option>
                <option value="gemini" @selected(old('proveedor_ia', $ajustesIa->proveedor()) === 'gemini')>Gemini · Nube</option>
            </select>
            </div>
            <details class="ia-settings-details" @if(old('proveedor_ia', $ajustesIa->proveedor()) === 'gemini') open @endif>
                <summary>Configurar Gemini</summary>
                <div class="ia-settings-field mt-3">
                <label for="modelo-gemini" class="form-label mb-2">Modelo</label>
                <select class="form-select form-select-sm" id="modelo-gemini" name="modelo_gemini">
                    @foreach(config('gemini.modelos') as $modelo => $nombre)
                        <option value="{{ $modelo }}" @selected(old('modelo_gemini', $ajustesIa->modeloGemini()) === $modelo)>{{ $nombre }}</option>
                    @endforeach
                </select>
                </div>
                <div class="ia-settings-field">
                <label for="clave-gemini" class="form-label mb-2">Clave de acceso{{ $ajustesIa->tieneClaveGemini() ? ' · Guardada' : '' }}</label>
                <input class="form-control form-control-sm" id="clave-gemini" name="gemini_api_key" type="password" autocomplete="new-password" maxlength="512" placeholder="{{ $ajustesIa->tieneClaveGemini() ? 'Dejar vacío para conservarla' : 'Clave de Google AI Studio' }}">
                </div>
                <p class="mt-2 mb-1">Si Google alcanza el límite de uso, podrás completar los datos manualmente o reintentar más tarde.</p>
                <p class="mb-1">Gemini analiza el texto del documento mediante una conexión a internet.</p>
            </details>
            <p class="mt-2 mb-2">Este ajuste se aplica a todas las cuentas. Si lo desactivas, deberás completar los datos de los próximos documentos manualmente.</p>
            <p class="mb-2">Puedes activar el análisis de un documento pendiente desde Registrar documento.</p>
            <button class="btn btn-sm btn-outline-secondary">Guardar</button>
        </form>
</section>
@endsection
