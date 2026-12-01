@php($mejorando=$lecturaNube && in_array($lecturaNube->estado,['en_cola','procesando']))
    @if($mejorando)
        <p class="alert alert-info" role="status">Se está preparando una nueva lectura con Gemini. El documento permanece sin archivar. Esta pantalla se actualizará cuando termine.</p>
    @elseif(in_array($lecturaNube?->estado,['error','descartado']))
        <p class="alert alert-warning" role="alert">{{ \App\Support\TextoInterfaz::mensaje($lecturaNube->error) }}</p>
    @elseif($lecturaNube?->estado==='completado')
        <p class="alert alert-info">La nueva lectura está lista. Revisa nuevamente todo el texto antes de continuar.</p>
    @endif
    @if(collect($textos)->contains(fn($p)=>$p['ilegible']))<p class="alert alert-warning">Hay partes marcadas como [ilegible]. Compruébalas con el original; la nueva lectura también puede contener errores.</p>@endif
    <p id="transcription-scroll-state" class="small text-secondary mt-2" role="status">Recorre el texto hasta el final para continuar.</p>
    <form method="post" action="{{ route('documentos.transcripcion.guardar',$documento) }}" id="transcription-review-form">
        @csrf
        <input type="hidden" name="huella" value="{{ $huellaTranscripcion }}">
        <input type="hidden" name="recorrido" value="0">
        <input type="hidden" name="decision" value="correcta">
        <input type="hidden" name="pagina" value="{{ $numero }}">
        <button class="btn btn-primary" id="transcription-review-save" disabled @if($mejorando) data-processing @endif>Guardar</button>
    </form>
    <noscript><p class="mt-3 mb-0">Activa JavaScript para revisar y confirmar la transcripción.</p></noscript>
<dialog id="transcription-review-dialog" class="border-0 rounded shadow p-4 transcription-review-dialog" aria-labelledby="transcription-question" aria-describedby="transcription-question-help">
    <h3 class="h5" id="transcription-question">¿La transcripción es correcta?</h3>
    <p id="transcription-question-help">Si la lectura es correcta, podrás revisar los datos del documento. Si hay errores, Gemini volverá a leer el original en la nube y tendrás que comprobar el resultado antes de archivarlo.</p>
    <div class="d-flex flex-wrap gap-2 justify-content-end">
        <button type="button" class="btn btn-outline-secondary" id="transcription-review-cancel" autofocus>Volver a revisar</button>
        <button type="button" class="btn btn-outline-primary" id="transcription-review-improve">Hay errores, mejorar lectura</button>
        <button type="button" class="btn btn-primary" id="transcription-review-confirm">Sí, continuar</button>
    </div>
</dialog>
@push('scripts')<script src="{{ asset('transcripcion.js') }}" defer></script>@endpush
