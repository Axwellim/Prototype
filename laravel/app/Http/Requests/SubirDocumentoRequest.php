<?php

namespace App\Http\Requests;

use App\Rules\DocumentoSeguro;
use Illuminate\Foundation\Http\FormRequest;

class SubirDocumentoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $file = ['bail', 'file', 'max:'.config('documentos.max_upload_kb'), new DocumentoSeguro];

        return [
            'archivo' => array_merge(['required_without_all:archivos,invitacion,invitaciones', 'prohibits:archivos,invitacion,invitaciones'], $file),
            'archivos' => 'sometimes|array|list|min:1|max:19',
            'archivos.*' => $file,
            'invitacion' => array_merge(['sometimes', 'prohibits:invitaciones'], $file),
            // Invitación cargada sola en varias partes (por ejemplo, un PDF y una foto).
            'invitaciones' => 'sometimes|array|list|min:2|max:19|prohibits:archivos',
            'invitaciones.*' => $file,
            'confirmacion_segundo' => 'sometimes|boolean',
            'invitacion_movimiento' => 'nullable|in:Recibido,Enviado',
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            if($validator->errors()->isNotEmpty())return;
            if(!app(\App\Services\AjustesProcesamiento::class)->ocrActivo()) {
                foreach(collect($this->allFiles())->flatten() as $file) {
                    if((new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath())!=='application/pdf') {
                        $validator->errors()->add('archivo','El OCR está desactivado. Selecciona un PDF con texto digital; las fotos e imágenes requieren activar el OCR.');
                        return;
                    }
                }
            }
            $files = $this->file('archivos', []);
            $invitation = $this->file('invitacion');
            $invitationParts = $this->file('invitaciones', []);
            if (! is_array($files) || $validator->errors()->isNotEmpty()) {
                return;
            }
            if (! $files && ! $invitation && ! $invitationParts && ! $this->hasFile('archivo')) {
                $validator->errors()->add('archivos', 'Selecciona un documento o una invitación.');
            }
            $total = collect($files)->sum(fn ($file) => $file->getSize()) + ($invitation?->getSize() ?? 0)
                + collect($invitationParts)->sum(fn ($file) => $file->getSize());
            if ($total > config('documentos.max_upload_kb') * 1024 - 32768) {
                $validator->errors()->add('archivos', 'El conjunto de archivos supera el tamaño máximo de carga.');
            }
            if ($files && $invitation && ! $this->boolean('confirmacion_segundo')) {
                $validator->errors()->add('confirmacion_segundo', 'Confirma el aviso del segundo componente antes de guardar.');
            }
        }];
    }

    public function messages(): array
    {
        return ['archivo.required' => 'Selecciona un archivo.', 'archivo.file' => 'No se recibió un archivo válido.', 'archivo.max' => 'El archivo supera el tamaño máximo permitido.'];
    }
}
