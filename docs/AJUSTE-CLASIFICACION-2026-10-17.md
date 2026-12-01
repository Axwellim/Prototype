# Ajuste de clasificación — 17 de octubre de 2026

## Cobertura del resumen mediante componentes (v30)

Las revisiones v28/v29 mejoraron la atribución pero siguieron omitiendo destinatario o motivo. La redacción libre se sustituye internamente por cuatro componentes generados por IA: `solicitud` (emisor, destinatario, acción y finalidad), `motivo`, `situacion_actual` y `compromisos`. Los tres últimos admiten null si no constan. Se validan presencia, tipo y longitud; el servidor concatena las frases en ese orden, agregando únicamente puntuación. El JSON público conserva `resumen` como cadena. No se introducen nombres, causas ni compromisos de la referencia en la solicitud al modelo.

Se conservan modelos, presupuesto temporal, transcripción y PDF. Las etapas de extracción y decisión se reutilizan solo con solicitudes idénticas, respuesta completa y procedencia registrada; cronología y componentes se vuelven a consultar. Pasan 95 pruebas con 676 aserciones, incluida composición con todos los componentes, ausencia de componentes opcionales y conservación de respuestas originales. La evaluación real queda en `.tools/vialidad-imantag-metadatos-v30-verificacion.json` al terminar.

La prueba real v30 fue rechazada: el modelo de 1,5B repitió párrafos en los componentes y excedió la longitud. v31 solicita los componentes al modelo de decisión de 4B en la misma llamada que comisión, movimiento y evidencia. Así se evita una segunda lectura con el modelo mayor y se mantiene el presupuesto global de 540 segundos. Solo los documentos que requieren revisión del resumen amplían su salida estructurada de decisión a 650 tokens; la evidencia sigue siendo un identificador y no texto libre. Las revisiones parciales de movimiento no solicitan componentes. La respuesta original íntegra se archiva en decisión y el resumen registra ese origen; el servidor une únicamente las frases generadas por IA. Pasan 96 pruebas con 681 aserciones, incluida la ausencia de una segunda consulta de redacción y la conservación del origen. Evaluación real: `.tools/vialidad-imantag-metadatos-v31-verificacion.json` cuando termina.

La ejecución real v31 terminó en 367952 ms reutilizando la extracción inicial. La IA conservó petición, coemisores, clima y tránsito como causas, maquinaria presente interviniendo y compromiso futuro de hospedaje/alimentación; no mencionó al destinatario en el componente de solicitud. v32 conserva explícitamente ese campo ya extraído por IA mediante la etiqueta `Dirigido a:` después de la solicitud. Esta etiqueta es presentación del sistema, no redacción del modelo; no se introducen valores de referencia ni nombres específicos en el código. El resto del resumen son las frases devueltas por IA. La composición vuelve a validar la longitud y conserva su procedencia. Pasan las mismas 96 pruebas con 681 aserciones. La prueba real final conserva respuestas y comparación en `.tools/vialidad-imantag-metadatos-v32-verificacion.json`. Los tiempos de las verificaciones con etapas reutilizadas no son tiempos de una carga nueva completa.

## Peticiones conjuntas del GAD y comunidades (v26)

La carga 81 confundió al prefecto destinatario con el emisor. La transcripción identifica explícitamente al GAD Parroquial y a la comunidad en el saludo, y conserva sus firmas; el patrón anterior reconocía «a nombre de … reciba», pero no el orden «reciba … a nombre de …» utilizado en este oficio. Se amplía la identificación de candidatos literales para ambos órdenes, sin incorporar valores de referencia. La decisión recibe esas citas junto a los fragmentos numerados y distingue una petición conjunta de una comunicación dirigida al GAD.

Las solicitudes de autorización también activan la revisión del resumen. Su contexto incluye presentación del emisor, destinatario y párrafos de «informamos», para conservar la situación de la maquinaria y los compromisos comunitarios. Se mantienen modelos, presupuesto de tiempo, JSON público y respuestas originales. Pasan 93 pruebas con 663 aserciones, incluida la transcripción del caso; la evaluación real se registra por separado en `.tools/vialidad-imantag-metadatos-v26-verificacion.json` cuando termina.

