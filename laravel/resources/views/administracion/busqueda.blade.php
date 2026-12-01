@extends('layout')
@section('title','Búsqueda inteligente')
@section('page-description')Activa o desactiva la búsqueda por tema o contenido de los documentos.@endsection
@section('content')
<x-ruta-navegacion :enlaces="['Configuración' => route('configuracion')]" actual="Búsqueda inteligente" />
<form method="post" action="{{ route('configuracion.busqueda.guardar') }}" class="card border-0 p-4 mb-4 settings-form" data-autoguardar>
    @csrf @method('put')
    <label class="settings-switch" for="busqueda-activa">
        <input class="settings-switch-input" type="checkbox" role="switch" name="activa" value="1" id="busqueda-activa" @checked(old('activa',$activa)) aria-describedby="busqueda-ayuda">
        <span class="settings-switch-track" aria-hidden="true"></span>
        <span>Usar la búsqueda inteligente</span>
    </label>
    <p id="busqueda-ayuda" class="mt-3">Cuando está activa, cada documento se prepara automáticamente al terminar su lectura, y otra vez si corriges su texto o lo archivas. Al desactivarla, la opción Inteligente desaparece de Gestión documental y no se preparan documentos nuevos. Al volver a activarla, se preparan los que falten.</p>
    <noscript><button class="btn btn-primary align-self-start">Guardar</button></noscript>
</form>
<section class="card border-0 p-4 mb-4"><h2 class="h5">Estado de la preparación</h2><p class="small text-secondary">Los archivos sin texto y los documentos de la papelera no participan.</p>
<div class="table-responsive"><table class="table"><thead><tr><th>Estado</th><th>Documentos</th></tr></thead><tbody>@forelse($estados as $fila)<tr><td>{{ ['listo'=>'Listo','en_cola'=>'En cola','sin_texto'=>'Sin texto','error'=>'Error'][$fila->estado??'']??'Sin preparar' }}</td><td>{{ $fila->cantidad }}</td></tr>@empty<tr><td colspan="2">Todavía no hay documentos archivados y pendientes con lectura terminada.</td></tr>@endforelse</tbody></table></div>
@if($activa)<form method="post" action="{{ route('configuracion.busqueda.preparar') }}">@csrf<p class="small text-secondary">La preparación es automática. Usa este botón solo si quieres repetirla para todos los documentos, por ejemplo después de cambiar el modelo.</p><label class="d-flex gap-2 mb-3"><input type="checkbox" name="confirmacion" value="1" required> Volver a preparar todos los documentos archivados y pendientes con lectura terminada.</label><button class="btn btn-outline-secondary">Preparar de nuevo</button></form>@else<p class="mb-0 text-secondary">La búsqueda inteligente está desactivada.</p>@endif</section>
@endsection
