@extends('layout')
@section('title','Estadísticas')
@push('styles')<link rel="stylesheet" href="{{ asset('estadisticas.css') }}">@endpush
@section('page-description')Distribución de documentos confirmados. El periodo utiliza la fecha documental; cuando no existe, se aplica la fecha de carga.@endsection
@section('content')
@include('administracion.estadisticas-totales')

<form id="stats-filter-form" method="get" class="stats-filter d-flex flex-wrap gap-3 align-items-end mb-4">
<div><label class="form-label small" for="stats-from">Desde</label><input type="date" class="form-control" id="stats-from" name="desde" value="{{ $filtros['desde']??'' }}"></div><div><label class="form-label small" for="stats-to">Hasta</label><input type="date" class="form-control" id="stats-to" name="hasta" value="{{ $filtros['hasta']??'' }}"></div>
<div><label class="form-label small" for="stats-comision">Comisión</label><select id="stats-comision" name="comision" class="form-select"><option value="">Todas las permitidas</option>@foreach(auth()->user()->comisionesVisibles() as $nombre)<option @selected(($filtros['comision']??'')===$nombre)>{{ $nombre }}</option>@endforeach</select></div>
<div><label class="form-label small" for="stats-comunidad">Comunidad</label><select id="stats-comunidad" name="comunidad" class="form-select"><option value="">Todas</option><option value="__sin__" @selected(($filtros['comunidad']??'')==='__sin__')>Sin comunidad</option>@foreach(array_keys(config('clasificacion.comunidades')) as $nombre)<option @selected(($filtros['comunidad']??'')===$nombre)>{{ $nombre }}</option>@endforeach</select></div>
<div><label class="form-label small" for="stats-movimiento">Movimiento</label><select id="stats-movimiento" name="movimiento" class="form-select"><option value="">Ambos</option>@foreach(['Recibido','Enviado'] as $movimiento)<option @selected(($filtros['movimiento']??'')===$movimiento)>{{ $movimiento }}</option>@endforeach</select></div>
<div><label class="form-label small" for="stats-agrupacion">Agrupar por</label><select id="stats-agrupacion" name="agrupacion" class="form-select"><option value="mes" @selected(($filtros['agrupacion']??'mes')==='mes')>Mes</option><option value="anio" @selected(($filtros['agrupacion']??'mes')==='anio')>Año</option></select></div>
<button class="btn btn-primary">Aplicar</button><a class="btn btn-outline-secondary" href="{{ route('estadisticas') }}">Limpiar</a></form>
<p id="stats-feedback" class="small text-secondary" role="status" aria-live="polite"></p>
@include('administracion.estadisticas-resultados')
@endsection

@push('scripts')
<script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}" defer></script>
<script src="{{ asset('estadisticas.js') }}" defer></script>
@endpush