La ejecución real v26 terminó en 511854 ms: Vialidad, Enviado, 2026-08-14, Piñán, Oficio y GADPRI-263-2026 coincidieron con la referencia. El remitente fue el GAD y la comunidad, y el PDF y el OCR se conservaron. La revisión detectó que la etapa temporal inventó una fecha de actividad a partir de la emisión. v27 restringe la fecha de actividad a null si no hay pasajes de fecha/horario de actividad y valida esa restricción. El resumen solicita mencionar expresamente al destinatario y conservar causas y emisores conjuntos.

La reutilización con solicitud idéntica se admite también desde una ejecución completada: se archiva su origen y solo se reutilizan extracción y decisión con respuestas completas, validándolas nuevamente; cronología y resumen se consultan de nuevo. Un cambio en modelo, opciones, esquema, instrucciones o texto impide reutilizar esa etapa. Pasan 94 pruebas con 671 aserciones. La comprobación real final se conserva en `.tools/vialidad-imantag-metadatos-v27-verificacion.json`.

v27 eliminó la fecha de actividad inventada, pero la redacción del resumen volvió a invertir emisor y destinatario. v28 proporciona al redactor los roles extraídos por IA en un objeto separado de los pasajes literales, sin valores de referencia, y distingue los compromisos de cada actor. Se conservan las respuestas de ambas pruebas para evitar presentar la corrección del movimiento como una validación de la calidad del resumen. La evaluación v28 se registra en `.tools/vialidad-imantag-metadatos-v28-verificacion.json`.

v28 corrigió la atribución, pero convirtió un compromiso de provisión en una entrega ya realizada. v29 refuerza la conservación de tiempos verbales. La verificación real conserva los seis campos principales correctos, identifica a GAD y comunidad como emisores y al prefecto como destinatario, y describe hospedaje/alimentación como ofrecimiento. No agrega fecha de actividad. El resumen aún omite detalles de la referencia (nombre del destinatario y causa del deterioro); no se considera una coincidencia textual ni una validación general de exactitud. Se conservaron PDF y OCR. Evidencia: `.tools/vialidad-imantag-metadatos-v29-verificacion.json`. La última revisión tomó 75503 ms reutilizando las dos primeras etapas; no representa el tiempo de una clasificación completa. Pasan 94 pruebas con 671 aserciones.

## Delegaciones sectoriales y fechas de emisión (v22)

La carga 80 evidenció confusión entre forma administrativa y finalidad, fecha de emisión y fecha de asistencia, y omisiones de tareas del cuerpo y la nota final. La referencia fue corregida por el usuario: el tipo documental debe permanecer Oficio, aunque el encabezado diga Delegación.

Las instrucciones clasifican una delegación por su objeto sectorial: prevención de incendios, manejo del fuego y restauración corresponden a Ambiente; la mera acción de delegar o solicitar un informe no determina Político Institucional. La IA debe elegir la fecha de la línea inicial de emisión, aun cuando comparta línea con el identificador. Se reconocen encabezados de Delegación Nro. y se normalizan institucionalmente como Oficio; el número se devuelve sin su etiqueta Nro.

Las delegaciones pasan también por revisión del resumen y cronología. La selección de evidencia conserva delegación, perifoneo y tareas de informes, y el resumen deja de estar limitado a peticiones de bienes. No se cambió la transcripción ni se suministraron los valores de referencia al modelo. Se añadieron pruebas del encabezado combinado y de la conservación de tareas y notas finales; pasan 90 pruebas con 632 aserciones.

La prueba real v22 acertó los seis campos principales en extracción/decisión, pero el modelo temporal devolvió las horas desconocidas como cadena `"null"`, que la validación rechazó correctamente. v23 restringe el esquema de cadenas a fechas ISO y horas HH:MM, manteniendo null JSON para datos ausentes. También compacta las instrucciones de decisión para reducir tiempo de lectura sin cambiar modelos ni ampliar el presupuesto. La evaluación completa conserva las respuestas originales en `.tools/delegacion-imantag-metadatos-v23-verificacion.json` cuando termina la ejecución.

v23 confirmó Ambiente, Enviado, 2025-08-15, Oficio y el número original, pero propuso horas ausentes y agotó los tokens repitiendo anotaciones internas en el resumen. v24 restringe las horas a candidatos escritos en la transcripción (solo null cuando no hay horarios), elimina las anotaciones internas del contexto del resumen y limita su longitud. Los reintentos reutilizan únicamente etapas anteriores al fallo, terminadas y con solicitudes idénticas —incluidos modelo, opciones, texto y esquema—; se archiva la ejecución de origen. La etapa fallida se vuelve a consultar y se mantienen las validaciones. La ejecución real v24 publicó los seis campos de referencia correctos sin alterar PDF ni OCR.

