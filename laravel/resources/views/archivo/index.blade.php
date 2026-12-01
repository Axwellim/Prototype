@extends('layout')
@section('title', $ubicacion==='papelera' ? 'Papelera' : ($ubicacion==='pendientes' ? 'Pendientes de revisión' : 'Gestión documental'))
@section('page-description')Documentos guardados, organizados por comisión y movimiento.@endsection
@section('content')
@php($admin=auth()->user()->esAdministrador())
@php($comisionesVisibles=auth()->user()->comisionesVisibles())
@php($buscarEnCarpeta=$ubicacion!=='todos' || (bool)$comision)
@php($busquedaDirecta=$ubicacion==='todos' && (bool)$comision)
@php($consultaVisible=$inteligente || $ubicacion==='papelera')

<div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
<nav aria-label="Ubicación documental" class="archive-location-breadcrumb"><ol class="breadcrumb mb-0"><li class="breadcrumb-item"><a href="{{ route('gestion-documental') }}">Archivo</a></li>@if($ubicacion!=='todos')<li class="breadcrumb-item active">{{ $ubicacion==='papelera'?'Papelera':'Pendientes de revisión y clasificación' }}</li>@elseif($comision)<li class="breadcrumb-item"><a href="{{ route('gestion-documental',['comision'=>$comision]) }}">{{ $comision }}</a></li>@if($filtros['movimiento']??null)<li class="breadcrumb-item active">{{ $filtros['movimiento']==='Recibido'?'Recibidos':'Enviados' }}</li>@endif @else<li class="breadcrumb-item active">Todos los documentos</li>@endif</ol></nav>
@if($admin && $ubicacion!=='papelera')
<form method="get" action="{{ route('gestion-documental') }}" class="ms-auto" data-archive-location>
    @foreach(['comision','movimiento','comunidad','desde','hasta','vista'] as $filtroUbicacion)
        @if(isset($filtros[$filtroUbicacion]) && $filtros[$filtroUbicacion]!=='')<input type="hidden" name="{{ $filtroUbicacion }}" value="{{ $filtros[$filtroUbicacion] }}">@endif
    @endforeach
    <label class="visually-hidden" for="archive-location">Mostrar documentos</label>
    <select id="archive-location" name="ubicacion" class="form-select form-select-sm">
        <option value="todos" @selected($ubicacion==='todos')>Todos los documentos</option>
        <option value="pendientes" @selected($ubicacion==='pendientes')>Pendientes</option>
    </select>
    <noscript><button class="btn btn-sm btn-outline-primary mt-2">Mostrar</button></noscript>
</form>
@endif
</div>

