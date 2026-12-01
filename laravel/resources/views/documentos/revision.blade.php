@extends('layout')
@section('title', 'Revisión documental')
@section('page-title', $documento->codigo_visible)
@section('content')
@include('documentos.composicion-aviso')
@if(!empty($datosPendientes))
    <p class="alert alert-warning" role="status">Hay datos sin confirmar en la(s) página(s) {{ implode(', ', $datosPendientes) }}: la fecha, el identificador o el nombre del firmante no pudieron comprobarse con suficiente claridad. Se conserva la lectura disponible sin completar esos datos por suposición. Puedes contrastarlos con el original y continuar.</p>
@endif
@if(!empty($contactosPendientes))
    <p class="alert alert-warning" role="status">No se pudo confirmar el correo de la(s) página(s) {{ implode(', ', $contactosPendientes) }}. Se conservó la lectura anterior para evitar inventar una dirección. Puedes consultar el original y continuar con los datos del documento.</p>
@endif
@php($observacionesLectura=$lecturaNube?->estado==='completado' ? (json_decode($lecturaNube->resultado,true)['advertencias']??[]) : [])
@php($modalidadLectura=$lecturaNube?->estado==='completado' ? json_decode($lecturaNube->resultado,true) : [])
@if(($automatica ?? false) && !empty($modalidadLectura['paginas_texto']))
    <p class="alert alert-info" role="status">Gemini revisó fragmentos de la transcripción de la(s) página(s) {{ implode(', ', $modalidadLectura['paginas_texto']) }}, sin recibir sus imágenes ni su PDF.
    @if(!empty($modalidadLectura['paginas_visuales'])) Se envió el original únicamente de la(s) página(s) {{ implode(', ', $modalidadLectura['paginas_visuales']) }}, que necesitaban una nueva lectura. @endif
    </p>
@endif
@if(($automatica ?? false) && $observacionesLectura)
    <p class="alert alert-warning" role="status">Se aplicaron correcciones al texto de la(s) página(s) {{ implode(', ',array_column($modalidadLectura['paginas'],'numero')) }}. La comprobación automática señaló:
    @if(in_array('texto_ilegible',$observacionesLectura)) hay partes que no se pudieron leer y aparecen como [ilegible]. @endif
    @if(in_array('cifras_distintas',$observacionesLectura)) algunas cifras difieren de la lectura anterior. @endif
    @if(array_intersect(['palabras_sospechosas','concordancia_sospechosa'],$observacionesLectura)) posibles errores en palabras o expresiones. @endif
    @if(in_array('fecha_no_detectada',$observacionesLectura)) No se pudo reconocer la fecha de emisión. @endif
    @if(!empty($modalidadLectura['ajustes_locales'])) Después de esa comprobación se realizaron correcciones locales en la transcripción. @endif
    Puedes continuar con los datos del documento. El original y la lectura anterior se conservan.</p>
@endif
@if(($automatica ?? false) && in_array($lecturaNube?->estado,['error','descartado']))
    <p class="alert alert-warning" role="status">No se pudo aplicar la mejora automática. {{ \App\Support\TextoInterfaz::mensaje($lecturaNube->error) }} Puedes continuar con los datos del documento o consultar el original.</p>
@endif
@if(($revisionAutomatica ?? false) && empty($modalidadLectura['paginas_texto']) && empty($contactosPendientes) && empty($observacionesLectura) && empty($datosPendientes))
    <p class="alert alert-info" role="status">@if(collect($textos)->contains(fn($p)=>$p['origen']==='nube'))Gemini realizó una nueva lectura del original y el resultado pasó los controles automáticos.@else La lectura automática terminó; esta transcripción no fue comprobada visualmente por Gemini.@endif Puedes continuar con los datos del documento. El original y el texto siguen disponibles para consultarlos o corregirlos.</p>
@endif
@if ($documento->invitacion_nombre)<p><a class="btn btn-outline-secondary" href="{{ route('documentos.invitacion', $documento) }}" target="_blank" rel="noopener">Ver invitación adjunta (sin transcripción)</a></p>@endif
<div class="d-flex flex-wrap align-items-center justify-content-end gap-3 mb-4">
    <div class="d-flex gap-2 flex-wrap">@if ($documento->ruta_pdf)<a href="{{ route('documentos.pdf', $documento) }}" target="_blank" rel="noopener" class="btn btn-outline-primary">Abrir PDF digitalizado</a>@endif<a href="{{ route('documentos.texto', $documento) }}" class="btn btn-outline-secondary">Ver texto completo</a></div>
