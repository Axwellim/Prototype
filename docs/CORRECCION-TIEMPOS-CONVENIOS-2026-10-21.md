# Convenios y presupuesto de clasificación — v50

La ejecución fallida del documento 106 agotó 539277 ms: extracción inicial 137436 ms, revisión de carta 287609 ms y reparación 114212 ms. Ollama tenía el modelo en GPU. La revisión se activó por menciones a proyecto/seguimiento dentro de un convenio de cinco páginas y falló al exigir evidencia de remitente donde el documento identifica partes comparecientes.

## Cambio

Un título principal «CONVENIO», con o sin marcador de página, activa un flujo específico de una sola consulta al modelo de decisión. No ejecuta la extracción preliminar ni la revisión de remitente/destinatario de una carta. Un oficio que menciona o adjunta un convenio conserva su ruta de oficio. Las señales de seguimiento de proyectos requieren ahora correspondencia formal o un encabezado numerado reconocido.

El esquema de convenio fija el tipo sustentado por el título y solo admite número si el propio encabezado lo identifica: decretos, cédulas, fechas y teléfonos no son su número. Sin acto unilateral de envío/recepción, movimiento, remitente y destinatario quedan null; las partes y representantes se describen en el resumen. La fecha es la suscripción del cierre. Cuando hay una fórmula explícita de firma con fecha escrita, se normaliza desde ese texto, incluidos años como «dos mil veinte y seis»; no se usa el año actual ni un valor de referencia.

En cartas, una reparación solo se inicia si queda al menos el mayor de 60 segundos o dos veces la duración de la revisión anterior. Es una reserva conservadora para repetir la consulta y completar las etapas restantes, no una garantía de tiempo. Si no alcanza, se conserva el fallo de validación y se termina sin iniciar una consulta inviable. El diagnóstico también conserva la causa previa cuando falla la petición de reparación.

El flujo anterior de decisión deriva el movimiento de roles institucionales identificados cuando estos lo determinan y verifica su compatibilidad con la evidencia literal. La respuesta original permanece intacta. Esto alinea ambos flujos y evita otro error registrado por predicciones redundantes de movimiento.

No se aumentaron el límite global de 540 segundos ni los límites de la cola; no se repite OCR ni se alteran documentos originales o revisiones humanas.

## Validación

Suite Laravel: 120 pruebas, 828 aserciones. Cubre convenio con menciones a reunión/proyecto, oficio que adjunta un convenio, exclusión de números legales, fecha de firma en palabras, una sola consulta, reserva de tiempo para reparación y conservación del error previo ante un timeout.

La prueba real del documento 106 está en `.tools/convenio-106-v50-verificacion.json`; el fallo anterior se conserva en `.tools/fallo-106-v49.json`. Terminó sin error en 302948 ms mediante una sola consulta: Convenio, Económico-Productiva, fecha 2026-04-25, número y campos direccionales null. El trabajador se inició con v50 y se encoló el reintento normal del documento, conservando su historial.

El reintento en la aplicación quedó `completado`, sin error, con versión v50 y una sola consulta `convenio` a `qwen3.5:4b`: 291246 ms de consulta, 291317 ms de procesamiento. El trabajador registró DONE y permanece activo.
