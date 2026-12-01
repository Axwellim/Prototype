@php
    $servicioComposicion = app(\App\Services\ComposicionDocumental::class);
    $composicionDoc = $documento->composicion ?? [];
    $gruposComposicion = $servicioComposicion->grupos($composicionDoc);
    $origenParte = !empty($composicionDoc['origen_uuid']) ? \App\Models\DocumentoPrueba::withTrashed()->where('uuid', $composicionDoc['origen_uuid'])->first() : null;
@endphp
@error('composicion')<p class="alert alert-danger" role="alert">{{ $message }}</p>@enderror
@if($servicioComposicion->pendiente($documento))
    <section class="alert alert-warning" role="status" aria-labelledby="composition-title">
        <h2 class="h6" id="composition-title">Esta carga contiene varios documentos</h2>
        <p class="mb-2">El sistema identificó estos documentos y sus páginas:</p>
        <ul class="mb-2">
            @foreach($gruposComposicion as $grupo)<li><strong>{{ $grupo['paginas_etiqueta'] }}:</strong> {{ $grupo['tipo_etiqueta'] }}</li>@endforeach
        </ul>
        <p class="mb-0 small">Cada documento tendrá sus propios datos y vista previa, aunque comparta el tipo con otro. Las páginas de continuación y las invitaciones al mismo evento se conservan juntas. Podrás navegar entre los documentos junto a Datos del documento.</p>
    </section>
@elseif(($composicionDoc['decision'] ?? null) === 'oficio')
    <p class="alert alert-light border small" role="status">Este documento mezclaba oficios e invitaciones; se decidió archivarlo completo como un solo oficio.</p>
@elseif(($composicionDoc['decision'] ?? null) === 'invitacion')
    <p class="alert alert-light border small" role="status">Este documento mezclaba oficios e invitaciones; se decidió archivarlo completo como una sola invitación.</p>
@elseif(!empty($composicionDoc['organizacion_manual']))
    <p class="alert alert-info small" role="status">Las páginas de esta carga se organizaron manualmente. Estás revisando <strong>{{ \App\Services\ComposicionDocumental::ETIQUETAS[$composicionDoc['tipo_forzado']] ?? 'Documento' }}</strong>. Cada instancia conserva sus propios datos y PDF.</p>
@elseif(!empty($composicionDoc['instancias']))
    <p class="alert alert-info small" role="status">La carga se separó automáticamente en {{ count($composicionDoc['instancias']) }} documentos independientes. Estás revisando <strong>{{ \App\Services\ComposicionDocumental::ETIQUETAS[$composicionDoc['tipo_forzado']] }}</strong> ({{ mb_strtolower($servicioComposicion->rango($composicionDoc['paginas_origen'])) }} del original). Cada documento conserva sus propios datos, transcripción y PDF. Usa las flechas junto a Datos del documento para cambiar de documento.</p>
@elseif(!empty($composicionDoc['tipo_forzado']))
    <p class="alert alert-light border small" role="status">Este documento es una parte separada de «{{ $origenParte?->codigo_visible ?? 'Código pendiente' }}» ({{ mb_strtolower($servicioComposicion->rango($composicionDoc['paginas_origen'] ?? [1])) }} del original). Se archiva como <strong>{{ \App\Services\ComposicionDocumental::ETIQUETAS[$composicionDoc['tipo_forzado']] ?? $composicionDoc['tipo_forzado'] }}</strong>, el tipo elegido al separarlo.</p>
@endif