v25 retira del contexto del resumen los encabezados de fecha/número y las líneas de contacto, preserva el cuerpo, las notas y la firma, e indica conservar tanto la elaboración de informes como el levantamiento de información. Pasan 92 pruebas con 652 aserciones, incluidas recuperación de etapas, rechazo de reutilización tras cambios y regeneración de etapas inválidas. La evaluación final queda en `.tools/delegacion-imantag-metadatos-v25-verificacion.json` al terminar.

## Movimiento institucional y número original en el código (v21)

La decisión de IA identifica primero `emisor_tipo` y `destinatario_tipo` (`gad_imantag`, `externo` o null). La institución local es exclusivamente el GAD Parroquial Rural de Imantag; prefecturas, GAD provinciales y municipios son actores externos. La IA devuelve también el movimiento y se rechazan respuestas que contradigan sus propios roles; el servidor no sustituye un movimiento incorrecto por un valor de referencia. Se retiraron los roles candidatos del primer modelo del texto de decisión para evitar propagar su confusión entre emisor y destinatario.

`clasificacion:encolar UUID --solo-movimiento` consulta a la IA únicamente esa decisión y conserva los otros metadatos automáticos. La solicitud archiva la predicción y diagnóstico de origen; la ejecución registra `alcance=solo_movimiento` y mantiene las correcciones humanas separadas.

El código admite el número original antes de la secuencia anual: `GADIM-AAAA-MMDD-COM-COMISION-NUMERO-SECUENCIA`. Se quitan etiquetas como `N°` o `No.` y se normalizan separadores para el identificador, conservando completo el valor original del JSON. Si no hay número, el segmento se omite. La ampliación del formato de un identificador previo conserva su secuencia cuando fecha, comunidad y comisión coinciden. Las invitaciones conservan su formato anterior. Los códigos previos no se reescriben masivamente; se actualizan al clasificar o guardar una revisión. La migración 000009 amplía el campo a 512 caracteres sin truncar ni renumerar registros.

## Recuperación de clasificación truncada (v20)

Las cargas 76–79 de `Ambiente-enviado.pdf` completaron el procesamiento del PDF y fallaron en la decisión de IA. Al no encontrar peticiones con «solicitamos», v19 dejaba `evidencia` como texto libre. Qwen 3.5 de 4B copiaba el documento hasta consumir los 300 tokens de salida y cerraba con `done_reason=length`.

v20 divide la transcripción en fragmentos literales de hasta 400 caracteres, sin filtrar por el verbo de solicitud. La decisión devuelve solo `evidencia_id`, `comision` y `tipo_movimiento`; el identificador debe pertenecer al catálogo enviado o ser null. Se conserva la respuesta original, el catálogo y la cita resuelta en la etapa de decisión. El JSON público de metadatos mantiene sus campos anteriores.

Los fallos registran fase y causa (tokens, tiempo, conexión, HTTP, JSON o datos inválidos), preservando las respuestas de cada etapa. El listado presenta «Error en clasificación», el detalle del fallo y «Reintentar clasificación» cuando el PDF y el OCR ya están completos. El reintento usa la ruta existente y vuelve al listado; no repite OCR ni elimina ejecuciones o correcciones humanas. «Revisar» sigue sujeto a la finalización de ambos procesos. Los modelos, presupuestos de tiempo y tratamiento específico de invitaciones permanecen iguales.

Validación automatizada: fixture del taller ambiental, salida truncada, identificador inexistente, JSON inválido, timeout, publicación del identificador/cita y recuperación sin alterar PDF/transcripción. Los ensayos reales y su comprobación de publicación quedan en `.tools/ambiente-v20-verificacion.json` cuando termina la ejecución.

Validación real: la nueva ejecución de la carga 79 completó en 377592 ms, con 28 tokens de salida en la decisión y `done_reason=stop`. El listado habilitó Revisar y el formulario mostró Ambiente; se comprobó que PDF, extracciones y referencias humanas no cambiaron. Pasaron 86 pruebas con 610 aserciones. Esto valida la eliminación del bloqueo, no la exactitud de todos los metadatos: la IA aún confundió emisor/movimiento, generó un número ausente y seleccionó como evidencia el fragmento de fecha. Esos resultados se conservaron sin correcciones manuales para su evaluación posterior.

