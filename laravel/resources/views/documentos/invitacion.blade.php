@extends('layout')
@section('page-title', $documento->codigo_visible)
@section('content')
@php
    $registroInvitacion = \Illuminate\Support\Facades\DB::table('metadatos_documentales')->where('documento_id', $documento->id)->where('componente', 'invitacion')->first();
    $estadoLectura = $registroInvitacion?->estado;
    $diagnosticoLectura = json_decode($registroInvitacion?->diagnostico ?? '{}', true) ?: [];
    $paginasTranscritas = $documento->extracciones()->orderBy('numero_pagina')->get();
    $archivada = \Illuminate\Support\Facades\DB::table('archivos_documentales')->where('documento_id', $documento->id)->exists();
    $gemini = app(\App\Services\AnalisisInvitacionGemini::class);
    $totalPaginas = max(1, (int) $documento->numero_paginas);
    $conVista = $documento->estado_procesamiento === 'completado' && $documento->ruta_pdf;
@endphp
@include('documentos.composicion-aviso')
@if(in_array($estadoLectura, ['en_cola', 'procesando'], true))
    <div class="alert alert-info" role="status">Gemini está leyendo la invitación y preparando sus datos. Puede tardar un minuto. <a href="{{ route('documentos.revision', $documento) }}">Actualizar</a></div>
@elseif($estadoLectura === 'error')
    <div class="alert alert-warning">
        <p class="mb-2">No se pudo leer la invitación con Gemini. {{ \App\Support\TextoInterfaz::mensaje($diagnosticoLectura['error'] ?? null) }} Puedes completar los datos manualmente.</p>
        @if($gemini->disponible() && !$archivada && auth()->user()->esAdministrador())
            <form method="post" action="{{ route('documentos.invitacion.analizar', $documento) }}">@csrf<button class="btn btn-sm btn-outline-secondary">Volver a leer con Gemini</button></form>
        @endif
    </div>
@elseif(($diagnosticoLectura['metodo'] ?? null) === \App\Services\AnalisisInvitacionGemini::METODO && !$archivada)
    <div class="alert alert-info">Gemini transcribió la invitación y propuso sus datos. Compáralos con el PDF y corrígelos si hace falta antes de guardar.@if(($diagnosticoLectura['movimiento_origen'] ?? null) === 'gemini') Gemini también detectó si es recibida o enviada: compruébalo.@endif La comisión sigue la regla de invitaciones.</div>
@elseif(!$archivada)
    <p class="alert alert-info">Revisa los datos para guardar esta invitación en la carpeta correspondiente.@unless($gemini->disponible()) Configura la clave de Gemini en Inteligencia artificial para que las nuevas invitaciones se transcriban y completen automáticamente.@endunless</p>
@endif

<div class="d-flex flex-wrap align-items-center justify-content-end gap-3 mb-4">
    <div class="d-flex gap-2 flex-wrap">
        @if($archivada)<a class="btn btn-outline-primary" href="{{ route('archivo.editar', $documento) }}">Editar datos en Gestión documental</a>@endif
        @if($documento->ruta_pdf)<a class="btn btn-outline-primary" href="{{ route('documentos.pdf', $documento) }}" target="_blank" rel="noopener">Abrir PDF de la invitación</a>@endif
    </div>
</div>

<div class="row g-4 review-grid">
@if($conVista)
<section class="col-12 col-xl-6" aria-label="Vista previa de la invitación">
    <div class="card border-0 shadow-sm overflow-hidden">
        <div class="p-3 border-bottom d-flex align-items-center justify-content-between gap-2 flex-wrap">
            <span class="small text-secondary">{{ $totalPaginas }} {{ $totalPaginas === 1 ? 'página' : 'páginas' }}</span>
            <div class="d-flex align-items-center gap-2"><button class="btn btn-sm btn-outline-secondary" type="button" id="invitation-zoom-out" aria-label="Reducir zoom" disabled>−</button><output id="invitation-zoom-label" class="small">100 %</output><button class="btn btn-sm btn-outline-secondary" type="button" id="invitation-zoom-in" aria-label="Aumentar zoom" disabled>+</button><button class="btn btn-sm btn-outline-secondary" type="button" id="invitation-zoom-fit" disabled>Ajustar</button></div>
        </div>
        <p id="invitation-preview-status" class="small text-secondary px-3 pt-3 mb-2" role="status">Cargando vista previa…</p>
        <div class="preview-scroll" id="invitation-preview" aria-label="Vista previa de todas las páginas" data-pdf="{{ route('documentos.pdf', $documento) }}" data-pdfjs="{{ asset('vendor/pdfjs/build/pdf.mjs') }}" data-worker="{{ asset('vendor/pdfjs/build/pdf.worker.mjs') }}" data-assets="{{ asset('vendor/pdfjs') }}"><div id="invitation-pages"></div></div>
    </div>
</section>
@endif
<section class="col-12 {{ $conVista ? 'col-xl-6' : '' }}" aria-labelledby="invitation-text-heading">
    <div class="card border-0 shadow-sm p-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h2 class="h5 mb-0" id="invitation-text-heading">Texto leído del documento</h2>@if($paginasTranscritas->isNotEmpty())<span class="badge text-bg-light border">Lectura de Gemini · {{ $paginasTranscritas->count() }} {{ $paginasTranscritas->count() === 1 ? 'página' : 'páginas' }}</span>@endif</div>
        @if($paginasTranscritas->isNotEmpty())
            <p class="small text-secondary">A continuación aparece el texto de todas las páginas de la invitación.</p>
            @php($textoCompleto = $paginasTranscritas->count() > 1
                ? $paginasTranscritas->map(fn ($p) => 'Página '.$p->numero_pagina."\n\n".($p->texto_extraido !== '' ? $p->texto_extraido : '(sin texto reconocido)'))->implode("\n\n")
                : ($paginasTranscritas->first()->texto_extraido ?: '(sin texto reconocido)'))
            <label class="visually-hidden" for="invitation-text">Texto completo de la invitación</label>
            <textarea id="invitation-text" class="form-control extracted-text review-transcription" rows="14" readonly>{{ $textoCompleto }}</textarea>
            @foreach($paginasTranscritas->filter(fn ($p) => $p->observaciones) as $p)<p class="small text-warning-emphasis mt-2 mb-0">Página {{ $p->numero_pagina }}: {{ $p->observaciones }}</p>@endforeach
            <p class="small text-secondary mb-0 mt-2">Puede contener errores en nombres, fechas o cifras: compárala con el original.</p>
        @else
            <p class="mb-0 text-secondary">{{ $documento->numero_paginas }} página(s). La invitación está disponible como PDF, sin texto transcrito.</p>
        @endif
    </div>
</section>
</div>
@unless(in_array($estadoLectura, ['en_cola', 'procesando'], true))
    @include('documentos.metadatos')
@else
    <section class="card border-0 shadow-sm p-4 mb-4">
        <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap"><h2 class="h5 mb-0">Datos del documento</h2>@include('documentos.instancias')</div>
        <p class="small text-secondary mt-3 mb-0">Preparando los datos de esta invitación. Puedes consultar su PDF o cambiar de instancia mientras termina.</p>
    </section>
@endunless
@endsection
@if($conVista)
@push('scripts')<script type="module" src="{{ asset('invitacion-preview.js') }}?v={{ filemtime(public_path('invitacion-preview.js')) }}"></script>@endpush
@endif
