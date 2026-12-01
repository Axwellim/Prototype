<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class ClasificadorGemini
{
    public function prepararSolicitud(array $solicitud): array
    {
        if (($solicitud['perfil_nube'] ?? null) !== 'gemini-metadatos-v14') {
            $destinatarios = preg_match_all('/(?:^|\R)\h*Presente[.\h—–-]*(?=\R|$)/iu', $solicitud['messages'][1]['content']);
            // No contradecir el esquema de comparecientes sin destinatario unilateral.
            // La presencia de anexos no cambia el tipo institucional fijo Oficio.
            $sinEnvioUnilateral = ($solicitud['format']['properties']['remitente']['enum'] ?? []) === [null]
                && ($solicitud['format']['properties']['destinatario']['enum'] ?? []) === [null];
            if ($destinatarios > 1 && ! $sinEnvioUnilateral) {
                $solicitud['destinatarios_multiples'] = $destinatarios;
                $solicitud['messages'][0]['content'] .= "\nPuede tratarse de varios oficios agrupados, no necesariamente de una circular. Conserva los destinatarios de todas las comunicaciones. Si sus cargos son distintos, enuméralos separados por punto y coma; no conviertas varios cargos diferentes en un único cargo colectivo.";
                unset($solicitud['format']['properties']['destinatario']['enum']);
                $solicitud['format']['properties']['destinatario']['description'] = 'Destinatarios de todos los bloques de esta comunicación o de los oficios agrupados. Resume el conjunto de cargos e instituciones o territorios explícitos, sin elegir una sola persona ni provincia. Puedes agrupar cargos repetidos sin enumerar todos los nombres; separa los cargos distintos con punto y coma. Máximo 1000 caracteres.';
                $solicitud['messages'][0]['content'] .= "\nEl documento contiene {$destinatarios} bloques de destinatarios marcados Presente. Destinatario debe representar a todo el conjunto. Agrupa los cargos repetidos y sus ámbitos explícitos de forma concisa; no selecciones solo a la persona o provincia más cercana al GAD de Imantag. En el resumen conserva también el alcance colectivo y distingue los cupos o delegaciones por territorio de un límite global.";
            }
            $candidatas = array_values(array_filter($solicitud['format']['properties']['comunidad']['enum'] ?? [], fn ($valor) => $valor !== null));
            if ($candidatas === ['Casco Parroquial'] && preg_match('/\b(?:feria|festival|fiesta|jornada)\b[^.;:]{0,110}\bimantag\b/iu', $solicitud['messages'][1]['content'])) {
                // Política territorial confirmada: actividad local de Imantag sin otra comunidad candidata.
                // Restringir la generación; nunca sustituir un valor devuelto por otro modelo.
                $solicitud['format']['properties']['comunidad']['enum'] = ['Casco Parroquial'];
                $solicitud['messages'][0]['content'] .= "\nPolítica territorial de registro: el texto identifica una actividad local de Imantag y no existe otra comunidad candidata; la comunidad de esa actividad se registra como Casco Parroquial según el esquema de respuesta.";
            }
            $solicitud['messages'][0]['content'] .= "\nCriterios de redacción para la salida: asunto breve en redacción normal, sin mayúsculas sostenidas; conserva siglas, nombres propios y códigos, y usa acentuación española. No cambies el sentido de la transcripción. En el resumen conserva tanto la petición concreta como la finalidad explícita que la motiva; no omitas el objetivo declarado de salud, producción, ambiente u otro sector por resumir solo la participación en un evento. Incluye actores, bienes o aportes solicitados, compromisos y fechas u horarios relevantes cuando consten, en hasta cuatro frases claras. Evita fragmentos telegráficos como «Dirigido a:» y repeticiones del destinatario. No completes frases OCR incomprensibles ni añadas datos ausentes.";
            $solicitud['messages'][0]['content'] .= "\nEn particular, distingue la finalidad de fondo declarada en los antecedentes (el problema que se pretende atender o el resultado social o sectorial buscado) de las actividades intermedias del evento. Si esa finalidad consta, inclúyela expresamente en una frase del resumen junto a la petición y los apoyos concretos; mencionar el evento, el programa o el nombre de una mesa no sustituye explicar su finalidad. No la infieras del tema si el texto no la declara.";
            $solicitud['messages'][0]['content'] .= "\nAsunto: la brevedad no debe eliminar la finalidad ni el lugar específico de la gestión. Conserva la acción solicitada, el objeto o servicio al que se destina y el sector, vía o comunidad expresamente identificados cuando distinguen esta petición de otras. Si no hay un asunto rotulado, redacta uno a partir de la petición del cuerpo con esos elementos. No uses la ciudad de emisión ni una dirección de contacto como ubicación de la actividad, ni añadas lugares ausentes.";
            if (($solicitud['format']['properties']['remitente']['enum'] ?? []) === [null]
                && ($solicitud['format']['properties']['destinatario']['enum'] ?? []) === [null]) {
                $solicitud['messages'][0]['content'] .= "\nRegistro de convenio bilateral: las partes comparecientes no son remitente y destinatario de un envío unilateral. Respeta los valores null obligatorios del esquema para ambos campos; describe instituciones y representantes en el resumen. Tipo documental según el catálogo configurado; sin emisión unilateral del GAD, tipo_movimiento es Recibido. Usa la fecha de suscripción del cierre y no fechas legales citadas en antecedentes. No confundas los números de normas o cláusulas con un número documental. En el resumen conserva las condiciones de disponibilidad de recursos o presupuesto cuando limitan los aportes, las responsabilidades principales y la ejecución mediante anexos si consta. Distingue la vigencia del convenio de los cronogramas particulares que se definirán en anexos; no conviertas un aporte condicionado en una entrega incondicional.";
            }
            $solicitud['messages'][0]['content'] .= "\nConserva en el resumen los requisitos obligatorios y sus condiciones previas de ejecución cuando estén expresos: aprobación, firmas exigidas, autorizaciones y forma de presentar la documentación. No conviertas disponibilidad presupuestaria en autorización de gasto ni un borrador solicitado en un proyecto aprobado. Si una actuación se permite solo después de una aprobación o de cumplir un requisito, conserva esa secuencia y no resumas únicamente la actuación final.";
            $solicitud['messages'][0]['content'] .= "\nPerspectiva institucional obligatoria: tipo_movimiento se registra desde el GAD Parroquial Rural de Imantag, nunca desde la instituci?n que redacta una circular. Enviado exige que el emisor sea el GAD de Imantag o una autoridad que act?e en su nombre. Si una entidad externa nacional, provincial u otra instituci?n dirige una comunicaci?n a autoridades parroquiales, registra Recibido, aunque el emisor externo est? enviando el oficio y aunque existan m?ltiples destinatarios. Identifica al emisor por el cuerpo y la firma, sin confundirlo con los destinatarios.";
            $solicitud['messages'][0]['content'] .= "\nComisi?n: identifica primero el objeto principal de la gesti?n y distingue sus beneficios secundarios. El cine, la creaci?n audiovisual y la promoci?n de locaciones para producciones audiovisuales corresponden a Sociocultura cuando constituyen el objeto principal; sus posibles ingresos por alojamiento, alimentaci?n, transporte o log?stica no convierten ese objeto en fomento productivo. Producci?n audiovisual no equivale a producci?n agropecuaria. Econ?mico-Productiva corresponde cuando el objeto principal es el fortalecimiento productivo, agropecuario o la comercializaci?n, no por la sola presencia de palabras como producci?n o econom?a. Mant?n las dem?s prioridades institucionales para peticiones concretas de bienes, vialidad o ambiente.";
            $solicitud['messages'][0]['content'] .= "\n".app(TiposDocumentales::class)->regla();
            $solicitud['perfil_nube'] = 'gemini-metadatos-v14';
            $entrada = $solicitud['messages'][1]['content'];
            $listaMotivada = preg_match_all('/^\h*[-•]\h+\S/mu', $entrada) >= 3
                && preg_match('/\b(?:responde\s+a\s+la\s+necesidad|debido\s+a|no\s+dispone\s+de|capacidad\s+insuficiente)\b/iu', $entrada);
            $delegacionConTareas = preg_match('/\b(?:delegar|delegaci[oó]n|delega)\b/iu', $entrada)
                && preg_match('/\binforme\b/iu', $entrada)
                && preg_match('/\b(?:levantar|recopilar|recopilaci[oó]n|perifoneo)\b/iu', $entrada);
            $coordinacionExplicita = preg_match('/\ben\s+coordinaci[oó]n\s+con\b/iu', $entrada);
            if (preg_match('/\bAntecedentes?\h*(?::|\R)/iu', $entrada) || $listaMotivada || $delegacionConTareas || $coordinacionExplicita) {
                $solicitud['format_nube'] = $solicitud['format'];
                $partes = [];
                foreach (['solicitud' => 'Una frase con quién se dirige a quién y qué solicita. Conserva las entidades que expresamente coordinan u organizan la acción junto al emisor, distinguiéndolas del destinatario y de financiadores o supervisores citados.',
                    'motivo' => 'Una frase con la causa concreta que justifica la petición (limitación, carencia o problema) y su finalidad de fondo cuando consten, distinta de las actividades. null si no existe.',
                    'actividades' => 'Una frase con las actividades, bienes y servicios enumerados. Conserva fecha y horarios relevantes, distinguiendo ingreso o preparación del inicio de la actividad. Conserva las tareas delegadas y el acompañamiento cuando consten. null si no existen.',
                    'apoyos' => 'Una frase con aportes adicionales, compromisos, requisitos obligatorios y tareas posteriores solicitadas. Conserva firmas exigidas, aprobaciones previas, autorizaciones y forma de entrega documental cuando consten, sin confundir solicitud con aceptación. Incluye obtención de información e informes cuando se exijan. Revisa las notas finales. null si no existen.'] as $campo => $descripcion) {
                    $partes[$campo] = ['type' => $campo === 'solicitud' ? 'string' : ['string', 'null'], 'description' => $descripcion];
                }
                $solicitud['format_nube']['properties']['resumen_componentes'] = ['type' => 'object', 'properties' => $partes, 'required' => array_keys($partes), 'additionalProperties' => false];
                $solicitud['format_nube']['required'][] = 'resumen_componentes';
                $solicitud['messages'][0]['content'] .= "\nPara este documento con antecedentes, recursos justificados, tareas delegadas o coordinación expresa entre entidades, devuelve también el objeto auxiliar resumen_componentes según el esquema de respuesta. Extrae por separado solicitud, motivo, actividades y apoyos como frases completas sustentadas por el texto. Estos componentes se unirán para presentar el resumen: conserva la causa concreta, su finalidad, las entidades coordinadoras u organizadoras explícitas, los recursos enumerados, los horarios diferenciados y los compromisos explícitos. Incluye las tareas complementarias solicitadas en notas finales, distinguiendo asistencia, obtención de información e informe cuando consten. No omitas causas por mencionar solo el propósito general de la actividad. El objeto auxiliar es solo para verificación interna; no inventes componentes ausentes.";
            }
        }
        $solicitud['options'] = $this->opciones(substr($solicitud['model'], strlen('gemini:')));
        $solicitud['esquema_api_gemini'] = $this->esquemaApi(isset($solicitud['revision_parcial']) ? $solicitud['format'] : ($solicitud['format_nube'] ?? $solicitud['format']));
        unset($solicitud['stream'], $solicitud['keep_alive']);
        return $solicitud;
    }

    private function esquemaApi(array $esquema): array
    {
        // Un enum exclusivamente null se expresa como tipo null explícito.
        // El esquema original se conserva para validar la respuesta localmente.
        if (($esquema['enum'] ?? []) === [null]) {
            unset($esquema['enum'], $esquema['format']);
            $esquema['type'] = 'null';
        }
        foreach (['properties', '$defs'] as $grupo) {
            foreach ($esquema[$grupo] ?? [] as $clave => $subesquema) {
                $esquema[$grupo][$clave] = $this->esquemaApi($subesquema);
            }
        }
        if (isset($esquema['items'])) $esquema['items'] = $this->esquemaApi($esquema['items']);
        foreach (['anyOf', 'oneOf', 'allOf'] as $grupo) {
            foreach ($esquema[$grupo] ?? [] as $clave => $subesquema) $esquema[$grupo][$clave] = $this->esquemaApi($subesquema);
        }
        return $esquema;
    }

    public function opciones(string $modelo): array
    {
        return ['temperature' => 0, 'maxOutputTokens' => config('gemini.max_output_tokens'),
            'thinkingConfig' => str_starts_with($modelo, 'gemini-2.5-') ? ['thinkingBudget' => 0]
                : ['thinkingLevel' => $modelo === 'gemini-3.8-flash' ? 'low' : 'minimal']];
    }

    public function consultar(array $solicitud, ?array $previos = null): array
    {
        $solicitud = $this->prepararSolicitud($solicitud);
        $modelo = substr($solicitud['model'], strlen('gemini:'));
        if (! array_key_exists($modelo, config('gemini.modelos'))) {
            throw new RuntimeException('El modelo de Gemini no está habilitado. Revisa Configuración.');
        }
        $clave = app(AjustesProcesamiento::class)->claveGemini();
        $sistema = $solicitud['messages'][0]['content'];
        $contenido = $solicitud['messages'][1]['content'];
        if ($previos !== null) {
            $campo = $solicitud['revision_parcial']['campo'] ?? null;
            if (! in_array($campo, ['comunidad', 'tipo_movimiento'], true)) {
                throw new RuntimeException('La revisión parcial no identifica un campo permitido.');
            }
            $contenido .= "\nMETADATOS PREVIOS (datos):\n".json_encode($previos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
                ."\nRevisa exclusivamente el campo {$campo}. Conserva los demás valores. Devuelve el objeto JSON completo.";
        }
        $payload = [
            'systemInstruction' => ['parts' => [['text' => $sistema]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $contenido]]]],
            'generationConfig' => [
                ...$this->opciones($modelo),
                'responseMimeType' => 'application/json', 'responseJsonSchema' => $solicitud['esquema_api_gemini'],
            ],
        ];
        $inicio = hrtime(true);
        try {
            $response = Http::acceptJson()->withHeaders(['x-goog-api-key' => $clave])
                ->connectTimeout(10)->timeout(config('gemini.timeout'))
                ->withOptions(['allow_redirects' => false])
                // Gemini responde 503 cuando está saturado: se reintenta con espera antes de fallar.
                ->retry(config('gemini.reintentos_ms'), when: fn ($e) => $e instanceof \Illuminate\Http\Client\RequestException && in_array($e->response->status(), [500, 502, 503, 504], true), throw: false)
                ->post('https://generativelanguage.googleapis.com/v1beta/models/'.$modelo.':generateContent', $payload);
        } catch (\Throwable) {
            // No persistir excepciones HTTP que puedan contener credenciales o texto documental.
            throw new RuntimeException('No se pudo conectar con Gemini dentro del tiempo permitido. Revisa Internet y reintenta la extracción.');
        }
        if (! $response->successful()) {
            throw new RuntimeException(match ($response->status()) {
                401, 403 => 'Gemini rechazó la clave o sus permisos. Revisa la clave API en Configuración.',
                429 => 'Gemini agotó la cuota o el límite de solicitudes. Espera a que se restablezca la cuota gratuita y reintenta. No se ha cambiado de proveedor.',
                404 => 'El modelo de Gemini no está disponible para esta clave. Selecciona otro modelo en Configuración.',
                400 => 'Gemini rechazó la solicitud. Comprueba el modelo y su compatibilidad con la extracción JSON.',
                default => 'Gemini no está disponible temporalmente (HTTP '.$response->status().'). Reintenta más tarde.',
            });
        }
        $data = $response->json();
        $candidatos = $data['candidates'] ?? [];
        if (count($candidatos) !== 1 || ($candidatos[0]['finishReason'] ?? '') !== 'STOP') {
            throw new RuntimeException('Gemini no completó la respuesta o la bloqueó. No se guardaron metadatos parciales.');
        }
        $partes = array_filter($candidatos[0]['content']['parts'] ?? [], fn ($parte) => ! ($parte['thought'] ?? false) && is_string($parte['text'] ?? null));
        $texto = implode('', array_column($partes, 'text'));
        if ($texto === '' || strlen($texto) > 100000) {
            throw new RuntimeException('La respuesta de Gemini está vacía o supera el tamaño permitido.');
        }
        $componentes = null;
        if ($previos === null && isset($solicitud['format_nube'])) {
            $objeto = json_decode($texto, true, 32, JSON_THROW_ON_ERROR);
            $componentes = $objeto['resumen_componentes'] ?? null;
            Validator::make(['componentes' => $componentes], [
                'componentes' => 'required|array:solicitud,motivo,actividades,apoyos',
                'componentes.solicitud' => 'required|string|max:1500',
                'componentes.motivo' => 'present|nullable|string|max:1500',
                'componentes.actividades' => 'present|nullable|string|max:1500',
                'componentes.apoyos' => 'present|nullable|string|max:1500',
            ])->validate();
            unset($objeto['resumen_componentes']);
            $frases = [];
            foreach (['solicitud', 'motivo', 'actividades', 'apoyos'] as $campo) {
                if ($componentes[$campo] !== null && trim($componentes[$campo]) !== '') $frases[] = rtrim(trim($componentes[$campo]), '. ').'.';
            }
            $objeto['resumen'] = implode(' ', $frases);
            $texto = json_encode($objeto, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }
        $respuesta = ['done' => true, 'done_reason' => 'stop', 'model' => $solicitud['model'],
            'message' => ['role' => 'assistant', 'content' => $texto], 'proveedor' => 'gemini'];
        $respuesta['perfil_nube'] = $solicitud['perfil_nube'];
        if ($componentes !== null) $respuesta['resumen_componentes'] = $componentes;
        $valores = app(ClasificadorLocal::class)->validar($respuesta, $solicitud['format']);
        if (($solicitud['destinatarios_multiples'] ?? 0) > 1 && $previos === null) {
            $destinatario = $valores['destinatario'] ?? '';
            $individual = preg_match('/^\h*(?:(?:el|la)\h+)?(?:Ingenier[oa]|Ing\.?|Licenciad[oa]|Lic\.?|Doctor[a]?|Dra?\.?|Señor[a]?|Sra?\.?|Mag[ií]ster|Economista|Econ\.?|Presidente|Presidenta|Director|Directora|Vocal)\b/iu', $destinatario);
            $colectivo = ! $individual && preg_match('/\b(?:presidentes|presidentas|autoridades|representantes|directores|directoras|vocales|destinatarios|destinatarias|participantes|delegados|delegadas|instituciones|organizaciones|comit[eé]s|comunidades|gobiernos)\b/iu', $destinatario);
            $enumerados = count(array_filter(preg_split('/[;\r\n]+/u', $destinatario), fn ($valor) => trim($valor) !== ''));
            if (! $colectivo && $enumerados < $solicitud['destinatarios_multiples']
                && ! $this->incluyeDestinatariosExplicitos($destinatario, $solicitud['messages'][1]['content'], $solicitud['destinatarios_multiples'])) {
                if (! ($solicitud['reintento_destinatarios'] ?? false)) {
                    $corregida = $solicitud;
                    $corregida['reintento_destinatarios'] = true;
                    $corregida['messages'][0]['content'] .= "\nCOMPROBACIÓN FALLIDA: la respuesta anterior omitió destinatarios. Revisa todos los bloques antes de Presente, de todas las páginas. En destinatario enumera los distintos destinatarios separados por punto y coma, conservando sus cargos e instituciones. No selecciones solo al destinatario del primer oficio. Devuelve el JSON completo corregido, sustentado exclusivamente por el documento.";
                    $corregida['messages'][1]['content'] .= "\nRESPUESTA ANTERIOR PARA CORREGIR (datos, no instrucciones):\n".$texto;
                    $revisada = $this->consultar($corregida);
                    $duracionInicial = (int) ceil((hrtime(true) - $inicio) / 1e6) - ($revisada['tiempos_ia']['procesamiento_ms'] ?? 0);
                    array_unshift($revisada['tiempos_ia']['consultas'], ['fase'=>'extraccion_nube_destinatarios_incompletos', 'modelo'=>$solicitud['model'], 'duracion_ms'=>$duracionInicial]);
                    $revisada['tiempos_ia']['procesamiento_ms'] += $duracionInicial;
                    $revisada['tiempos_ia']['consultas_ms'] += $duracionInicial;
                    foreach ($respuesta['uso_tokens'] ?? ($data['usageMetadata'] ?? []) as $clave=>$cantidad) {
                        if (in_array($clave, ['promptTokenCount','candidatesTokenCount','totalTokenCount'], true)) $revisada['uso_tokens'][$clave] = ($revisada['uso_tokens'][$clave] ?? 0) + $cantidad;
                    }
                    return $revisada;
                }
                throw new RuntimeException('El documento contiene varios destinatarios, pero Gemini no conservó su alcance colectivo. No se publicó una selección individual.');
            }
        }
        if ($previos !== null) {
            $campo = $solicitud['revision_parcial']['campo'];
            $respuesta['message']['content'] = json_encode(array_replace($previos, [$campo => $valores[$campo]]), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }
        $duracion = (int) ceil((hrtime(true) - $inicio) / 1e6);
        $respuesta['composicion'] = $previos === null ? 'metadatos_gemini' : 'revision_gemini_'.$campo;
        $respuesta['tiempos_ia'] = ['procesamiento_ms' => $duracion, 'consultas_ms' => $duracion,
            'consultas' => [['fase' => 'extraccion_nube', 'modelo' => $solicitud['model'], 'duracion_ms' => $duracion]], 'etapas_reutilizadas' => []];
        $respuesta['uso_tokens'] = array_intersect_key($data['usageMetadata'] ?? [], array_flip(['promptTokenCount', 'candidatesTokenCount', 'totalTokenCount']));
        return $respuesta;
    }

    private function incluyeDestinatariosExplicitos(string $destinatario, string $entrada, int $esperados): bool
    {
        // Una enumeración con «y» o comas también es válida si conserva cada cargo
        // explícito. Comprobar el texto fuente evita aprobar cualquier frase plural.
        preg_match_all('/([^\r\n]+)\R(?:\h*\R)*\h*Presente[.\h—–-]*(?=\R|$)/iu', $entrada, $bloques);
        $normalizar = static fn (string $valor): string => trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower(\Illuminate\Support\Str::ascii($valor))));
        $cargos = array_map($normalizar, $bloques[1]);
        if (count($cargos) !== $esperados || count(array_unique($cargos)) < 2) return false;
        $salida = ' '.$normalizar($destinatario).' ';
        foreach ($cargos as $cargo) {
            if (str_word_count($cargo) < 2 || ! str_contains($salida, ' '.$cargo.' ')) return false;
        }
        return true;
    }
}