## Verificación del trabajador y préstamos (v16)

### Datos temporales generados por IA (v19)

Las pruebas v17/v18 mostraron que el modelo podía extraer un horario y omitirlo al redactar. v19 separa dos consultas locales: extracción de `fecha_actividad`, `hora_inicio_actividad` y `hora_ingreso_preparacion`; y redacción del contenido del resumen. Los valores temporales admiten `null` y se validan como fecha ISO y hora HH:MM. El sistema agrega únicamente etiquetas a los valores devueltos por el modelo y los incorpora al resumen; no toma valores de la referencia humana ni introduce una fecha alternativa. Se conservan ambas respuestas originales en las etapas de la ejecución. La IA decide qué fecha y qué hora corresponden a cada concepto; la selección de pasajes no asigna esos valores.

Las pruebas de composición comprueban el caso de una actividad con ingreso anterior y el caso de valores temporales desconocidos, que no deben completarse artificialmente.

### Cobertura temporal del resumen (v17)

El modelo de resumen devuelve `detalle_temporal` y `resumen`. El primer campo debe expresar la fecha de la actividad, su hora de inicio y el horario de ingreso o preparación, si constan. El servidor une ambos textos generados por IA en el campo público `resumen`; no inserta fechas ni horarios de referencia. La respuesta original de esta etapa queda en `ejecuciones_clasificacion.respuesta.etapas` para contrastarla con el JSON publicado. La evidencia temporal se copia literalmente de la transcripción, sin transformar la fecha de redacción en fecha del evento.

Las cargas 73–75 todavía fueron clasificadas con v15 por un trabajador iniciado antes de actualizar el código. Una prueba aislada del servicio no valida la versión usada por la cola. Se debe comprobar `ejecuciones_clasificacion.version_prompt` en una ejecución real, no solo la constante del archivo.

Después de cambiar el clasificador, ejecutar `scripts/php.cmd laravel/artisan queue:restart`, esperar que termine el trabajador y volver a iniciar `scripts/cola-documentos.cmd`. El reinicio es ordenado y no interrumpe una tarea en curso. Este comando de arranque no tiene supervisor: hay que iniciarlo otra vez tras la salida.

Presupuesto actual: clasificación HTTP 540 s, trabajo 570 s y reserva de cola 720 s. La reserva debe superar el tiempo del trabajo en más de 60 s para pasar la comprobación de arranque. El valor local de `.env` prevalece sobre el predeterminado de configuración.

v16 incorpora préstamos de instalaciones y equipos en Bienes, identifica emisores que se presentan mediante «quienes conformamos…» y conserva listas, horarios y compromisos como evidencia del resumen. La decisión utiliza el modelo de 4B y el resumen el modelo pequeño para evitar agotar el tiempo. El resumen todavía requiere evaluación humana de su cobertura; no se considera equivalente a la referencia por coincidir solo la comisión.

## Referencia y diagnóstico

La referencia vigente del operador asigna **Bienes** a este oficio circular, por la solicitud concreta de un regalo o aporte material. La asignación anterior a Ambiente fue corregida por el propio operador. Las comparaciones que contaban Ambiente como acierto quedan invalidadas; se conservan únicamente como historial de pruebas.

El operador confirmó el criterio general: cuando la invitación también gestiona un aporte material, esa petición justifica Bienes. No se asigna la comisión solo por el tema del evento. La maquinaria solicitada específicamente para vías mantiene Vialidad.

La entrada archivada del OCR ya contiene el tipo del documento, su identificador y la petición de apoyo material. Las omisiones del número y del apoyo, la confusión de emisor/destinatario y la invención de palabras en el resumen corresponden a la clasificación generativa. No se cambió el OCR ni el original.

## Ajustes

- Instrucciones para distinguir una solicitud concreta de aportes materiales del tema social, sanitario o ambiental de una actividad.
- Normalización solicitada al modelo: «Oficio circular» corresponde al tipo principal «Oficio».
- Pistas literales del encabezado para ayudar a copiar el identificador completo, incluidas letras y guiones. No se reemplaza la respuesta del modelo con estas pistas.
- Resumen centrado en emisor, destinatario, acción y apoyo solicitado. Debe omitir pasajes OCR dudosos antes que inventar interpretaciones.
- Emisor y destinatario se identifican por función en el documento; datos ausentes son null y no «No especificado».
- Cada intento conserva instrucciones, respuesta original y versión. No se insertan los valores de referencia en la salida de la IA.