<form class="archive-filters {{ !$buscarEnCarpeta ? 'archive-filters-root' : '' }} {{ $inteligente ? 'archive-filters-smart' : '' }} mb-4" @if($busquedaDirecta) data-direct-search @endif @if($ubicacion==='papelera') data-normal-search @endif method="get" action="{{ route('gestion-documental') }}" aria-label="Buscar documentos">
    <input type="hidden" name="buscar" value="1">
    <input type="hidden" name="ubicacion" value="{{ $ubicacion }}"><input type="hidden" name="vista" value="{{ $filtros['vista']??'cuadricula' }}">
    @if($comision)<input type="hidden" name="comision" value="{{ $comision }}" @if(!$busquedaDirecta) data-folder-scope @disabled($inteligente || in_array($ubicacion,['pendientes','papelera'])) @endif>@endif
    @if($filtros['movimiento']??null)<input type="hidden" name="movimiento" value="{{ $filtros['movimiento'] }}" @if(!$busquedaDirecta) data-folder-scope @disabled($inteligente || in_array($ubicacion,['pendientes','papelera'])) @endif>@endif
    @if(!$busquedaDirecta)
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
        <h2 class="h6 mb-0">{{ $ubicacion==='todos' && !$comision ? 'Explorar por comisión' : ($ubicacion==='pendientes' ? 'Documentos pendientes' : 'Explorar documentos') }}</h2>
    @if($busquedaActiva && in_array($ubicacion,['todos','pendientes']))
        <input type="hidden" id="archive-mode" name="modo" value="{{ $inteligente ? 'inteligente' : 'normal' }}">
        <label class="settings-switch" for="archive-smart-toggle">
            <input type="checkbox" role="switch" id="archive-smart-toggle" class="settings-switch-input" aria-controls="archive-search-panel" aria-expanded="{{ $inteligente ? 'true' : 'false' }}" @checked($inteligente)>
            <span class="settings-switch-track" aria-hidden="true"></span>
            <span>Búsqueda inteligente</span>
        </label>
    @endif
    </div>
    @elseif($busquedaActiva)
        <input type="hidden" id="archive-mode" name="modo" value="inteligente">
    @endif
    <div id="archive-search-panel" class="card border-0 p-3 mt-3 {{ !$inteligente && $ubicacion==='todos' ? 'd-none' : '' }}" @if($ubicacion==='todos') data-smart-panel @endif>
    <div class="row g-3">
        <div class="col-12 col-lg-6 archive-query {{ !$consultaVisible ? 'd-none' : '' }}" data-smart-query><label class="form-label small" for="archive-search">Consulta</label><input id="archive-search" @disabled(!$consultaVisible) name="q" value="{{ $filtros['q']??'' }}" class="form-control" maxlength="250" placeholder="Código, resumen o tema del documento…"></div>
        <div class="col-6 col-lg-3"><label class="form-label small" for="archive-from">Desde</label><input type="date" class="form-control" id="archive-from" data-folder-filter @disabled(!$buscarEnCarpeta && !$inteligente) name="desde" value="{{ $filtros['desde']??'' }}"></div>
        <div class="col-6 col-lg-3"><label class="form-label small" for="archive-to">Hasta</label><input type="date" class="form-control" id="archive-to" data-folder-filter @disabled(!$buscarEnCarpeta && !$inteligente) name="hasta" value="{{ $filtros['hasta']??'' }}"></div>
        @if(!$busquedaDirecta)
        <div @class(['col-12 col-sm-6 col-lg-3','d-none'=>!$inteligente && !in_array($ubicacion,['pendientes','papelera'])]) data-smart-filter @if(in_array($ubicacion,['pendientes','papelera'])) data-always-filter @endif><label class="form-label small" for="archive-commission">Comisión</label><select class="form-select" id="archive-commission" name="comision" @disabled(!$inteligente && !in_array($ubicacion,['pendientes','papelera']))><option value="">Todas las comisiones permitidas</option>@foreach($comisionesVisibles as $opcion)<option value="{{ $opcion }}" @selected($comision===$opcion)>{{ $opcion }}</option>@endforeach</select></div>
        <div @class(['col-12 col-sm-6 col-lg-3','d-none'=>!$inteligente && !in_array($ubicacion,['pendientes','papelera'])]) data-smart-filter @if(in_array($ubicacion,['pendientes','papelera'])) data-always-filter @endif><label class="form-label small" for="archive-movement">Tipo de movimiento</label><select class="form-select" id="archive-movement" name="movimiento" @disabled(!$inteligente && !in_array($ubicacion,['pendientes','papelera']))><option value="">Recibidos y enviados</option><option value="Recibido" @selected(($filtros['movimiento']??'')==='Recibido')>Recibidos</option><option value="Enviado" @selected(($filtros['movimiento']??'')==='Enviado')>Enviados</option></select></div>
        @endif
        <div class="col-12 col-sm-auto col-lg-3 d-flex flex-nowrap align-items-end gap-2 archive-search-actions"><button class="btn btn-primary {{ !$consultaVisible ? 'd-none' : '' }}" data-smart-search @disabled(!$consultaVisible)>Buscar</button><a class="btn btn-outline-secondary" href="{{ route('gestion-documental',['ubicacion'=>$ubicacion,'comision'=>$ubicacion==='papelera'?null:$comision,'movimiento'=>$ubicacion==='papelera'?null:($filtros['movimiento']??null),'vista'=>$filtros['vista']??null]) }}">Limpiar</a></div>
    </div>
    </div>
