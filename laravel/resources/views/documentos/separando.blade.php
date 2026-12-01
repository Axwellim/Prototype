@extends('layout')
@section('title','Revisión documental')
@section('page-title',$documento->codigo_visible)
@section('content')
@include('documentos.composicion-aviso')
<section class="card border-0 shadow-sm p-4">
    <h2 class="h5">Oficio e invitación en la misma carga</h2>
    @if(($documento->composicion['separacion_estado']??null)==='error')
        <p>No se pudo completar la separación. El original se conserva y no se publicaron instancias incompletas.</p>
        <form method="post" action="{{ route('documentos.composicion',$documento) }}">@csrf<input type="hidden" name="opcion" value="dividir"><input type="hidden" name="confirmacion" value="1"><button class="btn btn-primary">Reintentar separación</button></form>
    @else
        <p role="status">Se están separando los documentos independientes y conservando sus páginas de continuación. Al terminar podrás navegar entre ellos, cada uno con sus propios datos y vista previa.</p>
        <a href="{{ route('documentos.revision',$documento) }}" class="btn btn-outline-primary align-self-start">Actualizar</a>
        <script>setTimeout(() => location.reload(), 5000);</script>
    @endif
</section>
@endsection