## Comparación

Se comparan exactamente seis campos: comisión, movimiento, fecha documental, comunidad, tipo y número. El resumen requiere comparación semántica con revisión humana; no se puntúa por igualdad literal. Los campos no proporcionados en la referencia no se incluyen en el denominador.

Gemma 3 de 1B, versión v2: tres coincidencias de seis. Versión v3 con instrucciones reforzadas: tres de seis; el número siguió ausente, el tipo no se normalizó y la comisión continuó incorrecta. El resumen también mantuvo una frase inventada. Por tanto, las instrucciones por sí solas no resolvieron este caso.

La alternativa `qwen3.5:4b`, ya instalada, agotó 360 segundos sin respuesta. No se adoptó para esta configuración.

Los resultados v5–v8 se obtuvieron antes de la corrección de la referencia. La coincidencia de v6 con Ambiente ya no es un acierto: frente a Bienes coincide en cinco de seis campos. Se conserva el progreso en número, tipo, fecha, movimiento y comunidad.

La versión v9, usando Qwen 2.5 de 1,5B y la referencia corregida, coincide en los seis campos exactos (antes: tres de seis). Genera Bienes, Enviado, 2026-10-12, comunidad null, Oficio y GADPRI-015-2026. El ensayo tardó 190 segundos con ambas consultas. El resumen recuperó el regalo solicitado y dejó de inventar el pasaje de la niñera, pero su construcción gramatical todavía es ambigua y omite matices de la referencia. No se considera validado semánticamente.

La regresión vial detectó que v9 asignaba incorrectamente Bienes y Enviado a una comunidad que solicita maquinaria para vías. No se adoptó esa versión como resultado final. En v10, separar la decisión semántica corrigió Vialidad, pero no el movimiento. En v11, con movimiento restringido solo ante evidencia de roles en encabezado y firma, la regresión real devuelve Vialidad y Recibido. Tardó 150 segundos. El oficio de Bienes se comprueba también con v11 antes de cerrar el ajuste.

La comparación privada se encuentra en `.tools/caso-platos-comparacion-bienes-v9.json` y la ejecución completa en `.tools/caso-platos-qwen15b-v9.json`. El informe incluye la huella SHA-256 de la referencia utilizada, para distinguirla de la versión invalidada.

Las variantes v11–v13 evidenciaron que Qwen 2.5 de 1,5B no es estable para decidir comisión: aun citando correctamente la petición material, eligió Vialidad o Ambiente. Gemma 3 de 1B eligió Sociocultura. Esas variantes no se dan por válidas para la clasificación semántica.

Se aisló la consulta de decisión para comparar modelos sin repetir la extracción. Qwen 3.5 de 4B devolvió Bienes/Enviado con la cita del regalo (109 segundos) y Vialidad/Recibido con la cita de maquinaria destinada a una vía (114 segundos). La clasificación se enfoca en peticiones literales seleccionadas del documento y los roles contrastados contra encabezado/firma; las citas y todas las respuestas se archivan.

En v15 se usa el modelo de 1,5B para extracción y el de 4B para decisión y resumen. Se validó el flujo completo con esa composición: seis coincidencias de seis campos exactos, incluida Bienes, en 377,839 segundos (6 minutos y 18 segundos). El resumen identifica correctamente al GAD como emisor, al coronel como destinatario y la solicitud del regalo; ya no incluye el pasaje inventado de la niñera. Se presenta al operador para aprobación semántica, sin asignarle una puntuación por igualdad literal.

Los modelos no se mantienen simultáneamente en memoria; el uso del modelo de 4B observado fue de unos 3,4 GB. El tiempo observado es alto para uso interactivo: se conserva el procesamiento en cola y se requiere evaluar más documentos antes de afirmar una precisión o latencia general. La prueba vial aislada también devuelve Vialidad/Recibido con el modelo de 4B. Ambos casos se han utilizado para ajustar y comprobar regresiones, no como conjunto independiente.

