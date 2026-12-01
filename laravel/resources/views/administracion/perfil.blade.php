@extends('layout')
@section('title', 'Perfil')
@section('page-description')Información de la cuenta con la que has iniciado sesión.@endsection
@section('content')

<section class="card border-0 shadow-sm p-4 profile-card">
    <div class="profile-overview">
        <span class="account-avatar profile-avatar" aria-hidden="true">@if(auth()->user()->foto_perfil)<img src="{{ route('perfil.foto', ['v'=>auth()->user()->version_cuenta]) }}" alt="">@else<x-icono nombre="usuario" />@endif</span>
        <div class="profile-identity"><h2 class="h4 mb-1">{{ auth()->user()->name }}</h2><p class="text-secondary mb-0">{{ auth()->user()->esAdministrador()?'Administrador':'Consulta · solo lectura' }}</p></div>
    </div>
    <dl class="profile-info"><div><dt>Usuario de acceso</dt><dd class="text-break text-secondary mb-0">{{ auth()->user()->username }}</dd></div><div><dt>Rol</dt><dd class="mb-0">{{ auth()->user()->esAdministrador()?'Administrador':'Consulta · solo lectura' }}</dd></div></dl>
    <div class="profile-settings">
        <section class="profile-setting">
            <h3 class="h6">Nombre visible</h3>
            <p class="text-secondary text-break">{{ auth()->user()->name }}</p>
            <details class="profile-editor" data-profile-editor @if($errors->any() && old('edicion')==='nombre') open @endif>
                <summary class="btn btn-outline-primary"><x-icono nombre="editar" /> Cambiar nombre</summary>
                <form method="post" action="{{ route('perfil.guardar') }}" class="mt-3">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="edicion" value="nombre">
                    <input type="hidden" name="version_cuenta" value="{{ auth()->user()->version_cuenta }}">
                    <label for="profile-name" class="form-label">Nuevo nombre</label>
                    <input id="profile-name" name="name" class="form-control" value="{{ old('edicion')==='nombre' ? old('name', auth()->user()->name) : auth()->user()->name }}" maxlength="255" autocomplete="name" required>
                    <div class="d-flex gap-2 mt-3"><button class="btn btn-primary" type="submit">Guardar</button><button type="button" class="btn btn-outline-secondary" data-profile-cancel>Cancelar</button></div>
                </form>
            </details>
        </section>
        <section class="profile-setting">
            <h3 class="h6">Foto de perfil</h3>
            <p class="text-secondary">{{ auth()->user()->foto_perfil ? 'Tu foto aparece en el perfil y en el menú superior.' : 'Sin foto se muestra el icono de persona.' }}</p>
            <details class="profile-editor" data-profile-editor @if($errors->any() && old('edicion')==='foto') open @endif>
                <summary class="btn btn-outline-primary"><x-icono nombre="subir" /> Actualizar foto de perfil</summary>
                <form method="post" action="{{ route('perfil.guardar') }}" enctype="multipart/form-data" class="mt-3">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="edicion" value="foto">
                    <input type="hidden" name="name" value="{{ auth()->user()->name }}">
                    <input type="hidden" name="version_cuenta" value="{{ auth()->user()->version_cuenta }}">
                    <label for="profile-photo" class="form-label">Seleccionar foto</label><input id="profile-photo" name="foto" type="file" class="form-control" accept="image/jpeg,image/png,image/webp" aria-describedby="profile-photo-help">
                    <p id="profile-photo-help" class="form-text">JPG, PNG o WebP. Máximo 2 MB y 4096 × 4096 píxeles.</p>
                    @if(auth()->user()->foto_perfil)<div class="form-check mb-3"><input type="checkbox" id="profile-remove-photo" name="quitar_foto" value="1" class="form-check-input" @checked(old('quitar_foto'))><label for="profile-remove-photo" class="form-check-label">Quitar foto actual</label></div>@endif
                    <div class="d-flex gap-2 mt-3"><button class="btn btn-primary" type="submit">Guardar</button><button type="button" class="btn btn-outline-secondary" data-profile-cancel>Cancelar</button></div>
                </form>
            </details>
        </section>
    </div>
</section>
@endsection
@push('scripts')
<script src="{{ asset('perfil.js') }}" defer></script>
@endpush
