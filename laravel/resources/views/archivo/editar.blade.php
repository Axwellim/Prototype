@extends('layout')
@section('title', 'Editar datos')
@section('page-description')Corrige los datos del oficio. Si cambias la comisión o el movimiento, se trasladará a la carpeta correspondiente.@endsection
@section('content')
<div class="mb-4"><a href="{{ route('archivo.ver',$documento) }}">← Volver al documento</a></div>
@include('documentos.metadatos',['origenArchivo'=>true])
@endsection
