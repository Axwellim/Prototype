@extends('layout')
@section('title', 'Registrar documento')
@section('page-description')Carga un oficio y revisa sus datos antes de archivarlo.@endsection
@section('content')
@php($ocrActivo=app(\App\Services\AjustesProcesamiento::class)->ocrActivo())
@if(!$ocrActivo)<p class="alert alert-info">El OCR está desactivado. Selecciona uno o varios PDF con texto digital; no se admiten fotos ni imágenes.</p>@endif
@if($recaptura)<p class="alert alert-warning">Carga una nueva foto o una copia más clara del documento. La nueva captura reemplazará la de este mismo registro. La carga anterior se conserva como respaldo.</p>@endif
<div class="card border-0 shadow-sm p-4 mb-4">
    <h2 class="h5">{{ $recaptura ? 'Sustituir captura ilegible' : 'Nuevo documento' }}</h2>
    <form id="upload-form" method="post" action="{{ $recaptura ? route('documentos.recapturar',$recaptura) : route('documentos.store') }}" enctype="multipart/form-data" data-ocr-enabled="{{ $ocrActivo ? '1' : '0' }}" data-draft-key="{{ auth()->id() }}:{{ auth()->user()->version_acceso }}:{{ $recaptura?->uuid ?? 'nuevo' }}">
        @csrf
        <fieldset id="upload-fields" class="my-3" data-max-bytes="{{ config('documentos.max_upload_kb') * 1024 - 32768 }}">
            <label for="archivo" class="dropzone d-block text-center p-4 mb-3" id="dropzone">
                <span class="d-block h5" id="upload-target">Selecciona o arrastra el oficio o la invitación</span>
                <span class="text-secondary" id="upload-help">Añade uno o varios PDF e imágenes, juntos o uno por uno. Máximo 19 archivos.</span>
                <input id="archivo" class="form-control mt-3" type="file" accept="{{ $ocrActivo ? '.pdf,.jpg,.jpeg,.png' : '.pdf,application/pdf' }}" multiple>
            </label>
            <p id="upload-draft-state" aria-live="polite" class="small text-secondary"></p>
            <section id="document-section">
                <p id="photo-count" class="small text-secondary" role="status"></p>
                @if($ocrActivo)
                <p class="small text-secondary">Desde el selector de archivos puedes tomar una foto. Vuelve a abrir el mismo selector para fotografiar las siguientes hojas; las fotos se acumulan en este documento. Cuando estén todas, pulsa Guardar y procesar.</p>
                @else<p class="small text-secondary">Se utiliza el texto incluido en el PDF, sin reconocimiento de imágenes.</p>@endif
                <p class="small text-secondary">Añade los archivos juntos o uno por uno; se acumulan en esta lista. Ordena las partes: las páginas de cada PDF mantienen su orden interno. El sistema identificará y separará los documentos independientes.</p>
                <ol id="document-parts" class="ps-4"></ol>
            </section>
            <p class="small text-secondary mt-3">Hasta {{ number_format(config('documentos.max_upload_kb') / 1024, 1) }} MB entre todos los archivos. Solo las cuentas autorizadas pueden consultar los documentos.</p>
        </fieldset>
        <noscript><p class="alert alert-warning">Activa JavaScript para seleccionar y ordenar los archivos.</p></noscript>
        <p id="upload-message" aria-live="assertive" role="status" class="small mb-3"></p>
        <div class="progress mb-3 d-none" id="upload-progress" role="progressbar" aria-label="Progreso de carga" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar" style="width:0%"></div></div>
        <button class="btn btn-primary px-4" id="upload-button">{{ $recaptura ? 'Sustituir y procesar' : 'Guardar y procesar' }}</button>
    </form>
