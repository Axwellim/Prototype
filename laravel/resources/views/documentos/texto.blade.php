@extends('layout')
@section('title', 'Texto completo')
@section('page-title', $documento->codigo_visible)
@section('page-description')Consulta el texto de las {{ $documento->numero_paginas }} páginas. Para corregir una página, selecciona Revisar esta página.@endsection
@section('content')


@foreach ($paginas as $pagina)<section class="card border-0 shadow-sm p-4 mb-4"><div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h2 class="h5 mb-0">Página {{ $pagina->numero_pagina }}</h2><a class="btn btn-sm btn-outline-secondary" href="{{ route('documentos.revision',['documento'=>$documento,'pagina'=>$pagina->numero_pagina]) }}">Revisar esta página</a></div><pre class="text-block">{{ $pagina->texto_extraido }}</pre>@if (! trim($pagina->texto_extraido))<p class="small text-secondary">No se reconoció texto en esta página. Abre la revisión para compararla con el original.</p>@endif</section>@endforeach
@endsection