</form>
@if($ubicacion==='todos' && !($filtros['q']??null) && !($filtros['movimiento']??null))
<section class="folder-grid mb-4 {{ $inteligente && !$busquedaDirecta ? 'd-none' : '' }}" aria-label="Carpetas" data-archive-folders>
@foreach($comision ? ['Recibido'=>'Recibidos','Enviado'=>'Enviados'] : array_combine($comisionesVisibles,$comisionesVisibles) as $clave=>$nombre)
@php($param=$comision?['comision'=>$comision,'movimiento'=>$clave]:['comision'=>$clave])
<a class="folder-card" href="{{ route('gestion-documental',$param) }}" data-folder><x-icono nombre="carpeta"/><span><strong>{{ $nombre }}</strong><small>{{ $conteos->filter(fn($c)=>$c->comision===($comision?:$clave) && (!$comision || $c->tipo_movimiento===$clave))->sum('cantidad') }} documentos</small></span></a>
@endforeach
</section>
@endif

@if($mostrarResultados)
<div @if($inteligente) data-smart-results @endif>
@if($inteligente && ($filtros['q']??null))<div class="alert alert-info">Se muestran solo los documentos con relación clara con tu consulta, hasta 20. Abre la página indicada para comprobar el contenido.@if($omitidos) {{ $omitidos }} documentos aún no tienen texto preparado para esta búsqueda.@endif</div>@endif
@if($errorBusqueda)<div class="alert alert-warning" role="alert">{{ \App\Support\TextoInterfaz::mensaje($errorBusqueda) }}</div>@endif
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3"><p class="small text-secondary mb-0">{{ $documentos->total() }} documento(s){{ $ubicacion==='pendientes'?' sin confirmación de archivo':'' }}</p><div class="d-flex gap-2" aria-label="Vista"><a class="btn btn-sm {{ ($filtros['vista']??'cuadricula')==='cuadricula'?'btn-primary':'btn-outline-secondary' }}" href="{{ request()->fullUrlWithQuery(['vista'=>'cuadricula']) }}">Cuadrícula</a><a class="btn btn-sm {{ ($filtros['vista']??'')==='lista'?'btn-primary':'btn-outline-secondary' }}" href="{{ request()->fullUrlWithQuery(['vista'=>'lista']) }}">Lista</a></div></div>
@if($admin && $ubicacion!=='papelera' && $documentos->count())
<form id="archive-bulk-trash" class="d-flex flex-wrap align-items-center gap-3 mb-3" method="post" action="{{ route('archivo.papelera-seleccion') }}" data-archive-confirm="¿Enviar los documentos seleccionados a la papelera? Podrás restaurarlos.">
    @csrf<input type="hidden" name="confirmacion" value="1">
    <label class="archive-select-page"><input class="form-check-input m-0" type="checkbox" data-archive-select-all>Seleccionar</label>
    <span class="small text-secondary" data-archive-selection-count aria-live="polite" hidden></span>
    <button class="archive-trash-selection" data-archive-trash-selected disabled hidden>Enviar a papelera</button>
