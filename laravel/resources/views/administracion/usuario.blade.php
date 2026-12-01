@extends('layout')
@section('title',$usuario?'Editar usuario':'Crear usuario')
@section('content')
<x-ruta-navegacion :enlaces="['Configuración' => route('configuracion'), 'Usuarios y roles' => route('configuracion.usuarios')]" :actual="$usuario ? 'Editar usuario' : 'Crear usuario'" />
<form method="post" action="{{ $usuario?route('configuracion.usuarios.actualizar',$usuario):route('configuracion.usuarios.guardar') }}" class="card border-0 shadow-sm p-4" style="max-width:720px">
@csrf
@if($usuario) @method('put')<input type="hidden" name="version_cuenta" value="{{ old('version_cuenta',$usuario->version_cuenta) }}">@endif
<label class="form-label" for="usuario-nombre">Nombre</label><input id="usuario-nombre" class="form-control mb-3" name="name" value="{{ old('name',$usuario?->name) }}" required maxlength="255" autocomplete="name">
<label class="form-label" for="usuario-login">Usuario de acceso</label><input id="usuario-login" class="form-control mb-2" name="username" value="{{ old('username',$usuario?->username) }}" required minlength="3" maxlength="50" autocomplete="username" autocapitalize="none" spellcheck="false" aria-describedby="usuario-login-help">
<p class="small text-secondary mb-3" id="usuario-login-help">Entre 3 y 50 caracteres. Usa letras sin tildes, números, punto, guion o guion bajo. Debe ser único y se guarda en minúsculas.</p>
<label class="form-label" for="usuario-email">Correo de contacto (opcional)</label><input id="usuario-email" class="form-control mb-3" type="email" name="email" value="{{ old('email',$usuario?->email) }}" maxlength="255" autocomplete="email">
<label class="form-label" for="usuario-rol">Rol</label><select id="usuario-rol" class="form-select mb-2" name="rol">@unless($usuario?->esSuperusuario())<option value="consulta" @selected(old('rol',$usuario?->rol??'consulta')==='consulta')>Consulta</option>@endunless<option value="administrador" @selected($usuario?->esSuperusuario() || old('rol',$usuario?->rol??'consulta')==='administrador')>Administrador</option></select>
<p class="small text-secondary">Consulta permite leer y descargar documentos archivados. Administrador permite registrar, modificar y administrar documentos y cuentas.</p>
@php
    $accesoComisiones=old('acceso_comisiones',$usuario?->comisiones_consulta===null?'todas':'seleccionadas');
    $comisionesElegidas=old('comisiones',$usuario?->comisiones_consulta??[]);
    $comisionesElegidas=is_array($comisionesElegidas)?$comisionesElegidas:[];
@endphp
@if($usuario?->esSuperusuario())<p class="alert alert-info">Superusuario: esta cuenta permanece activa como administrador y siempre tiene acceso a todas las comisiones.</p>@endif
<fieldset id="usuario-comisiones" class="border rounded p-3 mb-3" data-superusuario="{{ $usuario?->esSuperusuario()?'1':'0' }}" @if($usuario?->esSuperusuario()) hidden disabled @endif>
    <legend class="float-none w-auto px-2 fs-6">Comisiones que puede consultar</legend>
    <div class="form-check mb-2"><input class="form-check-input" type="radio" id="comisiones-todas" name="acceso_comisiones" value="todas" @checked($accesoComisiones==='todas')><label class="form-check-label" for="comisiones-todas">Todas las comisiones</label></div>
    <div class="form-check mb-2"><input class="form-check-input" type="radio" id="comisiones-seleccionadas" name="acceso_comisiones" value="seleccionadas" @checked($accesoComisiones==='seleccionadas')><label class="form-check-label" for="comisiones-seleccionadas">Seleccionar una o varias comisiones</label></div>
    <div id="lista-comisiones" class="row g-2 mt-1" @if($accesoComisiones!=='seleccionadas') hidden @endif>
        @foreach(array_keys(config('clasificacion.comisiones')) as $comision)
            <div class="col-12 col-sm-6 form-check ms-0"><input class="form-check-input ms-0 me-2" type="checkbox" id="permiso-comision-{{ $loop->index }}" name="comisiones[]" value="{{ $comision }}" @checked(in_array($comision,$comisionesElegidas,true))><label class="form-check-label" for="permiso-comision-{{ $loop->index }}">{{ $comision }}</label></div>
        @endforeach
    </div>
    <p class="small text-secondary mt-3 mb-0">El acceso por comisión se aplica a administradores y usuarios de consulta. «Todas» incluye también las nuevas comisiones. Un administrador limitado gestiona documentos de sus comisiones; la configuración general y los permisos de cuentas requieren acceso completo.</p>
</fieldset>
<label class="form-label" for="usuario-estado">Estado</label><select id="usuario-estado" class="form-select mb-3" name="activo"><option value="1" @selected($usuario?->esSuperusuario() || (int)old('activo',$usuario?->activo??true)===1)>Activo</option>@unless($usuario?->esSuperusuario())<option value="0" @selected((int)old('activo',$usuario?->activo??true)===0)>Desactivado</option>@endunless</select>
<label class="form-label" for="usuario-password">{{ $usuario?'Nueva contraseña (opcional)':'Contraseña' }}</label><input id="usuario-password" class="form-control mb-3" type="password" name="password" autocomplete="new-password" minlength="12" maxlength="128" @required(!$usuario)>
<label class="form-label" for="usuario-confirmacion">Confirmar contraseña</label><input id="usuario-confirmacion" class="form-control mb-2" type="password" name="password_confirmation" autocomplete="new-password" minlength="12" maxlength="128" @required(!$usuario)>
<p class="small text-secondary">Usa al menos 12 caracteres.@if($usuario) Deja ambos campos vacíos para conservar la contraseña. Cambiar el usuario de acceso, la contraseña, el rol, las comisiones permitidas o el estado cierra las otras sesiones de esta cuenta.@endif</p>
<div class="d-flex flex-wrap gap-2"><button class="btn btn-primary">Guardar usuario</button><a href="{{ route('configuracion.usuarios') }}" class="btn btn-outline-secondary">Cancelar</a></div>
</form>
@endsection
@push('scripts')<script src="{{ asset('usuarios-comisiones.js') }}?v={{ filemtime(public_path('usuarios-comisiones.js')) }}" defer></script>@endpush
