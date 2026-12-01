@extends('layout')
@section('title', 'Nueva captura necesaria')
@section('page-title', $documento->codigo_visible)
@section('content')
<div class="card border-0 shadow-sm p-4 mt-3">
    <h2 class="h5">Documento ilegible: se necesita una nueva captura</h2>
    <p role="alert">{{ \App\Services\CalidadCaptura::MENSAJE }}</p>
    <p>La lectura no permite completar ni guardar los datos con fiabilidad. Una nueva captura sustituirá el archivo de este mismo registro; la anterior se conservará como respaldo.</p>
    <ul><li>Apoya el documento sobre una superficie plana y evita sombras o reflejos.</li><li>Comprueba que las letras se vean nítidas y que aparezcan todos los bordes.</li><li>Si tiene varias hojas, vuelve a cargar el documento completo con las fotos corregidas.</li></ul>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-primary" href="{{ route('documentos.index',['nueva_captura'=>$documento->uuid]) }}#upload-form">Sustituir captura de este documento</a>
        <a class="btn btn-outline-secondary" href="{{ route('documentos.original',$documento) }}" target="_blank" rel="noopener">Consultar original</a>
        <form method="post" action="{{ route('documentos.retirar-ilegible',$documento) }}" data-retirar-captura>
            @csrf<input type="hidden" name="confirmacion" value="1"><button class="btn btn-outline-danger">Retirar de la cola</button>
        </form>
    </div>
</div>
@endsection
@push('scripts')<script src="{{ asset('retirar-captura.js').'?v='.filemtime(public_path('retirar-captura.js')) }}" defer></script>@endpush
