<?php

namespace App\Support;

class TextoInterfaz
{
    public static function estado(?string $estado): string
    {
        return [
            'pendiente'=>'En espera', 'pendiente_modelo'=>'Pendiente de análisis',
            'en_cola'=>'En espera', 'procesando'=>'En proceso', 'completado'=>'Análisis terminado',
            'requiere_revision'=>'Requiere revisión', 'revisado'=>'Revisado', 'regla_fija'=>'Datos básicos de invitación',
            'ia_desactivada'=>'Solo transcripción', 'error'=>'Necesita atención', 'fallido'=>'Necesita atención',
            'sin_clasificar'=>'Pendiente de revisión', 'listo'=>'Listo para buscar',
            'sin_texto'=>'Sin texto disponible', 'ilegible'=>'Ilegible: nueva captura', 'captura_ilegible'=>'Se necesita una nueva captura', 'publicada'=>'Publicada', 'retirada'=>'Retirada',
            'administrador'=>'Administrador', 'consulta'=>'Consulta',
            'comision'=>'Comisión', 'comunidad'=>'Comunidad',
            'referencia'=>'Referencia', 'ajuste'=>'Ajuste', 'prueba'=>'Evaluación final',
            'original'=>'Lectura original', 'preprocesado'=>'Lectura con imagen mejorada',
        ][$estado ?? ''] ?? 'Sin información';
    }

    public static function accion(string $accion): string
    {
        return [
            'documento_archivado'=>'Documento archivado', 'metadatos_editados'=>'Datos del documento actualizados',
            'separacion_automatica_corregida'=>'Agrupación automática corregida',
            'transcripcion_corregida'=>'Texto corregido', 'enviado_papelera'=>'Documento enviado a papelera', 'historial_limpiado'=>'Registro retirado del historial', 'composicion_decidida'=>'Decisión sobre documento con varios tipos', 'documento_dividido'=>'Documento separado por tipo', 'documento_separado'=>'Parte creada al separar un documento', 'historial_restaurado'=>'Registro recuperado en el historial',
            'transcripcion_confirmada'=>'Lectura del documento confirmada', 'lectura_nube_solicitada'=>'Mejora de lectura solicitada',
            'lectura_nube_completada'=>'Lectura mejorada con Gemini',
            'captura_ilegible'=>'Nueva captura necesaria', 'captura_sustituida'=>'Captura del documento sustituida', 'captura_retirada'=>'Carga ilegible retirada de la cola',
            'documento_restaurado'=>'Documento restaurado', 'referencia_confirmada'=>'Referencia confirmada',
            'referencia_retirada'=>'Referencia retirada', 'usuario_creado'=>'Cuenta creada',
            'usuario_actualizado'=>'Cuenta actualizada', 'perfil_actualizado'=>'Perfil actualizado',
            'limites_ocr_actualizados'=>'Límites de procesamiento actualizados', 'ocr_configurado'=>'Reconocimiento OCR configurado', 'catalogo_creado'=>'Comisión o comunidad agregada', 'tipo_documental_creado'=>'Tipo documental agregado',
            'catalogo_actualizado'=>'Descripción del catálogo actualizada', 'competencias_versionadas'=>'Competencias actualizadas',
            'indice_busqueda_solicitado'=>'Preparación de búsqueda solicitada',
            'busqueda_inteligente_configurada'=>'Búsqueda inteligente configurada',
        ][$accion] ?? 'Cambio registrado';
    }

    public static function metodo(?string $metodo): string
    {
        if (!$metodo) return 'Pendiente';
        if ($metodo === 'sin_transcripcion') return 'Sin transcripción';
        if ($metodo === 'nube') return 'Lectura de Gemini';
        if (str_contains($metodo,'ocr') && str_contains($metodo,'digital')) return 'Texto y escaneo';
        if (str_contains($metodo,'ocr')) return 'Lectura de imagen';
        if (str_contains($metodo,'digital')) return 'Texto del archivo';
        return 'Lectura automática';
    }

