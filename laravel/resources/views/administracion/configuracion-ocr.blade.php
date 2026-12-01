@extends('layout')
@section('title', 'Procesamiento OCR')
@section('page-description')Ajusta el tamaño de carga y los tiempos de espera del procesamiento.@endsection
@section('content')
<x-ruta-navegacion :enlaces="['Configuración' => route('configuracion')]" actual="Procesamiento OCR" />
<section class="card border-0 shadow-sm p-4">
    <form method="post" action="{{ route('configuracion.ocr.estado') }}" data-autoguardar class="mb-4">
        @csrf @method('PUT')<input type="hidden" name="activo" value="0">
        <label class="settings-switch" for="ocr-activo">
            <input type="checkbox" role="switch" class="settings-switch-input" id="ocr-activo" name="activo" value="1" @checked(app(\App\Services\AjustesProcesamiento::class)->ocrActivo()) aria-describedby="ocr-activo-ayuda">
            <span class="settings-switch-track" aria-hidden="true"></span><span>Leer imágenes y documentos escaneados con OCR</span>
        </label>
        <p class="small text-secondary mt-2 mb-0" id="ocr-activo-ayuda">Al desactivarlo, solo se admiten archivos PDF y se extrae su texto digital. La cámara queda deshabilitada. Los PDF escaneados que necesiten reconocimiento de imágenes requerirán activar el OCR. El cambio se aplica a las nuevas cargas y los nuevos reintentos.</p>
        <noscript><button class="btn btn-primary mt-2">Guardar estado del OCR</button></noscript>
    </form>
    
    <form method="post" action="{{ route('configuracion.ocr.guardar') }}" class="settings-form ia-settings-form ocr-settings-form">
        @csrf
        @method('PUT')
        <input type="hidden" name="version" value="{{ $version }}">
        <div class="ia-settings-field"><label for="ocr-size" class="form-label">Tamaño máximo por archivo (MB)</label><input id="ocr-size" name="max_upload_mb" type="number" min="1" max="{{ $maxMb }}" step="1" required class="form-control form-control-sm" value="{{ old('max_upload_mb', $limites['max_upload_kb'] / 1024) }}" aria-describedby="ocr-size-help"><p id="ocr-size-help" class="form-text">Tamaño permitido al subir un documento. Si adjuntas varios archivos, se suma su tamaño. Elige entre 1 y {{ $maxMb }} MB.</p></div>
        <div class="ia-settings-field"><label for="ocr-response" class="form-label">Tiempo de espera de la lectura (segundos)</label><input id="ocr-response" name="http_timeout" type="number" min="10" max="{{ $maxTarea - 16 }}" step="1" required class="form-control form-control-sm" value="{{ old('http_timeout', $limites['http_timeout']) }}" aria-describedby="ocr-response-help"><p id="ocr-response-help" class="form-text">Tiempo que el sistema espera para recibir el texto del documento. Si se agota, aparecerá un error y podrás reintentar. Aumentarlo permite esperar más; no hace que la lectura sea más rápida.</p></div>
        <div class="ia-settings-field"><label for="ocr-job" class="form-label">Tiempo total permitido (segundos)</label><input id="ocr-job" name="job_timeout" type="number" min="26" max="{{ $maxTarea }}" step="1" required class="form-control form-control-sm" value="{{ old('job_timeout', $limites['job_timeout']) }}" aria-describedby="ocr-job-help"><p id="ocr-job-help" class="form-text">Tiempo total para leer el documento y guardar el resultado. Debe superar el tiempo de respuesta en al menos 16 segundos. Máximo permitido: {{ $maxTarea }} segundos.</p></div>
        <p>Los cambios se aplican a los próximos documentos que cargues o reintentes. Los que ya están en espera o en proceso conservan sus tiempos.</p>
        <button class="btn btn-primary" type="submit">Guardar límites</button>
    </form>
    <div class="mt-4">
    <a href="{{ route('documentos.index') }}">Consultar cargas y procesamiento</a>
    </div>
</section>
@endsection
