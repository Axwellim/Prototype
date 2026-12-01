@extends('layout')
@section('title','Usuarios y roles')
@section('page-description')Administra el acceso al sistema. Las cuentas desactivadas conservan su historial.@endsection
@section('content')
<x-ruta-navegacion :enlaces="['Configuración' => route('configuracion')]" actual="Usuarios y roles" />
<div class="d-flex gap-3 flex-wrap justify-content-between mb-4">
<form method="get" class="d-flex gap-2"><label class="visually-hidden" for="buscar-usuario">Nombre o usuario</label><input id="buscar-usuario" name="q" value="{{ $q }}" class="form-control" maxlength="150" placeholder="Nombre o usuario"><button class="btn btn-outline-primary">Buscar</button></form>
<a class="btn btn-primary" href="{{ route('configuracion.usuarios.crear') }}">Crear usuario</a></div>
<div class="card border-0 table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Nombre</th><th>Usuario</th><th>Rol</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>
@forelse($usuarios as $cuenta)<tr><td>{{ $cuenta->name }} @if($cuenta->id===auth()->id())<small class="text-secondary">(Tú)</small>@endif</td><td class="text-break">{{ $cuenta->username }}</td><td>{{ $cuenta->esSuperusuario()?'Superusuario':($cuenta->esAdministrador()?'Administrador':'Consulta') }}<small class="d-block text-secondary">{{ !$cuenta->accesoLimitado() ? 'Todas las comisiones' : implode(', ',$cuenta->comisionesVisibles()) }}</small></td><td>{{ $cuenta->activo?'Activo':'Desactivado' }}</td><td>@if(!$cuenta->esSuperusuario() || auth()->user()->esSuperusuario())<a class="btn btn-sm btn-outline-primary" href="{{ route('configuracion.usuarios.editar',$cuenta) }}">Editar<span class="visually-hidden"> {{ $cuenta->name }}</span></a>@else<span class="small text-secondary">Cuenta protegida</span>@endif</td></tr>
@empty<tr><td colspan="5" class="p-4 text-secondary">No hay cuentas que coincidan con la búsqueda.</td></tr>@endforelse
</tbody></table></div><div class="mt-4">{{ $usuarios->links('documentos.paginacion') }}</div>
@endsection
