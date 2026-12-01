# Espera de digitalización y clasificación

## Hallazgos

Se revisaron los registros reales del lote del 8 de noviembre de 2026, sin repetir su OCR ni alterar los originales. El trabajador era único y consumía una cola FIFO (`ocr`) compartida por digitalización y clasificación. Una clasificación se añadía al final después de digitalizar, detrás de otras cargas pendientes.

| Registro | Páginas | Espera antes de digitalizar | Digitalización (procesador) | Clasificación efectiva | Espera aproximada de clasificación |
|---|---:|---:|---:|---:|---:|
| 54 | 2 | 1 s | 53,19 s | 4,46 s | 158 s |
| 55 | 6 | 29 s | 132,70 s | 4,43 s | 222 s |
| 56 | 1 | 145 s | 25,08 s | 1,96 s | 201 s |
| 57 | 9 | 159 s | 191,52 s | Falló antes de consultar Gemini | No aplicable |

La espera OCR se calcula entre creación e inicio. La espera aproximada de clasificación es el intervalo entre creación y cierre de ejecución menos su duración efectiva. Incluye planificación y pequeñas diferencias de registro. No es un benchmark independiente ni una medición de precisión OCR.

El OCR procesa las páginas secuencialmente y realiza relecturas condicionadas por orientación, cobertura, encabezados y otras regiones. Por ello, cantidad de páginas y dificultad de imagen influyen en su tiempo. En este lote, la clasificación correcta tardó entre 1,96 y 4,46 segundos; no hay evidencia de que Gemini tardase los minutos que el usuario observaba en espera. Estos datos no permiten atribuir toda variación del OCR a la carga de la máquina.

## Correcciones

- Se retiró el bloqueo añadido por detectar encabezados de convenio y oficio. El registro institucional continúa siendo **Oficio** en todos los casos; no se exige dividir la carga por esos encabezados.
- Si el esquema establece comparecientes sin envío unilateral (`remitente` y `destinatario` nulos), los bloques de destinatarios de páginas adjuntas no eliminan esa restricción ni disparan el control de destinatario colectivo. Una circular con destinatarios múltiples conserva su control previo.
- Las nuevas clasificaciones se encolan en `clasificacion`, con prioridad sobre `ocr`. El mismo comando `scripts/cola-documentos.cmd` consume ambas colas en ese orden. El OCR en curso termina antes de atender otra tarea; no se interrumpe ni se repite.
- Al iniciar el trabajador se adaptan las clasificaciones antiguas todavía pendientes en `ocr`, identificadas por su clase exacta. No se cambian tareas reservadas, contenidos, intentos, fechas ni las otras clases de tarea.
- Se conserva un solo trabajador documental con exclusión PostgreSQL. No se ha aumentado el paralelismo ni reducido las verificaciones OCR; esta corrección reduce espera de metadatos detrás de otras digitalizaciones, sin prometer mayor velocidad de reconocimiento por página.

## Verificación

Pruebas de clasificación en nube: 23 satisfactorias, incluidas carga compuesta registrada como Oficio, esquema nulo conservado y circular colectiva. Se añadieron pruebas de prioridad real al reservar tareas y compatibilidad de tareas anteriores. La prueba de trabajador interrumpido usa el límite configurado, en lugar de asumir que diez minutos implican interrupción tras la ampliación previa del presupuesto.

Suite Laravel completa: **178 pruebas y 1185 aserciones satisfactorias**, con base de pruebas SQLite en memoria. El trabajador real se reinició después de comprobar la cola vacía y quedó atendiendo `clasificacion,ocr`. El registro 57 se volvió a clasificar conservando su OCR; el registro 51 ya no estaba disponible para reintentar y se omitió.