Resultado final: `.tools/caso-platos-json-ia-final.json` (diez metadatos), `.tools/caso-platos-final-v15.json` (solicitudes y respuestas de las tres etapas) y `.tools/caso-platos-comparacion-final-v15.json` (comparación con la referencia corregida). El ensayo es independiente del registro de producción: no reemplaza por sí solo el JSON antiguo de la pantalla. Para actualizarlo, reiniciar el trabajador y encolar otra clasificación del documento.

## Evidencia y límites

El esquema por documento restringe comunidades a nombres realmente presentes en la transcripción, tolerando acentos y espacios. Imantag no se convierte en comunidad salvo mención explícita como tal; Casco Parroquial sí se admite cuando aparece. La selección entre varias candidatas sigue dependiendo del contexto y del modelo. Este filtro conservador puede dejar null cuando el OCR deteriora un nombre; no se inventa una localidad para llenar el campo.

Si hay un encabezado numerado inequívoco, el esquema fija el número literal y el tipo principal normalizado. Así «Oficio circular» corresponde a «Oficio». Esta parte es extracción y normalización por reglas, no una decisión semántica independiente de la IA. El modelo produce su JSON dentro de ese esquema y Laravel vuelve a comprobar las restricciones.

Las peticiones explícitas de apoyo se repiten como citas literales al final de la entrada para darles relevancia en el resumen. No se sustituye el resumen con el de referencia. La comisión y el resumen siguen siendo decisiones generativas y necesitan evaluación.

En las versiones v8 y v9 se agregó una segunda consulta acotada para el resumen de peticiones de apoyo. Desde v10 la secuencia vigente es extracción, decisión semántica y, cuando hay apoyo solicitado, resumen. El JSON final compone resultados generados por el modelo. Las respuestas crudas y solicitudes se conservan en `etapas`; no debe confundirse el objeto compuesto con una única respuesta cruda del modelo. Si una etapa falla, se conservan las respuestas disponibles y no se publica una predicción parcial.

Desde v10, comisión y movimiento se revisan en una consulta especializada para todos los documentos; el resumen adicional se genera cuando hay peticiones de apoyo. En v15 son dos o tres consultas secuenciales con un presupuesto global de 420 segundos. La comisión continúa siendo una decisión generativa. El movimiento solo se restringe por reglas si el destinatario aparece literalmente en el encabezado y el emisor en la firma o declaración «A nombre de…», y exactamente uno representa al GAD Imantag. Un membrete aislado no basta. Si no existe esa evidencia, el modelo decide sin esa restricción.

Los roles se anclan al texto cuando hay evidencia inequívoca: institución declarada en «A nombre de… reciba» y bloque de destinatario anterior a «Presente». Si no aparecen esas estructuras, el modelo debe identificarlos por contexto. El resumen usa además estos roles para no invertir quién invita y quién recibe.

Las pruebas de este documento son de ajuste; no constituyen validación independiente ni una tasa de exactitud general.

Los artefactos con la transcripción, referencia y respuestas se conservan de forma privada en `.tools/caso-platos-*`. El resultado original de la base y sus revisiones se conservan.

## Aplicación

Los dos modelos están instalados; no hubo descargas. Reiniciar el trabajador de `scripts/cola-documentos.cmd` para cargar la versión nueva. El presupuesto HTTP global es 420 segundos; el trabajo admite 450 y la reserva de cola 600, sin cambios en el motor OCR. Se actualizó el valor local DOCUMENTOS_RETRY_AFTER para evitar reintentos prematuros.

Para solicitar otra ejecución de un documento existente sin volver a subirlo:

```powershell
.\scripts\php.cmd .\laravel\artisan clasificacion:encolar UUID_DEL_DOCUMENTO
```

El UUID figura en el historial de documentos. El comando conserva las ejecuciones anteriores y las correcciones humanas. Si existe una referencia humana guardada, seguirá teniendo prioridad en el formulario; el botón de JSON original muestra la nueva predicción automática.

Para el oficio de este ensayo:

```powershell
.\scripts\php.cmd .\laravel\artisan clasificacion:encolar ffcdcb36-73a5-485e-8bba-3aaf1a67f398
```

Verificación automática: 77 pruebas PHP y 466 aserciones correctas. Incluyen roles de emisor/destinatario, restricciones del encabezado y comunidades, conservación de respuestas por etapa, selección/liberación de modelos y rechazo de resúmenes incompletos. Estas pruebas de integración no miden la calidad semántica del modelo.
