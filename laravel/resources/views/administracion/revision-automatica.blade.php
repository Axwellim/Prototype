@extends('layout')
@section('title','Revisión automática de transcripciones')
@section('page-description')Reduce la revisión manual y mejora las lecturas que presenten señales de errores.@endsection
@section('content')
<x-ruta-navegacion :enlaces="['Configuración'=>route('configuracion')]" actual="Revisión automática" />
<form method="post" action="{{ route('configuracion.revision-automatica.guardar') }}" class="card border-0 p-4 settings-form">
    @csrf @method('put')
    <label class="settings-switch" for="revision-automatica">
        <input class="settings-switch-input" type="checkbox" role="switch" name="activa" value="1" id="revision-automatica" @checked(old('activa',$activa)) aria-describedby="revision-ayuda">
        <span class="settings-switch-track" aria-hidden="true"></span>
        <span>Revisar las transcripciones automáticamente</span>
    </label>
    @error('activa')<p class="text-danger mt-2" role="alert">{{ $message }}</p>@enderror
    <div id="revision-ayuda" class="mt-3">
        <p>Las páginas legibles conservan el texto de Tesseract. Para detalles menores, se envían a Gemini solo las palabras sospechosas y un poco de contexto, sin adjuntar imágenes ni PDF. El original se envía únicamente para las páginas cuya lectura presenta errores graves.</p>
        <p>Cuando hay ambos tipos de revisión, se agrupan en una sola solicitud. Las correcciones de texto solo pueden modificar las palabras señaladas; el resto de la transcripción se conserva. Una duda aislada de concordancia no genera una consulta.</p>
        <p>No tendrás que recorrer ni confirmar manualmente la transcripción. Si la segunda lectura no supera las comprobaciones o falla el servicio, se conserva el texto anterior y aparece un aviso; podrás continuar con los datos del documento.</p>
        <p>Se permite un intento automático por carga. Gemini consume la cuota de tu proyecto. La revisión detecta señales de errores, pero no garantiza la exactitud de nombres, fechas o cifras.</p>
        <p>Se conserva el original. El documento solo se archiva cuando guardas sus datos. Al activar esta opción también desaparece la confirmación manual de los documentos pendientes.</p>
    </div>
    <a href="{{ route('configuracion.ia') }}" class="mb-3">Configurar Gemini</a>
    <button class="btn btn-primary align-self-start">Guardar</button>
</form>
@endsection
