@extends('layout')
@section('title','Catálogos y competencias')
@section('page-description')Comisiones, comunidades y tipos documentales disponibles para registrar y consultar documentos.@endsection
@section('content')
<x-ruta-navegacion :enlaces="['Configuración' => route('configuracion')]" actual="Catálogos y competencias" />
<details class="card border-0 shadow-sm p-4 mb-4" @if($errors->any()) open @endif><summary>Agregar al catálogo</summary>
<form method="post" action="{{ route('configuracion.catalogos.crear') }}" class="mt-3">@csrf
<div class="row g-3"><div class="col-md-3"><label for="cat-tipo" class="form-label">Tipo</label><select id="cat-tipo" name="tipo" class="form-select"><option value="comunidad" @selected(old('tipo')==='comunidad')>Comunidad</option><option value="comision" @selected(old('tipo')==='comision')>Comisión</option><option value="tipo_documental" @selected(old('tipo')==='tipo_documental')>Tipo documental</option></select></div>
<div class="col-md-6"><label for="cat-nombre" class="form-label">Nombre</label><input id="cat-nombre" name="nombre" value="{{ old('nombre') }}" maxlength="150" required class="form-control"></div>
<div class="col-md-3" data-institutional-field><label for="cat-codigo" class="form-label">Código</label><input id="cat-codigo" name="codigo" value="{{ old('codigo') }}" maxlength="10" minlength="2" pattern="[A-Z][A-Z0-9]{1,9}" required class="form-control" placeholder="Ej.: ABC"></div>
<div class="col-12" data-institutional-field><label for="cat-descripcion" class="form-label">Descripción (opcional)</label><textarea id="cat-descripcion" name="descripcion" maxlength="3000" rows="3" class="form-control">{{ old('descripcion') }}</textarea></div></div>
<p class="small text-secondary mt-3" data-institutional-field>Revisa el nombre y el código antes de guardar: después solo podrás editar la descripción.</p><p class="small text-secondary mt-3" id="cat-document-type-help" hidden>El tipo documental solo necesita un nombre. Estará disponible al revisar datos y en futuros análisis automáticos.</p><button class="btn btn-primary">Agregar al catálogo</button></form></details>
@foreach(['comision'=>'Comisiones','comunidad'=>'Comunidades'] as $tipo=>$titulo)
<section class="mb-4"><h2 class="h4">{{ $titulo }}</h2><div class="card border-0 table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Nombre</th><th>Código</th><th>Descripción</th><th>Acciones</th></tr></thead><tbody>
@foreach($catalogos->where('tipo',$tipo) as $entrada)<tr><td>{{ $entrada->nombre }}</td><td>{{ $entrada->codigo }}</td><td class="small text-break">{{ \Illuminate\Support\Str::limit($entrada->descripcion??'Sin descripción',160) }}</td><td><a class="btn btn-sm btn-outline-primary" href="{{ route('configuracion.catalogos.editar',$entrada->id) }}">{{ $tipo==='comision'?'Descripción y competencias':'Editar descripción' }}<span class="visually-hidden"> de {{ $entrada->nombre }}</span></a></td></tr>@endforeach
</tbody></table></div></section>@endforeach
<section class="mb-4" id="tipos-documentales"><h2 class="h4">Tipos documentales</h2><div class="card border-0 table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Nombre</th></tr></thead><tbody>@foreach(app(\App\Services\TiposDocumentales::class)->nombres() as $tipo)<tr><td>{{ $tipo }}</td></tr>@endforeach</tbody></table></div></section>
@endsection
@push('scripts')<script src="{{ asset('catalogos.js').'?v='.filemtime(public_path('catalogos.js')) }}" defer></script>@endpush
