@extends('layout')
@section('title', 'Revisión documental')
@section('page-title', $documento->codigo_visible)
@section('content')
<a href="{{ route('documentos.index') }}" class="text-decoration-none">← Documentos</a>
<div class="card border-0 shadow-sm p-4 mt-3">
    @include('documentos.instancias')
    
    <p>Estado: <strong>{{ \App\Support\TextoInterfaz::estado($documento->estado_procesamiento) }}</strong></p>
    @if($lecturaAutomaticaPendiente ?? false)<p class="alert alert-info">Se está revisando la transcripción automáticamente. Los datos del documento se abrirán cuando termine.</p>@endif
    @if ($documento->estado_procesamiento === 'completado' && ($clasificando ?? false))<p class="alert alert-info">El texto está listo. Se están completando los datos del documento.</p>@endif
    <p>La revisión se abrirá cuando el documento esté listo. Puedes esperar aquí o volver a la lista de documentos.</p>
    @if ($documento->error_procesamiento)<p class="text-danger">{{ \App\Support\TextoInterfaz::mensaje($documento->error_procesamiento) }}</p>@endif
    <a href="{{ route('documentos.index') }}" class="btn btn-primary align-self-start">Volver al listado y consultar el estado</a>
</div>
@if ($documento->estado_procesamiento !== 'error')
<div id="processing-followup" data-status-url="{{ route('documentos.estados') }}" data-uuid="{{ $documento->uuid }}" @if($lecturaAutomaticaPendiente ?? false) data-reading-url="{{ route('documentos.transcripcion.estado',$documento) }}" @endif></div>
@endif
@endsection
@push('scripts')<script src="{{ asset('seguimiento.js') }}?v={{ filemtime(public_path('seguimiento.js')) }}" defer></script>@endpush
