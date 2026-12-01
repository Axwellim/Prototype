@props(['datos'])
@php($camposLegibles = \App\Support\TextoInterfaz::detalles($datos))
@if($camposLegibles)
<dl class="archive-properties mb-0">
    @foreach($camposLegibles as $etiqueta => $valor)
        <dt>{{ $etiqueta }}</dt>
        <dd class="text-break" style="white-space:pre-wrap">{{ is_array($valor) ? implode(' · ', array_filter($valor, 'is_scalar')) : $valor }}</dd>
    @endforeach
</dl>
@else
<p class="small text-secondary mb-0">Sin datos adicionales.</p>
@endif