</div>
<p id="processing-message" class="small text-secondary" aria-live="polite"></p>
<div class="card border-0 shadow-sm overflow-hidden" id="document-list" data-status-url="{{ route('documentos.estados') }}">
    <div class="history-heading d-flex align-items-center justify-content-between gap-3"><h2 class="h5 mb-0">Documentos cargados</h2><div class="d-flex gap-3 align-items-center"><span class="text-secondary small">{{ $documentos->total() }} registros</span>
        @if ($documentos->total())
        <details class="history-menu">
            <summary aria-label="Opciones del historial" title="Opciones del historial">⋯</summary>
            <div class="history-menu-panel border rounded bg-white shadow-sm p-2">
                <button id="toggle-selection" type="button" class="history-menu-action">Seleccionar documentos</button>
                <button type="submit" form="bulk-delete-form" name="alcance" value="todos" class="history-menu-action text-danger">Limpiar historial</button>
            </div>
        </details>
        @endif
    </div></div>
    @if ($documentos->total())
    <form id="bulk-delete-form" class="px-4 pb-3" method="post" action="{{ route('documentos.destroy-many') }}" hidden>
        @csrf @method('DELETE')
        <input type="hidden" name="confirmacion" value="1">
        <p class="small text-secondary mb-2">Solo puedes quitar del historial documentos archivados y sin revisiones pendientes. Los documentos sin archivar permanecen visibles. El documento y sus archivos se conservan.</p>
        <div class="d-flex gap-3 flex-wrap align-items-center mb-2">
            <label class="small"><input type="checkbox" id="select-page"> Seleccionar esta página</label>
            <span id="selection-count" class="small text-secondary" aria-live="polite">0 seleccionados</span>
            <button class="btn btn-sm btn-outline-danger" id="delete-selected" name="alcance" value="seleccionados" disabled>Quitar seleccionados del historial</button>
            <button type="button" id="cancel-selection" class="btn btn-sm btn-link text-secondary text-decoration-none">Cancelar</button>
        </div>
    </form>
    @endif
    <div class="table-responsive document-history" tabindex="0" role="region" aria-label="Historial de documentos"><table class="table align-middle mb-0">
        <thead><tr><th class="ps-4">Código / fecha</th><th>Formato recibido</th><th>Tamaño recibido</th><th>Páginas</th><th>Método / tiempo</th><th>Estado / acción</th></tr></thead>
        <tbody>@forelse ($documentos as $documento)
            @php($estadoListado = $estados[$documento->uuid])
            <tr data-uuid="{{ $documento->uuid }}" data-state="{{ $estadoListado['estado_general'] }}"><td class="ps-4 filename"><label class="d-flex gap-2 align-items-start"><input class="mt-1" type="checkbox" data-select-document form="bulk-delete-form" name="documentos[]" value="{{ $documento->uuid }}" aria-label="Seleccionar {{ $documento->codigo_visible }}" @disabled(!$estadoListado['puede_quitar_historial'])><span class="fw-semibold" data-document-code>{{ $documento->codigo_visible }}</span></label><small class="d-block text-secondary">{{ $documento->fecha_carga->format('d/m/Y H:i') }}</small></td>
                <td>{{ $documento->tipo_registro === 'invitacion' ? 'Invitación' : ($documento->tipo_archivo === 'zip' ? 'Documento compuesto' : strtoupper($documento->tipo_archivo)) }}@if ($documento->invitacion_nombre)<small class="d-block">Con invitación adjunta</small>@endif</td><td>{{ number_format($documento->tamano_bytes / 1024, 1) }} KB</td><td data-pages>{{ $documento->numero_paginas ?? 'Por determinar' }}</td>
                <td><span data-method>{{ $estadoListado['sin_transcripcion'] ? 'Sin transcripción' : $estadoListado['metodo_etiqueta'] }}</span><small class="d-block text-secondary" data-duration>{{ $estadoListado['duracion_ms'] !== null ? number_format($estadoListado['duracion_ms'] / 1000, 2).' s' : '' }}</small></td>
                <td><span data-badge class="badge {{ ['completado'=>'text-bg-success','error'=>'text-bg-danger','ilegible'=>'text-bg-danger','procesando'=>'text-bg-primary'][$estadoListado['estado_general']] ?? 'text-bg-warning' }}">{{ $estadoListado['estado_etiqueta'] }}</span>
                    <a data-recapture class="btn btn-sm btn-warning mt-2" href="{{ route('documentos.revision',$documento) }}" @if(!$estadoListado['requiere_nueva_captura']) hidden @endif>Nueva captura</a>
                    <form data-retire-illegible method="post" action="{{ route('documentos.retirar-ilegible',$documento) }}" @if(!$estadoListado['requiere_nueva_captura']) hidden @endif>
                        @csrf<input type="hidden" name="confirmacion" value="1"><button class="btn btn-sm btn-outline-danger mt-2">Retirar de la cola</button>
                    </form>
                    <a data-review class="btn btn-sm {{ $estadoListado['archivado'] ? 'btn-outline-success' : 'btn-outline-primary' }} mt-2" href="{{ route('documentos.revision', $documento) }}" @if (! $estadoListado['listo_revision']) hidden @endif>{{ $estadoListado['archivado'] ? 'Archivado' : 'Revisar' }}</a>
                    <a data-pdf class="btn btn-sm btn-outline-secondary mt-2" href="{{ route('documentos.pdf', $documento) }}" target="_blank" rel="noopener" @if (! $documento->ruta_pdf || $documento->estado_procesamiento !== 'completado') hidden @endif>PDF</a>
                    <small data-error class="d-block text-danger mt-1">{{ $estadoListado['error_publico'] ?? \App\Support\TextoInterfaz::mensaje($estadoListado['error']) }}</small>
                    <form data-retry-classification method="post" action="{{ route('documentos.clasificar', $documento) }}" @if (! $estadoListado['puede_reintentar_clasificacion']) hidden @endif>
                        @csrf <button class="btn btn-sm btn-outline-primary mt-2">{{ $estadoListado['accion_clasificacion'] }}</button>
                    </form>
                    <form data-retry method="post" action="{{ route('documentos.reintentar', $documento) }}" @if (! ($documento->estado_procesamiento === 'error' || ($documento->estado_procesamiento === 'pendiente' && $documento->solicitud_uuid === null))) hidden @endif>
                        @csrf <button class="btn btn-sm btn-outline-secondary mt-2">{{ $documento->estado_procesamiento === 'error' ? 'Reintentar' : 'Procesar' }}</button>
                    </form>
                </td></tr>
        @empty <tr><td colspan="6" class="text-center text-secondary p-5">Aún no hay documentos. Carga el primero para comenzar.</td></tr>@endforelse</tbody>
    </table></div>
    @if ($documentos->hasPages())<div class="history-pagination">{{ $documentos->links('documentos.paginacion') }}</div>@endif
