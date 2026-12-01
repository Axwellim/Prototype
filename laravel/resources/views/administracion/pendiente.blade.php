@extends('layout')
@section('title', $titulo)
@section('page-description'){{ $descripcion }}@endsection
@section('content')

<section class="module-pending card border-0 shadow-sm p-4 p-lg-5">
    <span class="module-status align-self-start">No disponible</span>
    <h2 class="h4 mt-4">Este espacio está en preparación</h2>
    <p class="text-secondary">La sección ya forma parte de la navegación. Sus funciones se incorporarán en las siguientes etapas.</p>
    <ul class="pending-features">@foreach($funciones as $funcion)<li>{{ $funcion }}</li>@endforeach</ul>
    <div class="mt-4"><a class="btn btn-outline-secondary" href="{{ route('panel') }}">Volver al panel principal</a></div>
</section>
@endsection
