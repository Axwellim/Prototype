# Fase 2: protocolo y conjunto de evaluación OCR

Actualización: 7 de noviembre de 2026. Estado: protocolo y herramientas preparados;
evaluación independiente con documentos institucionales pendiente. El usuario confirmó
que todavía no dispone de documentos nuevos. No se reutilizan los documentos de ajuste
para presentar resultados de una prueba independiente.

## Qué se evaluará

Se comprobará la fidelidad del texto por página frente a una transcripción humana del
original, manteniendo los mismos documentos y zonas al comparar resultados. Se pueden
evaluar transcripciones de Tesseract, de variantes de preprocesamiento o del flujo principal, siempre que su
alcance sea equivalente. El OCR principal puede excluir membretes o pies que las lecturas
básicas conservan: no se comparan esos resultados como si abarcaran exactamente lo mismo.

Este bloque mide CER/WER y cobertura de ejecución. Los tiempos, versiones y configuración
se conservan en los informes de reconocimiento de cada experimento; esta herramienta no
vuelve a ejecutar OCR ni mide RAM o rendimiento. Esas mediciones necesitan un ensayo aparte
con condiciones y hardware registrados. Tampoco evalúa metadatos, comisiones o resúmenes.
La regla de tipo Oficio y la fecha de subida como respaldo no se contabilizan como aciertos
de extracción automática.

## Separación de documentos

- **Referencia:** ejemplos reservados para orientar o documentar el trabajo posterior.
- **Ajuste:** documentos usados para modificar reglas, filtros, modelos o instrucciones.
- **Prueba:** documentos no usados en ajustes, reservados para evaluación final.

Todas las páginas de un documento y las capturas o versiones de una misma pieza pertenecen
a un grupo y una sola partición. Los archivos idénticos se detectan mediante SHA-256;
las fotografías distintas del mismo documento y los duplicados cercanos deben identificarse
manualmente con el mismo grupo. La herramienta no detecta por sí sola duplicados semánticos.
Un documento declarado como usado en ajustes no puede entrar en prueba independiente.
Si un caso de prueba se usa para corregir el sistema, debe trasladarse a ajuste y renovarse
la prueba final; no basta con repetir la evaluación sobre el caso corregido.

No se impone una cantidad de documentos ni un porcentaje de aceptación sin acordar el
muestreo. Se procurará variedad de PDF digitales, escaneos, fotografías, sellos, firmas,
iluminación y diseños. Una muestra pequeña se informa como exploratoria y no representa
automáticamente al archivo institucional.

## Referencia humana

Cada página necesita una transcripción cotejada con el original, responsable y fecha con
zona horaria. Copiar OCR o una respuesta de IA solo produce un borrador. Deben comprobarse
especialmente números, fechas y nombres; no se completan palabras ilegibles por su contexto.
Si no puede establecerse una transcripción fiable, el caso se reserva para análisis cualitativo
y no se incorpora al cálculo cuantitativo hasta acordar un tratamiento reproducible.

La declaración `revisada_por` registra al responsable; no certifica técnicamente que una
persona haya realizado el cotejo. Cuando sea posible, una segunda persona verificará las
referencias antes de cerrar el conjunto. Las etiquetas `institucional` y `sintetica` identifican
su naturaleza; el informe advierte si incluye muestras sintéticas.

Las referencias se guardan como texto UTF-8 por página, separadas de las hipótesis de los
motores. Se conserva puntuación, mayúsculas, tildes y números. La política existente
`nfc-espacios-v1` normaliza Unicode NFC y espacios únicamente durante el cálculo. El orden
de lectura y la disposición visual requieren una revisión adicional; CER/WER no los describen
por completo.

Si el archivo incluye una marca BOM de UTF-8, se interpreta como parte de la codificación,
no como un carácter reconocido. La huella SHA-256 sigue comprobando los bytes originales.

## Preparar un conjunto privado

Desde la raíz:

```powershell
.\.venv\Scripts\python.exe procesamiento/evaluar_conjunto.py iniciar .tools/evaluacion-ocr/manifiesto.json
```