</div>
<dialog id="delete-confirm-dialog" class="border-0 rounded shadow p-4" style="width:calc(100% - 2rem);max-width:420px" aria-labelledby="delete-confirm-title" aria-describedby="delete-confirm-description">
    <h2 id="delete-confirm-title" class="h5">Eliminar del historial</h2>
    <p id="delete-confirm-target" class="text-break"></p>
    <p id="delete-confirm-description" class="text-secondary">Solo se limpia la lista de cargas. Los documentos, sus archivos y sus datos se conservan.</p>
    <div class="d-flex justify-content-end gap-2">
        <button type="button" id="delete-cancel" class="btn btn-outline-secondary" autofocus>Cancelar</button>
        <button type="button" id="delete-confirm" class="btn btn-danger">Limpiar historial</button>
    </div>
</dialog>
@if($ocrActivo)
<dialog id="mobile-file-picker" class="camera-picker border-0 rounded shadow p-3" aria-labelledby="camera-picker-title">
    <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
        <h2 id="camera-picker-title" class="h5 mb-0">Adjuntar documento</h2>
        <button type="button" class="btn btn-outline-secondary btn-sm" data-camera-close aria-label="Cerrar selector">Cerrar</button>
    </div>
    <div data-camera-options class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-primary" data-camera-open>Tomar una foto</button>
        <button type="button" class="btn btn-outline-secondary" data-camera-browse>Elegir archivos</button>
    </div>
    <p data-camera-status class="small mt-3" role="status" aria-live="polite"></p>
    <section data-camera-view hidden>
        <video data-camera-video autoplay muted playsinline aria-label="Vista de la cámara"></video>
        <img data-camera-photo hidden alt="Foto tomada para adjuntar">
        <p class="small mt-2">Coloca la hoja completa dentro de la imagen y evita sombras.</p>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-primary" data-camera-capture disabled>Tomar foto</button>
            <button type="button" class="btn btn-primary" data-camera-use hidden>Usar foto</button>
            <button type="button" class="btn btn-outline-secondary" data-camera-retake hidden>Repetir</button>
        </div>
    </section>
</dialog>
@endif
@endsection
@push('scripts')<script src="{{ asset('carga-compuesta.js') }}?v={{ filemtime(public_path('carga-compuesta.js')) }}" defer></script><script src="{{ asset('camara-documentos.js') }}?v={{ filemtime(public_path('camara-documentos.js')) }}" defer></script><script src="{{ asset('documentos.js') }}?v={{ filemtime(public_path('documentos.js')) }}" defer></script>@endpush
