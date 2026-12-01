@extends('layout')
@section('title', 'Panel principal')
@if(auth()->user()->esAdministrador())@push('styles')<link rel="stylesheet" href="{{ asset('estadisticas.css') }}">@endpush @endif
@section('page-description')Bienvenido, {{ auth()->user()->name }}. Accede a los espacios de trabajo del archivo documental.@endsection
@section('content')
@if(auth()->user()->esAdministrador())@include('administracion.estado-sistema-totales')@endif

@if(auth()->user()->esAdministrador())
<section class="panel-welcome">
    <div><span class="panel-welcome-label">REGISTRO DOCUMENTAL</span><h2>Registra y organiza tus documentos.</h2><p>Carga un oficio, revisa el texto y sus datos y guárdalo en la comisión correspondiente.</p><a class="btn btn-primary" href="{{ route('documentos.index') }}">Registrar documento <x-icono nombre="flecha" /></a></div>
    <div class="panel-illustration" aria-hidden="true"><x-icono nombre="registrar" /></div>
</section>
@else
<p><a class="btn btn-primary" href="{{ route('gestion-documental') }}">Consultar documentos archivados</a></p>
@endif
@if(auth()->user()->esAdministrador())@include('administracion.estado-sistema')@endif
<div class="section-heading"><h2>Espacios de trabajo</h2><span class="text-secondary small">Acceso directo</span></div>
<div class="workspace-grid">
    @foreach ([['gestion-documental','carpeta','Gestión documental','Consulta organizada por comisiones, recibidos y enviados.'], ['estadisticas','estadisticas','Estadísticas','Consulta cuántos documentos hay y cómo se distribuyen.']] as [$ruta,$icono,$titulo,$descripcion])
        @continue(!auth()->user()->esAdministrador() && $ruta!=='gestion-documental')
        <a class="workspace-card" href="{{ route($ruta) }}"><span class="workspace-icon"><x-icono :nombre="$icono" /></span><span class="module-status">Disponible</span><h3>{{ $titulo }}</h3><p>{{ $descripcion }}</p><span class="workspace-more">Abrir <x-icono nombre="flecha" /></span></a>
    @endforeach
</div>
@endsection
