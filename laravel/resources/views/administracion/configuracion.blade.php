@extends('layout')
@section('title', 'Configuración')
@section('page-description')Selecciona la configuración que deseas consultar o modificar.@endsection
@section('content')
<nav class="settings-list card border-0 shadow-sm" aria-label="Opciones de configuración">
    <a class="settings-list-item" href="{{ route('configuracion.revision-automatica') }}">
        <span class="workspace-icon"><x-icono nombre="referencia" /></span>
        <span class="settings-list-text"><strong>Revisión automática de transcripciones</strong><span>Comprobar la lectura y solicitar una mejora cuando sea necesario.</span></span>
        <x-icono nombre="flecha" />
    </a>
    <a class="settings-list-item" href="{{ route('configuracion.apariencia') }}">
        <span class="workspace-icon"><x-icono nombre="apariencia" /></span>
        <span class="settings-list-text"><strong>Apariencia</strong><span>Elegir entre el modo claro y el modo oscuro.</span></span>
        <x-icono nombre="flecha" />
    </a>
    <a class="settings-list-item" href="{{ route('configuracion.ia') }}">
        <span class="workspace-icon"><x-icono nombre="configuracion" /></span>
        <span class="settings-list-text"><strong>Inteligencia artificial</strong><span>Activar el análisis y elegir el servicio que completa los datos.</span></span>
        <x-icono nombre="flecha" />
    </a>
    <a class="settings-list-item" href="{{ route('configuracion.usuarios') }}">
        <span class="workspace-icon"><x-icono nombre="usuario" /></span>
        <span class="settings-list-text"><strong>Usuarios y roles</strong><span>Administrar usuarios, permisos y estado de las cuentas.</span></span>
        <x-icono nombre="flecha" />
    </a>
    <a class="settings-list-item" href="{{ route('configuracion.catalogos') }}">
        <span class="workspace-icon"><x-icono nombre="carpeta" /></span>
        <span class="settings-list-text"><strong>Catálogos y competencias</strong><span>Comisiones, comunidades, tipos documentales y competencias institucionales.</span></span>
        <x-icono nombre="flecha" />
    </a>
    <a class="settings-list-item" href="{{ route('configuracion.busqueda') }}">
        <span class="workspace-icon"><x-icono nombre="referencia" /></span>
        <span class="settings-list-text"><strong>Búsqueda inteligente</strong><span>Activar o desactivar la búsqueda por contenido.</span></span>
        <x-icono nombre="flecha" />
    </a>
    <a class="settings-list-item" href="{{ route('configuracion.ocr') }}">
        <span class="workspace-icon"><x-icono nombre="registrar" /></span>
        <span class="settings-list-text"><strong>Procesamiento OCR</strong><span>Configurar límites y tiempos del procesamiento.</span></span>
        <x-icono nombre="flecha" />
    </a>
</nav>
@endsection
