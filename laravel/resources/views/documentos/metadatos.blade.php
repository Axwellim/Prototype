@php
    $componenteMeta = $documento->tipo_registro === 'invitacion' ? 'invitacion' : 'documento';
    $metadatos = app(\App\Services\MetadatosDocumentales::class)->exportar($documento, $componenteMeta);
    $diagnosticoIa = $metadatos['evaluacion']['diagnostico'] ?? [];
    $duracionIaMs = $diagnosticoIa['duracion_total_ms'] ?? $diagnosticoIa['duracion_ms'] ?? null;
    $archivoConfirmado = \Illuminate\Support\Facades\DB::table('archivos_documentales')->where('documento_id', $documento->id)->first();
    $soloLecturaMeta = !($origenArchivo ?? false) && $metadatos['evaluacion']['revision_id'] && $archivoConfirmado && !$archivoConfirmado->texto_revision_pendiente;
@endphp
<section class="card border-0 shadow-sm p-4 mb-4" aria-labelledby="metadata-heading">
    <div class="d-flex justify-content-between gap-3 flex-wrap mb-3">
        <h2 class="h5" id="metadata-heading">Datos del documento</h2>
        @include('documentos.instancias')
        @if ($duracionIaMs !== null)
            <span class="badge analysis-duration fw-normal align-self-start" title="Tiempo utilizado para leer y organizar los datos del documento.">Análisis · {{ number_format($duracionIaMs / 1000, 2, ',', '') }} s</span>
        @endif
    </div>
    @if ($metadatos['evaluacion']['estado_clasificacion'] === 'ia_desactivada')
        <p class="text-secondary">El análisis con IA está desactivado. Completa los datos para guardar el documento en su carpeta.</p>
    @endif
    <p>Código: <strong>{{ $metadatos['codigo_sistema'] ?? 'Pendiente de clasificación o confirmación' }}</strong></p>
    @if ($metadatos['evaluacion']['automaticos'] === null && empty($metadatos['evaluacion']['ejecuciones'][0]['error']))
        <p class="alert alert-info">Los datos aún no se han completado automáticamente. Puedes escribirlos y guardar el documento.</p>
    @endif
    <p>Estado de revisión: <strong>{{ \App\Support\TextoInterfaz::estado($metadatos['evaluacion']['estado_clasificacion']) }}</strong></p>
    @foreach ($metadatos['evaluacion']['ejecuciones'] as $ejecucion)
        @if ($loop->first && $ejecucion['error'])
            <div class="alert alert-warning">
                <p class="mb-2">No se pudieron completar los datos del documento. {{ \App\Support\TextoInterfaz::mensaje($ejecucion['error']) }} La transcripción se conserva.</p>
                @if (!$soloLecturaMeta && app(\App\Services\AjustesProcesamiento::class)->iaActiva())
                    <form method="post" action="{{ route('documentos.clasificar', $documento) }}">
                        @csrf
                        <button class="btn btn-sm btn-outline-secondary">Reintentar datos del documento</button>
                    </form>
                    <p class="small mt-2 mb-0">Solo se vuelve a analizar el texto; no se repite su lectura ni se envían imágenes. También puedes completar los campos manualmente.</p>
                @endif
            </div>
        @endif
    @endforeach
    <form id="metadata-form" method="post" action="{{ route('documentos.metadatos.guardar', $documento) }}">
        @csrf
        @if($origenArchivo??false)<input type="hidden" name="origen" value="archivo">@endif
        <input type="hidden" name="revision_id" value="{{ $metadatos['evaluacion']['revision_id'] }}">
        <fieldset @disabled($soloLecturaMeta)>
        <div class="row g-3">
        @foreach (config('clasificacion.campos') as $campo => $etiqueta)
            @continue(!($origenArchivo??false) && in_array($campo, ['remitente', 'destinatario', 'asunto', 'numero_documento'], true))
            @php($valor = old($campo, ($metadatos['evaluacion']['correccion_humana'] ?? $metadatos['evaluacion']['automaticos'] ?? [])[$campo] ?? ''))
            <div class="col-12 col-md-6">
                <label class="form-label" for="meta-{{ $campo }}">{{ $etiqueta }}</label>
                @if (in_array($campo, ['comision', 'comunidad', 'tipo_movimiento']))
                    @php($opciones = $campo === 'comision' ? auth()->user()->comisionesVisibles() : ($campo === 'comunidad' ? array_keys(config('clasificacion.comunidades')) : ['Recibido', 'Enviado']))
                    <select id="meta-{{ $campo }}" name="{{ $campo }}" class="form-select" @required($campo !== 'comunidad')>
                        <option value="">{{ $campo === 'comunidad' ? 'Sin comunidad aplicable (SCO)' : 'Selecciona una opción' }}</option>
                        @foreach ($opciones as $opcion)<option value="{{ $opcion }}" @selected($valor === $opcion)>{{ $opcion }}</option>@endforeach
                    </select>
                @elseif (in_array($campo, ['asunto', 'resumen']))
                    <textarea class="form-control" id="meta-{{ $campo }}" name="{{ $campo }}" rows="3" maxlength="{{ $campo === 'resumen' ? 6000 : 2000 }}">{{ $valor }}</textarea>
                @elseif($campo==='tipo_documental')
                    <select class="form-select" id="meta-{{ $campo }}" name="{{ $campo }}">@foreach(app(\App\Services\TiposDocumentales::class)->nombres() as $tipo)<option value="{{ $tipo }}" @selected(($valor ?: 'Oficio')===$tipo)>{{ $tipo }}</option>@endforeach</select>
                @else
                    <input class="form-control" id="meta-{{ $campo }}" name="{{ $campo }}" type="{{ $campo === 'fecha_documento' ? 'date' : 'text' }}" value="{{ $valor }}">
                @endif
            </div>
        @endforeach
        </div>
        <p class="small text-secondary mt-3">Si el oficio no tiene fecha, se usará la fecha de carga: {{ \Carbon\Carbon::parse($metadatos['fecha_registro'])->format('d/m/Y') }}. Para la cabecera de Imantag, selecciona Casco Parroquial.</p>
        @unless($soloLecturaMeta)<button type="submit" class="btn btn-primary">Guardar</button>@endunless
        </fieldset>
    </form>
    @if($soloLecturaMeta)<p class="small text-secondary mb-0">Documento revisado y archivado. Para hacer cambios, abre Editar datos desde Gestión documental.</p>@endif
    @unless($soloLecturaMeta)
    <dialog id="metadata-confirm-dialog" class="border-0 rounded shadow p-4" style="max-width: 480px; width: calc(100% - 2rem)" aria-labelledby="metadata-confirm-title" aria-describedby="metadata-confirm-description">
        <h3 class="h5" id="metadata-confirm-title">Confirmar revisión</h3>
        <p id="metadata-confirm-description">¿Ya revisaste todos los campos y estás seguro de que la información es correcta?</p>
        <div class="d-flex justify-content-end gap-2">
            <button type="button" class="btn btn-outline-secondary" id="metadata-cancel" autofocus>Volver a revisar</button>
            <button type="button" class="btn btn-primary" id="metadata-confirm">Sí, guardar</button>
        </div>
    </dialog>
    @endunless

</section>
@push('scripts')
<script type="module" src="{{ asset('metadatos.js') }}?v={{ filemtime(public_path('metadatos.js')) }}"></script>
@endpush
@if ($documento->invitacion_nombre)
    @php($invitacionMeta = app(\App\Services\MetadatosDocumentales::class)->exportar($documento, 'invitacion'))
    <aside class="card border-0 shadow-sm p-3 mb-4" aria-label="Clasificación fija de la invitación adjunta">
        <p class="mb-2">Invitación adjunta · Político Institucional · {{ $invitacionMeta['tipo_movimiento'] ?? 'Movimiento sin registrar (carga anterior)' }} · {{ $invitacionMeta['codigo_sistema'] ?? 'Código sin asignar (carga anterior)' }}</p>
        <a href="{{ route('documentos.metadatos', ['documento' => $documento, 'componente' => 'invitacion']) }}">Descargar datos de la invitación</a>
    </aside>
@endif