</div>

            @if($revisionObligatoria && !$transcripcionConfirmada)
                <p id="transcription-review-help" class="alert alert-info">Revisa la transcripción junto al original. Ambos paneles se desplazan de forma sincronizada. Recorre el texto hasta el final para habilitar Guardar; después confirmarás si la lectura es correcta antes de ver los datos de clasificación.</p>
            @endif

<div class="row g-4 review-grid">
    <section class="col-12 col-xl-6" aria-label="Vista previa del documento">
        <div class="card border-0 shadow-sm overflow-hidden">
            <div class="p-3 border-bottom d-flex align-items-center justify-content-between gap-2 flex-wrap">
                <form id="preview-page-form" method="get" class="d-flex align-items-center gap-2">
        <label class="small" for="pagina">Ir a página</label><input type="number" id="pagina" name="pagina" min="1" max="{{ $documento->numero_paginas }}" value="{{ $numero }}" class="form-control form-control-sm page-input" required><button class="btn btn-sm btn-outline-secondary">Ir</button>
    </form>
                <div class="d-flex align-items-center gap-2"><button type="button" id="zoom-out" class="btn btn-sm btn-outline-secondary" aria-label="Reducir zoom" disabled>−</button><output id="zoom-label" class="small">100 %</output><button type="button" id="zoom-in" class="btn btn-sm btn-outline-secondary" aria-label="Aumentar zoom" disabled>+</button><button type="button" id="zoom-fit" class="btn btn-sm btn-outline-secondary" disabled>Ajustar</button></div>
            </div>
            <p id="preview-status" class="small text-secondary px-3 pt-3 mb-2" role="status">Cargando vista previa…</p>
            <div class="preview-scroll" id="preview-container" aria-label="Vista previa de la página {{ $numero }}">
                @if (! in_array($documento->tipo_archivo, ['pdf', 'zip'], true))<img id="original-image" src="{{ route('documentos.original', $documento) }}" alt="Original de {{ $documento->codigo_visible }}" class="original-image">@else<div id="pdf-surface"></div>@endif
            </div>
        </div>
    </section>
    <section class="col-12 col-xl-6" aria-labelledby="extraction-heading">
        <div class="card border-0 shadow-sm p-4 mb-4" @if($revisionObligatoria && !$transcripcionConfirmada) id="transcription-gate" @if($lecturaNube && in_array($lecturaNube->estado,['en_cola','procesando'])) data-status-url="{{ route('documentos.transcripcion.estado',$documento) }}" @endif @endif>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h2 class="h5 mb-0" id="extraction-heading">Texto leído del documento</h2><span class="badge text-bg-light border">{{ $pagina->metodo_extraccion === 'digital' ? 'Texto del archivo' : 'Lectura de imagen' }} · {{ number_format($pagina->duracion_ms / 1000, 2) }} s</span></div>
            @if (count($pagina->variantes_ocr ?? []) > 1 && (!$revisionObligatoria || $transcripcionConfirmada))
                <label class="form-label small" for="variant">Elegir lectura</label><select id="variant" class="form-select form-select-sm mb-2"><option value="-1">Lectura actual del documento</option>@foreach ($pagina->variantes_ocr as $index=>$variante)<option value="{{ $index }}">{{ $variante['modo'] === 'original' ? 'Imagen original' : 'Imagen mejorada' }} · {{ number_format($variante['duracion_ms']/1000, 2) }} s</option>@endforeach</select>
            @endif
            <p class="small text-secondary" id="variant-operations"></p>
            @if (($pagina->variantes_ocr[0]['alcance'] ?? '') === 'contenido_principal')
                <p class="small text-secondary">Comprueba el número del oficio, la fecha, el destinatario y el asunto con el original. Si falta información, consulta la lectura de página completa.</p>
            @endif
            <p class="small text-secondary">@if($automatica ?? false)La transcripción está disponible para consultarla. No necesitas confirmarla manualmente.@else A continuación aparece el texto del documento. En Texto corregido puedes editar la página {{ $numero }}.@endif</p>
            <label class="visually-hidden" for="extracted-text">Texto completo del documento</label><textarea id="extracted-text" class="form-control extracted-text review-transcription" rows="14" readonly @if($revisionObligatoria && !$transcripcionConfirmada) aria-describedby="transcription-review-help transcription-scroll-state" @endif>@foreach ($textos as $item){{ count($textos) > 1 ? 'Página '.$item['numero']."\n\n" : '' }}{{ $item['texto'] }}{{ !$loop->last ? "\n\n" : '' }}@endforeach</textarea>
            @if(!$revisionObligatoria || $transcripcionConfirmada)
                <button type="button" id="transcription-format-toggle" class="btn btn-sm btn-outline-secondary mt-2" hidden>Ver texto sin formato</button>
                <div id="formatted-transcription" class="review-transcription formatted-transcription" role="region" aria-label="Transcripción con tablas" tabindex="0" hidden></div>
            @endif
            @if($revisionObligatoria && !$transcripcionConfirmada)@include('documentos.revisar-transcripcion')@endif
            @if (! trim($pagina->texto_extraido))<p class="small text-warning-emphasis mt-2 mb-0">No se reconoció texto. Revisa visualmente el original.</p>@endif
            @foreach ($pagina->variantes_ocr ?? [] as $variante)
                @if (! empty($variante['lecturas_regionales']))
                    <details class="mt-3 small">
                        <summary>Revisar nombres y firmas · {{ $variante['modo'] === 'original' ? 'Imagen original' : 'Imagen mejorada' }}</summary>
                        <p class="mt-2">Compara estas lecturas con los nombres y las firmas del original antes de corregir el texto.</p>
                        @foreach ($variante['lecturas_regionales'] as $region)
                            <article class="border-top pt-2 mt-2">
                                <p><strong>{{ ucfirst(str_replace('_', ' ', $region['region'])) }}</strong> · {{ $region['discrepancia'] ? 'Las lecturas son diferentes; revisa el original' : 'Las lecturas coinciden; confirma el nombre con el original' }}</p>
                                <p class="mb-1">Texto previo</p><pre class="text-block">{{ $region['texto_previo'] !== '' ? $region['texto_previo'] : '(sin lectura previa)' }}</pre>
                                @foreach ($region['lecturas'] as $lectura)
                                    <p class="mb-1">{{ $loop->first ? 'Primera lectura' : 'Lectura adicional' }}</p>
                                    <pre class="text-block">{{ $lectura['texto'] !== '' ? $lectura['texto'] : '(sin texto reconocido)' }}</pre>
                                @endforeach
                            </article>
                        @endforeach
                    </details>
                @endif
                @if (isset($variante['texto_pagina_completa']))
                    <details class="mt-3 small"><summary>Ver lectura de página completa</summary>
                        @foreach ($variante['exclusiones'] ?? [] as $exclusion)<p class="mt-2 mb-1">{{ $exclusion }}</p>@endforeach
                        <pre class="text-block mt-2">{{ $variante['texto_pagina_completa'] }}</pre>
                    </details>
                @endif
            @endforeach
            @if ($pagina->texto_digital !== null)<details class="mt-3 small"><summary>Ver texto del archivo original</summary><pre class="text-block mt-2">{{ $pagina->texto_digital }}</pre></details>@endif
        @if($automatica ?? false)<details class="mt-3 small"><summary>Corregir texto (opcional)</summary>@endif
        <div class="pt-3">
            <h2 class="h5">Texto corregido</h2><p class="small text-secondary">Compara la página {{ $numero }} con el original y corrige las palabras que se leyeron mal. Después de guardar, revisa también los datos del documento.</p>
            <form method="post" action="{{ route('documentos.referencia', $documento) }}" id="reference-form">
                @csrf<input type="hidden" name="numero_pagina" value="{{ $numero }}"><input type="hidden" name="revision" id="reference-revision" value="{{ old('revision', $referencia?->id) }}">
                <button type="button" id="copy-draft" class="btn btn-sm btn-outline-secondary mb-3" disabled>Copiar página {{ $numero }} como borrador</button>
                <label class="visually-hidden" for="reference-text">Transcripción corregida de la página {{ $numero }}</label><textarea class="form-control mb-3" id="reference-text" name="texto_referencia" rows="12" maxlength="{{ config('documentos.max_reference_chars') }}" required>{{ old('texto_referencia', $referencia?->texto_referencia) }}</textarea>
                <label class="form-label small" for="reference-notes">Observaciones de revisión (opcional)</label><textarea class="form-control mb-3" id="reference-notes" name="observaciones" rows="2" maxlength="10000">{{ old('observaciones', $referencia?->observaciones) }}</textarea>
                <div class="d-flex flex-wrap gap-3 align-items-center"><button class="btn btn-primary" id="save-reference">Guardar texto corregido</button><span class="small text-secondary" id="draft-state" role="status"></span></div>
                <p class="small mt-3 mb-0" id="save-message" role="status"></p>
            </form>
            <p class="small text-secondary mt-3 mb-0" id="reference-meta">@if ($referencia)Última versión: {{ $referencia->created_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }} · {{ $referencia->usuario?->name ?? 'Operador no disponible' }}@endif</p>
            <a id="refresh-history" class="small mt-2" href="{{ route('documentos.revision',['documento'=>$documento,'pagina'=>$numero]) }}#reference-history" hidden>Actualizar historial</a>
            @if ($historial->count())<details class="mt-4" id="reference-history"><summary class="small">Historial de correcciones · {{ $historial->total() }} {{ $historial->total() === 1 ? 'versión' : 'versiones' }}</summary>
                @foreach ($historial as $version)<article class="border-top pt-3 mt-3"><p class="small text-secondary">Versión {{ $version->id }} · {{ $version->created_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }} · {{ $version->usuario?->name ?? 'Operador no disponible' }}</p><pre class="text-block reference-history">{{ $version->texto_referencia }}</pre>@if ($version->observaciones)<p class="small">{{ $version->observaciones }}</p>@endif</article>@endforeach
                {{ $historial->links('pagination::simple-bootstrap-5') }}
            </details>@endif
        </div>
        <details class="card border-0 shadow-sm p-4 mt-4" id="quality-panel">
            <summary class="h6 mb-2">Comprobar coincidencia del texto</summary>
            <p class="small text-secondary">Compara la lectura automática con el texto que corregiste. Un porcentaje menor indica que hay menos diferencias.</p>
            <p class="small text-secondary">Ambos textos deben contener las mismas partes de la página. El porcentaje puede superar el 100 % si la lectura añadió mucho texto que no aparece en la corrección.</p>
            @if ($metricas)
                <p class="small">Texto corregido guardado · {{ $referencia->evaluada_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</p>
                <div class="table-responsive"><table class="table table-sm" id="quality-results"><thead><tr><th>Resultado</th><th>Diferencias de caracteres</th><th>Diferencias de palabras</th></tr></thead><tbody>
                @foreach ($metricas['variantes'] as $nombre=>$resultado)
                    <tr><th>{{ ['principal'=>'Texto principal', 'original'=>'Imagen original', 'preprocesado'=>'Imagen mejorada'][$nombre] ?? $nombre }}</th><td>{{ number_format($resultado['cer']['tasa']*100, 2) }} %</td><td>{{ number_format($resultado['wer']['tasa']*100, 2) }} %</td></tr>
                @endforeach
                </tbody></table></div>

            @else<p class="small">Aún no se ha comprobado este texto.</p>@endif
            @if ($referencia?->usuario_id)
                <form method="post" action="{{ route('documentos.calidad', $documento) }}" class="mt-3" id="quality-form">
                    @csrf<input type="hidden" name="numero_pagina" value="{{ $numero }}"><input type="hidden" name="revision" value="{{ $referencia->id }}">
                    <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="confirmacion" value="1" id="quality-confirm" required><label class="form-check-label small" for="quality-confirm">Confirmo que revisé y guardé el texto de esta página.</label></div>
                    <button class="btn btn-outline-primary">Comprobar texto</button>
                    <p class="small text-secondary mt-2 mb-0">Si acabas de corregir el texto, recarga la página para comprobar la última versión. Esta comparación admite hasta 10 000 caracteres por texto.</p>
                </form>
            @else<p class="small">Guarda primero el texto corregido para poder compararlo.</p>@endif
        </details>
        @if($automatica ?? false)</details>@endif
        </div>
    </section>
</div>
@if(!$revisionObligatoria || $transcripcionConfirmada)
    @include('documentos.metadatos')
@elseif(!empty($documento->composicion['instancias']))
    <section class="card border-0 shadow-sm p-4 mb-4">
        <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap"><h2 class="h5 mb-0">Datos del documento</h2>@include('documentos.instancias')</div>
        <p class="small text-secondary mt-3 mb-0">Revisa la transcripción de este oficio para continuar con sus datos. Puedes cambiar de instancia sin perder la carga.</p>
    </section>
@endif
@endsection
@push('scripts')
<script type="application/json" id="review-data">@json($reviewConfig)</script>
<script type="module" src="{{ asset('revision.js') }}"></script>
@endpush