    public static function mensaje(?string $mensaje): string
    {
        if (!$mensaje) return '';
        $texto = trim($mensaje);
        if (preg_match('/SQLSTATE|Traceback|Stack trace|[A-Z]:\\\\|<html|^\\{|^\\[/i', $texto)) {
            return 'No se pudo completar la operación. Vuelve a intentarlo; si continúa, consulta con la persona administradora.';
        }
        if (preg_match('/vectores|embeddings|digest/i', $texto)) {
            return 'La búsqueda inteligente no está disponible. Solicita al administrador que revise su configuración y prepare la búsqueda nuevamente.';
        }
        if (preg_match('/JSON|esquema|schema|payload|tokens/i', $texto)) {
            return 'No se pudieron completar los datos automáticamente. Puedes revisarlos y escribirlos manualmente, o reintentar el análisis.';
        }
        if (preg_match('/sha256|sha-256|\\bhash\\b/i', $texto)) {
            return 'No se pudo comprobar el archivo original. Solicita una revisión a la persona administradora antes de continuar.';
        }
        if (str_contains($texto, 'validation.')) {
            return 'Revisa los datos del formulario e inténtalo de nuevo.';
        }
        return strtr($texto, [
            'JSON'=>'respuesta de la IA', 'json'=>'respuesta de la IA',
            'hash registrado'=>'archivo guardado', 'hash del original'=>'archivo original', 'índice vectorial'=>'búsqueda inteligente',
            'indexación'=>'preparación de búsqueda', 'fragmentos del índice'=>'contenido que se puede preparar para buscar',
            'Hay demasiados fragmentos.'=>'La búsqueda abarca demasiado contenido.',
            'metadatos'=>'datos del documento', 'Metadatos'=>'Datos del documento',
            'transacción'=>'guardado', 'trabajador'=>'procesamiento',
        ]);
    }

    public static function detalles(mixed $datos): array
    {
        if (is_string($datos)) $datos = json_decode($datos, true);
        if (!is_array($datos)) return [];
        $etiquetas = [
            'nombre'=>'Nombre', 'name'=>'Nombre', 'usuario'=>'Usuario de acceso', 'username'=>'Usuario de acceso',
            'correo'=>'Correo de contacto', 'email'=>'Correo de contacto', 'rol'=>'Rol', 'activo'=>'Activo',
            'activa'=>'Activa', 'tiene_foto'=>'Foto de perfil', 'contrasena_actualizada'=>'Contraseña cambiada',
            'codigo_sistema'=>'Código', 'comision'=>'Comisión', 'tipo_movimiento'=>'Movimiento',
            'fecha_documento'=>'Fecha del documento', 'comunidad'=>'Comunidad', 'tipo_documental'=>'Tipo de documento',
            'numero_documento'=>'Número del oficio', 'remitente'=>'Remitente', 'destinatario'=>'Destinatario',
            'asunto'=>'Asunto', 'resumen'=>'Resumen', 'observaciones'=>'Observaciones', 'descripcion'=>'Descripción',
            'tipo'=>'Tipo', 'codigo'=>'Código', 'estado'=>'Estado', 'version'=>'Versión',
            'particion'=>'Uso del ejemplo', 'grupo'=>'Grupo de documentos', 'procedencia'=>'Procedencia',
            'usado_en_ajustes'=>'Utilizado para ajustes', 'validador'=>'Revisado por',
            'pagina'=>'Página', 'numero_pagina'=>'Página', 'documentos'=>'Cantidad de documentos',
            'paginas'=>'Cantidad de páginas',
            'metadatos_requieren_revision'=>'Revisar los datos del documento',
            'max_upload_kb'=>'Tamaño máximo de carga', 'http_timeout'=>'Tiempo de respuesta',
            'job_timeout'=>'Tiempo de la tarea', 'texto'=>'Texto', 'fuente'=>'Fuente',
            'ubicacion'=>'Página o sección', 'url'=>'Enlace', 'vigente_desde'=>'Vigente desde',
            'vigente_hasta'=>'Vigente hasta',
        ];
        $salida = [];
        foreach ($datos as $campo=>$valor) {
            if (!isset($etiquetas[$campo])) continue;
            if ($valor === null || $valor === '') $valor = 'Sin dato';
            elseif (is_bool($valor) || in_array($campo,['activo','activa','tiene_foto','contrasena_actualizada','usado_en_ajustes','metadatos_requieren_revision'],true)) $valor = $valor ? 'Sí' : 'No';
            elseif (in_array($campo,['rol','estado','tipo','particion'],true)) $valor = self::estado((string)$valor);
            elseif ($campo === 'max_upload_kb') $valor = number_format((int)$valor / 1024, 0).' MB';
            elseif (in_array($campo,['http_timeout','job_timeout'],true)) $valor .= ' segundos';
            elseif (is_array($valor)) $valor = self::detalles($valor);
            $salida[$etiquetas[$campo]] = $valor;
        }
        return $salida;
    }
}
