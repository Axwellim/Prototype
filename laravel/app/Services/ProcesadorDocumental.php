<?php

namespace App\Services;

use App\Exceptions\ProcesamientoFallido;
use App\Models\DocumentoPrueba;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Throwable;

class ProcesadorDocumental
{
    public function procesar(DocumentoPrueba $documento, ?int $httpTimeout = null): array
    {
        $url = (string) config('documentos.processor_url');
        $parts = parse_url($url);
        if (! $parts || ($parts['scheme'] ?? '') !== 'http' || ($parts['host'] ?? '') !== '127.0.0.1'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || ! in_array($parts['path'] ?? '', ['', '/'], true)) {
            throw new ProcesamientoFallido('La dirección del procesador debe ser HTTP local en 127.0.0.1.');
        }
        $token = (string) config('documentos.processor_token');
        if (strlen($token) < 32) {
            throw new ProcesamientoFallido('Falta configurar la clave local del procesador.');
        }
        $relative = 'originales/'.($documento->fuente_uuid??$documento->uuid).'.'.$documento->tipo_archivo;
        if (!\Illuminate\Support\Str::isUuid($documento->fuente_uuid??$documento->uuid) || $documento->ruta_privada !== $relative || ! in_array($documento->tipo_archivo, ['pdf', 'jpg', 'png', 'zip'], true)) {
            throw new ProcesamientoFallido('La ubicación privada del documento no es válida.');
        }
        $disk = Storage::disk('documentos');
        $path = realpath($disk->path($relative));
        $root = realpath($disk->path(''));
        if (! $path || ! $root || ! str_starts_with($path, rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)
            || ! is_file($path) || filesize($path) !== $documento->tamano_bytes
            || ! hash_equals($documento->hash_sha256, hash_file('sha256', $path))) {
            throw new ProcesamientoFallido('El archivo privado falta o no coincide con su hash registrado.');
        }
        $mime = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png', 'zip' => 'application/zip'][$documento->tipo_archivo];
        $stream = fopen($path, 'rb');
        try {
            $response = Http::withHeaders(['X-Processor-Token' => $token, 'Accept' => 'application/zip'])
                ->connectTimeout(5)->timeout($httpTimeout ?? config('documentos.http_timeout'))
                ->withOptions(['proxy' => '', 'allow_redirects' => false, 'progress' => function ($total, $downloaded) {
                    if ($downloaded > config('documentos.max_response_bytes')) {
                        throw new ProcesamientoFallido('La respuesta del procesador supera el límite permitido.');
                    }
                }])->withBody($stream, $mime)->post(rtrim($url, '/').'/procesar?modo='.rawurlencode($documento->modo_ocr).'&normalizar=true&ocr='.(($documento->ocr_habilitado??true)?'true':'false').($documento->tipo_registro === 'invitacion' ? '&transcribir=false' : ''));
        } catch (ProcesamientoFallido $error) {
            throw $error;
        } catch (Throwable) {
            throw new ProcesamientoFallido('No se pudo contactar con el procesador local o se agotó el tiempo de espera.');
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
        if (! $response->successful()) {
            $code = $response->json('detail.codigo');
            $messages = [
                'pdf_cifrado' => 'El PDF está protegido con contraseña.',
                'pdf_corrupto' => 'El PDF está dañado y requiere reparación.',
                'pdf_invalido' => 'No se pudo leer el PDF.',
                'paginas_excedidas' => 'El documento supera el máximo de páginas permitido.',
                'pixeles_excedidos' => 'La imagen o página supera el límite de píxeles.',
                'imagen_invalida' => 'La imagen está dañada o no coincide con su formato.',
                'idioma_no_disponible' => 'Falta instalar el idioma requerido de Tesseract.',
                'tesseract_no_disponible' => 'Tesseract no está disponible en el servidor.',
            ];
            throw new ProcesamientoFallido($messages[$code] ?? match ($response->status()) {
                401,403 => 'La clave del procesador no es válida o el acceso no es local.',
                503 => 'El procesador está ocupado o no está disponible. Reintenta más tarde.',
                504,408 => 'El procesamiento superó el tiempo permitido.',
                default => 'El procesador rechazó el documento o devolvió un error.',
            });
        }
        if (strlen($response->body()) > config('documentos.max_response_bytes')) {
            throw new ProcesamientoFallido('La respuesta del procesador supera el límite permitido.');
        }

        $package = app(PaqueteDigitalizado::class)->leer($response->body());
        if(($package['resultado']['estado']??null)==='requiere_ocr')throw new ProcesamientoFallido('El PDF contiene páginas sin texto digital suficiente. Activa el OCR y reintenta, o carga un PDF cuyo texto se pueda seleccionar.');
        $result = $this->validar($package['resultado']);
        $result['_pdf'] = $package['pdf'];
        $result['_invitacion'] = $package['invitacion'] ?? null;
        if (isset($result['componentes_paginas']) && count($result['componentes_paginas']) !== collect($documento->componentes)->where('tipo', 'documento')->count()) {
            throw new ProcesamientoFallido('Las páginas no coinciden con los componentes recibidos.');
        }
        $omitted = collect($result['paginas'])->every(fn ($page) => $page['metodo'] === 'sin_transcripcion');
        if ($omitted !== ($documento->tipo_registro === 'invitacion')
            || ($documento->tipo_registro !== 'invitacion' && collect($result['paginas'])->contains(fn ($page) => $page['metodo'] === 'sin_transcripcion'))
            || (bool) $documento->invitacion_nombre !== isset($result['_invitacion'])) {
            throw new ProcesamientoFallido('El resultado no coincide con los componentes solicitados.');
        }

        foreach($result['paginas'] as &$page){
            $clean=app(LimpiezaLogotipo::class)->limpiar($page['texto']);
            if($clean!==$page['texto']){
                if(!empty($page['variantes_ocr'])){
                    $page['variantes_ocr'][0]['texto_lectura_inicial']??=$page['texto'];
                    $page['variantes_ocr'][0]['texto']=$clean;
                }
                $page['texto']=$clean;
                $page['observaciones'][]='Se retiró ruido gráfico aislado de cabecera o pie; la lectura anterior se conserva en las variantes OCR.';
            }
        }
        unset($page);
        $result['texto_completo']=implode("\f",array_column($result['paginas'],'texto'));
        return $result;
    }

    public function validar(mixed $data): array
    {
        if (! is_array($data)) {
            throw new ProcesamientoFallido('El procesador no devolvió un JSON válido.');
        }
        $validator = Validator::make($data, [
            'estado' => 'required|in:completado', 'numero_paginas' => 'required|integer|min:1|max:1000',
            'duracion_total_ms' => 'required|integer|min:0', 'texto_completo' => 'present|string',
            'paginas' => 'required|array|min:1|max:1000', 'paginas.*.numero' => 'required|integer|min:1',
            'paginas.*.metodo' => 'required|in:digital,ocr,sin_transcripcion', 'paginas.*.texto' => 'present|string',
            'invitacion_paginas' => 'nullable|integer|min:1|max:1000',
            'componentes_paginas' => 'nullable|array|list|min:1|max:19',
            'componentes_paginas.*' => 'required|integer|min:1|max:1000',
            'paginas.*.duracion_ms' => 'required|integer|min:0', 'paginas.*.observaciones' => 'present|array',
            'paginas.*.observaciones.*' => 'string', 'paginas.*.texto_digital' => 'nullable|string',
            'paginas.*.variantes_ocr' => 'present|array|max:2',
            'paginas.*.variantes_ocr.*.modo' => 'required|in:original,preprocesado',
            'paginas.*.variantes_ocr.*.texto' => 'present|string',
            'paginas.*.variantes_ocr.*.duracion_ms' => 'required|integer|min:0',
            'paginas.*.variantes_ocr.*.operaciones' => 'present|array',
            'paginas.*.variantes_ocr.*.rotacion_aplicada' => 'sometimes|integer|in:0,90,180,270',
            'paginas.*.variantes_ocr.*.operaciones.*' => 'string',
            'paginas.*.variantes_ocr.*.texto_pagina_completa' => 'nullable|string',
            'paginas.*.variantes_ocr.*.texto_lectura_inicial' => 'nullable|string',
            'paginas.*.variantes_ocr.*.alcance' => 'sometimes|in:pagina_completa,contenido_principal',
            'paginas.*.variantes_ocr.*.exclusiones' => 'sometimes|array|max:5',
            'paginas.*.variantes_ocr.*.exclusiones.*' => 'string',
            'paginas.*.variantes_ocr.*.lecturas_regionales' => 'sometimes|array|list|max:32',
            'paginas.*.variantes_ocr.*.lecturas_regionales.*' => 'required|array:region,caja,coordenadas,texto_previo,lecturas,discrepancia,decision',
            'paginas.*.variantes_ocr.*.lecturas_regionales.*.region' => 'required|string|max:100',
            'paginas.*.variantes_ocr.*.lecturas_regionales.*.caja' => 'required|array|list|size:4',
            'paginas.*.variantes_ocr.*.lecturas_regionales.*.caja.*' => 'required|numeric|between:0,1',
            'paginas.*.variantes_ocr.*.lecturas_regionales.*.coordenadas' => 'required|in:pagina_preprocesada',
            'paginas.*.variantes_ocr.*.lecturas_regionales.*.texto_previo' => 'present|string|max:10000',
            'paginas.*.variantes_ocr.*.lecturas_regionales.*.discrepancia' => 'required|boolean',
            'paginas.*.variantes_ocr.*.lecturas_regionales.*.decision' => 'required|in:conservar_previa,coincidencia',
            'paginas.*.variantes_ocr.*.lecturas_regionales.*.lecturas' => 'required|array|list|size:2',
            'paginas.*.variantes_ocr.*.lecturas_regionales.*.lecturas.*' => 'required|array:modelo,motor,idioma,psm,texto,confianzas,duracion_ms,configuracion',
            'paginas.*.variantes_ocr.*.lecturas_regionales.*.lecturas.*.modelo' => 'required|in:precision,principal',
            'paginas.*.variantes_ocr.*.lecturas_regionales.*.lecturas.*.motor' => 'required|in:tesseract',
            'paginas.*.variantes_ocr.*.lecturas_regionales.*.lecturas.*.idioma' => 'required|in:spa',
            'paginas.*.variantes_ocr.*.lecturas_regionales.*.lecturas.*.psm' => 'required|integer|in:7',
            'paginas.*.variantes_ocr.*.lecturas_regionales.*.lecturas.*.texto' => 'present|string|max:10000',
            'paginas.*.variantes_ocr.*.lecturas_regionales.*.lecturas.*.confianzas' => 'present|array|list|max:4096',
            'paginas.*.variantes_ocr.*.lecturas_regionales.*.lecturas.*.confianzas.*' => 'numeric|between:-1,100',
            'paginas.*.variantes_ocr.*.lecturas_regionales.*.lecturas.*.duracion_ms' => 'required|integer|min:0',
            'paginas.*.variantes_ocr.*.lecturas_regionales.*.lecturas.*.configuracion' => 'required|array:psm,dpi',
            'paginas.*.variantes_ocr.*.lecturas_regionales.*.lecturas.*.configuracion.psm' => 'required|integer|in:7',
            'paginas.*.variantes_ocr.*.lecturas_regionales.*.lecturas.*.configuracion.dpi' => 'required|integer|between:100,400',
        ]);
        if ($validator->fails() || count($data['paginas'] ?? []) !== ($data['numero_paginas'] ?? null)) {
            throw new ProcesamientoFallido('La respuesta del procesador tiene una estructura inválida.');
        }
        if (isset($data['componentes_paginas']) && array_sum($data['componentes_paginas']) !== $data['numero_paginas']) {
            throw new ProcesamientoFallido('La suma de páginas de los componentes no coincide con el documento.');
        }
        foreach ($data['paginas'] as $index => $page) {
            if ($page['numero'] !== $index + 1 || ($page['metodo'] === 'ocr'
                ? empty($page['variantes_ocr']) || $page['texto'] !== $page['variantes_ocr'][0]['texto']
                : ! empty($page['variantes_ocr']))) {
                throw new ProcesamientoFallido('La respuesta del procesador contiene páginas o variantes inconsistentes.');
            }
            if ($page['metodo'] === 'sin_transcripcion' && ($page['texto'] !== '' || ! empty($page['texto_digital']))) {
                throw new ProcesamientoFallido('La invitación no debe contener texto extraído.');
            }
        }
        if ($data['texto_completo'] !== implode("\f", array_column($data['paginas'], 'texto'))) {
            throw new ProcesamientoFallido('El texto completo no coincide con las páginas recibidas.');
        }

        return $data;
    }
}