Se crea un manifiesto vacío, no documentos ni referencias ficticias. Los originales PDF,
PNG o JPEG, referencias e hipótesis se colocan dentro de esa carpeta, con rutas relativas.
No se utilizan rutas absolutas o que salgan de la raíz del conjunto. El manifiesto admite
hasta 1.000 páginas; cada original hasta 40 MiB y cada texto hasta 10.000 caracteres.
No se trunca contenido para poder evaluarlo.

Cada entrada de `casos` contiene:

| Campo | Información que debe registrarse |
| --- | --- |
| documento, grupo, pagina | Identidad documental, agrupación de versiones y página real. |
| particion | referencia, ajuste o prueba. |
| usado_en_ajustes | true si se utilizó para ajustar el sistema. |
| naturaleza | institucional o sintetica. |
| alcance | pagina_completa o contenido_principal, común a la referencia y a las hipótesis. |
| original | Objeto con ruta relativa y sha256 del archivo de origen. |
| referencia | Objeto con ruta relativa y sha256 de la transcripción humana. |
| revisada_por, revisada_at | Responsable e instante ISO 8601 con zona horaria. |
| hipotesis | De uno a tres resultados nombrados; cada uno contiene archivo con ruta/sha256 o error. |

Por ejemplo, una hipótesis correcta en estructura es
`"tesseract": {"archivo": {"ruta": "textos/pagina-1-tesseract.txt", "sha256": "HUELLA_REAL_DE_64_CARACTERES"}}`.
Un fallo se registra como `"preprocesado": {"error": "Tiempo excedido"}`, sin añadir un texto
inventado ni eliminar ese motor del caso. Los marcadores del ejemplo se reemplazan por
datos reales antes de validar; no constituyen una referencia utilizable.

La huella de un archivo puede obtenerse en PowerShell:

```powershell
(Get-FileHash -LiteralPath '.tools/evaluacion-ocr/referencias/pagina-1.txt' -Algorithm SHA256).Hash.ToLower()
```

Se registran por separado las hipótesis guardadas de cada procedimiento. La herramienta
no garantiza que una etiqueta corresponda a un motor ejecutado: deben conservarse también
los informes de reconocimiento y sus versiones/configuración como evidencia del experimento.

## Validar y calcular

```powershell
.\.venv\Scripts\python.exe procesamiento/evaluar_conjunto.py validar .tools/evaluacion-ocr/manifiesto.json
.\.venv\Scripts\python.exe procesamiento/evaluar_conjunto.py evaluar .tools/evaluacion-ocr/manifiesto.json --particion prueba --salida .tools/evaluacion-ocr/informe-prueba-01.json
```

La validación comprueba archivos, hashes, formatos originales, número de página, referencias
no vacías y separación de particiones. Un conjunto vacío puede validarse como plantilla,
pero no produce métricas. Los informes existentes no se sobrescriben.

El cálculo usa jiwer y conserva sustituciones, eliminaciones, inserciones y unidades de
referencia. La agregación micro suma esos conteos antes de dividir; no promedia porcentajes
de páginas de longitudes distintas. CER y WER son tasas de error, pueden superar 100 % y no
se convierten en precisión ni se confunden con confianza del motor.

Todos los casos deben declarar los mismos resultados, incluidos los que fallaron. Para
comparar agregados se utilizan únicamente las mismas páginas con todos los resultados
disponibles. El informe identifica las páginas excluidas y los fallos por resultado, y conserva
las métricas individuales disponibles. Si todos fallan, las tasas agregadas son null, no cero.
Estos agregados describen la cohorte comparable, no el rendimiento integral del conjunto;
deben publicarse junto con su cobertura y los fallos, sin ocultarlos.

## Entregables y límite actual

Quedan implementados el contrato `evaluacion-ocr-v1`, el validador de evidencias y particiones,
el cálculo reproducible por página y agregado, y la herramienta de línea de comandos. Se creó
una plantilla privada vacía en `.tools/evaluacion-ocr/manifiesto.json`.

Se verificaron 22 pruebas del conjunto y de las métricas existentes, con datos sintéticos:
ponderación, fallos parciales, referencias modificadas, duplicados, particiones, límites,
integridad de originales y protección de informes. No se modifican rutas de la aplicación,
bases de datos, permisos, metadatos ni documentos archivados.

La evaluación institucional continúa pendiente de reunir documentos nuevos y transcripciones
humanas verificadas. Preparar estas herramientas no demuestra todavía una mejora del OCR.
