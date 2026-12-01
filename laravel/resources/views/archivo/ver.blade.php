@extends('layout')
@section('title', 'Consulta documental')
@section('page-title', $documento->codigo_visible)
@section('page-description'){{ $archivo?'Archivado':'Pendiente de revisión y confirmación' }}@endsection
@section('content')
@php
    $rutaArchivo=['Archivo'=>route('gestion-documental')];
    if($archivo) {
        $rutaArchivo[$archivo->comision]=route('gestion-documental',['comision'=>$archivo->comision]);
        $rutaArchivo[$archivo->tipo_movimiento==='Recibido'?'Recibidos':'Enviados']=route('gestion-documental',['comision'=>$archivo->comision,'movimiento'=>$archivo->tipo_movimiento]);
    } else {
        $rutaArchivo['Pendientes']=route('gestion-documental',['ubicacion'=>'pendientes']);
    }
@endphp
<x-ruta-navegacion :enlaces="$rutaArchivo" :actual="$documento->codigo_visible" />

@if($archivo?->texto_revision_pendiente)<p class="alert alert-warning">El texto cambió después de archivar este documento. Revisa sus datos y vuelve a guardarlos.</p>@endif
<div class="d-flex flex-wrap gap-2 mb-4">
@include('documentos.instancias')
@if($documento->estado_procesamiento==='completado')<a class="btn btn-outline-secondary" href="{{ route('archivo.descargar',$documento) }}">Descargar original</a>@endif
@if(auth()->user()->esAdministrador() && $documento->estado_procesamiento==='completado')<a class="btn btn-primary" href="{{ route('archivo.editar',$documento) }}">Editar datos / mover</a>@if($documento->tipo_registro!=='invitacion')<a class="btn btn-outline-secondary" href="{{ route('documentos.revision',$documento) }}">Corregir transcripción</a>@endif @endif
</div>
<div class="row g-4"><section class="col-12 col-xl-8" aria-label="Previsualización">
@if($documento->estado_procesamiento==='completado' && $documento->ruta_pdf)
<div class="card border-0 p-3"><div class="d-flex flex-wrap gap-2 mb-3 align-items-center"><form method="get" class="d-flex gap-2 align-items-center"><label class="small" for="preview-page">Página</label><input class="form-control form-control-sm page-input" type="number" id="preview-page" name="pagina" value="{{ $numero }}" min="1" max="{{ $documento->numero_paginas }}"><span class="small">de {{ $documento->numero_paginas }}</span><button class="btn btn-sm btn-outline-secondary">Ir</button></form><button class="btn btn-sm btn-outline-secondary" type="button" id="archive-zoom-out" aria-label="Reducir zoom">−</button><output id="archive-zoom-label">100 %</output><button class="btn btn-sm btn-outline-secondary" type="button" id="archive-zoom-in" aria-label="Ampliar zoom">+</button></div><p id="archive-preview-status" class="small text-secondary" role="status">Cargando página…</p><div class="archive-preview-scroll" id="archive-preview" data-pdf="{{ route('documentos.pdf',$documento) }}" data-page="{{ $numero }}" data-pdfjs="{{ asset('vendor/pdfjs/build/pdf.mjs') }}" data-worker="{{ asset('vendor/pdfjs/build/pdf.worker.mjs') }}" data-assets="{{ asset('vendor/pdfjs') }}"><canvas aria-label="Página del documento"></canvas></div><a href="{{ route('documentos.pdf',$documento) }}" class="small mt-3" target="_blank" rel="noopener">Abrir PDF en el navegador</a></div>
@else<div class="card border-0 p-4"><p>El documento todavía no tiene una previsualización disponible.</p><p class="text-secondary">Estado: {{ \App\Support\TextoInterfaz::estado($documento->estado_procesamiento) }}</p>@if(auth()->user()->esAdministrador())<a href="{{ route('documentos.index') }}">Ver seguimiento del procesamiento</a>@endif</div>@endif
</section><aside class="col-12 col-xl-4"><div class="card border-0 p-4"><h2 class="h5">Propiedades</h2><dl class="archive-properties">@foreach(['codigo_sistema'=>'Código','comision'=>'Comisión','tipo_movimiento'=>'Movimiento','fecha_documento'=>'Fecha documental','comunidad'=>'Comunidad','tipo_documental'=>'Tipo documental','numero_documento'=>'Número documental','resumen'=>'Resumen'] as $clave=>$etiqueta)<dt>{{ $etiqueta }}</dt><dd>{{ $datos[$clave]??'Sin dato' }}</dd>@endforeach<dt>Registro</dt><dd>{{ $documento->fecha_carga->format('d/m/Y H:i') }}</dd></dl></div></aside></div>
@endsection
@push('scripts')<script type="module" src="{{ asset('archivo-preview.js') }}"></script>@endpush