</form>
@endif
<div class="archive-files {{ ($filtros['vista']??'cuadricula')==='lista'?'archive-list':'' }}" id="archive-files">
@forelse($documentos as $item)
<article class="archive-file" tabindex="0" data-file aria-label="{{ ($item->codigo_sistema?:'Código pendiente') }}" @if($ubicacion!=='papelera') data-preview="{{ route($ubicacion==='pendientes'?'documentos.revision':'archivo.ver',$item->uuid) }}" @endif>
    @if($admin && $ubicacion!=='papelera')<label class="archive-select-file" title="{{ $item->estado_procesamiento==='procesando'?'En procesamiento':'Seleccionar documento' }}"><input type="checkbox" class="form-check-input m-0" name="documentos[]" value="{{ $item->uuid }}" form="archive-bulk-trash" data-archive-check @disabled($item->estado_procesamiento==='procesando') aria-label="Seleccionar {{ ($item->codigo_sistema?:'Código pendiente') }}"></label>@endif
    <div class="d-flex justify-content-between align-items-start gap-2"><span class="archive-file-icon"><x-icono nombre="registrar"/></span><details class="archive-actions"><summary aria-label="Acciones de {{ ($item->codigo_sistema?:'Código pendiente') }}">⋯</summary><div class="archive-action-menu">
    @if($ubicacion==='papelera')
        <form method="post" action="{{ route('archivo.restaurar',$item->uuid) }}" data-archive-confirm="¿Restaurar este documento?">@csrf<input type="hidden" name="confirmacion" value="1"><button>Restaurar</button></form>
    @else
        <a href="{{ route($ubicacion==='pendientes'?'documentos.revision':'archivo.ver',$item->uuid) }}">Previsualizar y propiedades</a>
        @if($admin && $item->estado_procesamiento==='completado')<a href="{{ route('archivo.editar',$item->uuid) }}">Editar datos / mover</a>@if($item->tipo_registro!=='invitacion')<a href="{{ route('documentos.revision',$item->uuid) }}#reference-form">Corregir transcripción</a>@endif @endif
        @if($item->estado_procesamiento==='completado')<a href="{{ route('archivo.descargar',$item->uuid) }}">Descargar original</a>@endif
        @if($admin && $item->estado_procesamiento==='error')<form method="post" action="{{ route('documentos.reintentar',$item->uuid) }}">@csrf<button>Reintentar lectura</button></form>@endif
        @if($admin && $item->estado_procesamiento!=='procesando')<form method="post" action="{{ route('archivo.eliminar',$item->uuid) }}" data-archive-confirm="¿Enviar este documento a la papelera? Podrás restaurarlo.">@csrf @method('DELETE')<input type="hidden" name="confirmacion" value="1"><button class="text-danger">Enviar a papelera</button></form>@endif
    @endif
    </div></details></div>
    <h2>{{ $item->codigo_sistema?:'Código pendiente' }}</h2>
    <p class="small text-secondary mb-2">{{ $item->comision?:'Pendiente de confirmación' }} · {{ $item->tipo_movimiento?:ucfirst($item->estado_procesamiento) }}</p>
    <p class="archive-file-date">{{ $item->fecha_documento?:substr($item->fecha_carga,0,10) }} · {{ $item->numero_paginas??'—' }} pág.</p>
    @if(isset($coincidencias[$item->id]))@php($match=$coincidencias[$item->id])<div class="small mb-3"><strong>Página {{ $match['pagina'] }} · {{ $match['origen']==='revision_humana'?'Texto revisado':($match['origen']==='nube'?'Lectura en la nube':'Texto automático sin revisar') }}</strong><p class="mt-1">{{ \Illuminate\Support\Str::limit($match['fragmento'],450) }}</p><a href="{{ route($ubicacion==='pendientes'?'documentos.revision':'archivo.ver',['documento'=>$item->uuid,'pagina'=>$match['pagina']]) }}">Ver página relacionada</a></div>@endif
    @if($ubicacion!=='papelera')<a class="archive-open" href="{{ route($ubicacion==='pendientes'?'documentos.revision':'archivo.ver',$item->uuid) }}">Abrir documento <x-icono nombre="flecha"/></a>@endif
</article>
@empty<div class="card border-0 p-5 text-secondary archive-empty">@if($inteligente && ($filtros['q']??null) && !$errorBusqueda)Ningún documento trata claramente sobre «{{ $filtros['q'] }}». Prueba con otras palabras, el nombre de una comunidad o institución, o amplía los filtros.@else No hay documentos en esta ubicación o con estos filtros.@endif</div>@endforelse
</div>
<div class="mt-4">{{ $documentos->links('documentos.paginacion') }}</div>
</div>
@endif
@endsection
@push('scripts')<script src="{{ asset('archivo.js').'?v='.filemtime(public_path('archivo.js')) }}" defer></script>@endpush
