# Correcciones que mejoran las próximas lecturas

Las referencias proporcionadas por el usuario se utilizan para comprobar cambios en el algoritmo. No se pasan a Tesseract ni se utilizan para completar documentos automáticamente. La aplicación no memoriza nombres, identificadores o textos de estos ejemplos.

La lectura local ahora contrasta las pasadas de OCR:

- Recupera viñetas de visto por su forma y posición, y números de listas mediante una lectura del bloque que los contiene. No inventa números para completar una secuencia.
- Contrasta fechas e identificadores con dos escalas de un recorte del original. Un desacuerdo deja un aviso; no se elige una cifra por parecer más probable.
- Comprueba el asunto como bloque impreso y conserva palabras válidas que se reconocieron en la primera pasada frente a deformaciones introducidas por filtros posteriores. El diccionario sirve para contrastar palabras ya observadas, no para generar otras nuevas.
- Separa membretes y pies gráficos mediante posición, distancia al contenido y señales de contacto o período administrativo. Conserva notas, anexos y contactos del firmante.
- Señala nombres de firmantes que no pueden confirmarse bajo una rúbrica. No los completa usando nombres conocidos de otros documentos.

Una duda aislada en una fecha, identificador o firma impide presentar el texto como comprobado, pero no provoca por sí sola una consulta ni el envío de imágenes a Gemini. Tampoco vuelve obligatoria la revisión manual cuando está activada la revisión automática.

## Páginas con tablas

En fotografías y páginas que requieren OCR, el procesador busca rejillas de filas y columnas en los píxeles. Una tabla detectada requiere lectura visual de esa página, aunque haya pocas palabras desconocidas: corregir palabras sueltas no recupera las relaciones entre celdas ni los horarios omitidos. Las otras páginas mantienen su propio criterio; una tabla no obliga a enviar todas las páginas del documento.

La solicitud visual pide conservar encabezados, filas, celdas vacías, horarios y responsables en una tabla Markdown dentro de la transcripción. El panel de lectura muestra esas tablas con filas y columnas, permite volver al texto sin formato y conserva el desplazamiento sincronizado con el original. Las tablas se construyen con nodos de texto, sin interpretar HTML procedente del documento o de la IA.

Los separadores de una tabla Markdown válida no cuentan como ruido OCR en la validación. Las respuestas incompletas siguen rechazándose; ahora se conserva su contenido y un diagnóstico de los campos inválidos para investigar el fallo sin repetir a ciegas consultas a Gemini. No hay reintentos automáticos en bucle. Las tablas sin bordes visibles o las rejillas muy deterioradas pueden escapar al detector y requieren nuevos casos de prueba.

El vocabulario institucional confirmado se mantiene en `laravel/resources/lexico/terminos-institucionales.txt`. Se añadió «perifoneo», término confirmado por el usuario, para reducir falsas alarmas. Las reglas y ese vocabulario permanecen aunque se eliminen documentos. No se modificaron los pesos de Tesseract ni se activó aprendizaje automático a partir de respuestas sin validar.

## Repetir la comparación con originales

### Controles locales de integridad y contexto

La primera comprobación contrasta zonas concretas con los píxeles. Si el asunto acaba en una preposición o un artículo antes del saludo, se relee esa región dos veces. Solo se añade un final cuando ambas lecturas coinciden y conservan todas las palabras ya reconocidas; no se usa la referencia humana para rellenarlo.

La segunda comprobación local revisa el texto resultante: vocabulario, tildes incluso con mayúscula inicial, confusiones contextuales acotadas como «de log componentes», bloques cortados antes del saludo o la despedida y ruido concentrado en una línea. Un error puntual permite enviar únicamente fragmentos; la evidencia de contenido perdido o un bloque muy deteriorado requiere la imagen de esa página. Una mezcla sospechosa de letras y dígitos en el código se advierte sin adivinar su valor ni consumir por sí sola una consulta visual.

La respuesta de Gemini pasa otra vez por estos controles locales antes de aplicarse. Los bloques todavía incompletos no se consideran utilizables. Esto no introduce una segunda consulta automática ni bucles: continúa el límite de una solicitud automática por documento, agrupando sus páginas y fragmentos afectados. Estas comprobaciones detectan indicios; no certifican la exactitud semántica de todo el documento.

El contraste de identificadores usa las posiciones de la lectura recuperada, no exclusivamente las de la primera pasada: así también comprueba códigos omitidos inicialmente y recuperados con iluminación. Para confirmar un cambio exige coincidencia entre dos escalas y una copia con iluminación corregida. Si hay códigos ópticos distintos, se marca esa página para contraste visual; no se resuelve por semejanza con códigos anteriores.

Los rótulos aislados de ciudad y «MUNICIPIO» anteriores al identificador formal se excluyen del texto principal, tanto en OCR local como al recibir una lectura en la nube. La limpieza conserva el texto anterior y no elimina la ciudad de emisión, la fecha, una denominación institucional completa ni las menciones del municipio dentro del cuerpo.

También se reconoce el bloque inicial separado de «GAD Parroquial», localidad y lema entre guiones antes del oficio. Para excluir una banda final se exige la combinación de período administrativo, correo, web y teléfonos generales, no un correo aislado. Los datos expresos del firmante y los contactos solicitados en el cuerpo permanecen. Las instrucciones visuales de la nube distinguen esos bloques decorativos del contenido documental, y un filtro local vuelve a comprobar su respuesta; ambas lecturas se conservan en el historial. La validación de cifras descuenta esos pies identificados para no confundir su exclusión con números perdidos del cuerpo.

La exclusión de pies deteriorados combina posición inferior, separación del cuerpo, confianza baja, cifras y geometría. No depende exclusivamente de reconocer `www`, `@` o un período administrativo, que también pueden quedar destruidos por el OCR. Protege párrafos completos, notas, anexos y contactos del firmante; la versión completa anterior se conserva.

El detector de asuntos también delimita el bloque mediante líneas vacías y admite «De nuestra consideración», incluso cuando el saludo se perdió. Horas con cinco o más cifras seguidas de am/pm, residuos en la misma línea que «Atentamente» y correos sin arroba con un proveedor reconocible requieren contraste visual. No se deduce una hora, un contacto ni una fórmula de despedida a partir de esos residuos. Las confusiones contextuales cortas, como «con tas instituciones», se señalan para revisión puntual. Una despedida en un párrafo anterior no cuenta como ruido de la firma.

Si una página presenta daño grave en la lectura local y su mejora visual también resulta inutilizable, la carga queda en estado «Ilegible: nueva captura». Se bloquean clasificación y guardado; el historial ofrece cargar otra fotografía o una copia más clara. El original, las lecturas y el diagnóstico se conservan. La opción «Nueva captura» sustituye la fuente del mismo registro y conserva su identificador. El archivo anterior y sus resultados quedan respaldados; las lecturas sustituidas no se aplican a la nueva captura. Solo se permite este reemplazo en cargas ilegibles, sin archivo definitivo ni revisiones activas. «Retirar de la cola» cancela la carga ilegible, conserva sus archivos y la excluye del historial de cargas y del total de pendientes, sin enviarla a la papelera. Una indisponibilidad de Gemini, un error de cuota o una respuesta defectuosa cuando el texto local sigue siendo legible no justifican por sí solos pedir otra foto. La etiqueta significa que el sistema no obtuvo una lectura fiable, no que haya demostrado que el original sea físicamente imposible de leer.

Las cartas sin número también tienen una relectura acotada del encabezado cuando no se reconoció su fecha: se busca evidencia óptica antes del saludo, sin tomar fechas del evento como emisión. La fecha ausente genera una observación y no una fecha inventada ni, por sí sola, una consulta visual. Los tratamientos aislados con letras iniciales omitidas, palabras comunes truncadas dentro de cargos en mayúsculas y un cierre reducido a fragmentos muy cortos se comprueban por separado del cuerpo. Los nombres propios y siglas no se completan por diccionario. La ruta visual se reserva para bloques incompletos; un tratamiento dañado aislado en minúsculas puede revisarse como fragmento textual.

El evaluador es local y no llama a Gemini. Necesita un manifiesto privado con los originales disponibles, sus referencias y la transcripción anterior:

```json
[
  {
    "id": "ejemplo",
    "imagenes": ["C:/datos/hoja-1.jpg"],
    "referencia": "C:/datos/referencia-confirmada.txt",
    "antes": "C:/datos/transcripcion-anterior.txt"
  }
]
```

Desde la raíz del proyecto:

```powershell
.\.venv\Scripts\python.exe scripts/evaluar-ocr.py --manifest .tools/regresion-ocr/manifest.json --output .tools/regresion-ocr/informe.json --fail-on-regression
```

El informe cuenta palabras omitidas, sustituidas y añadidas, y calcula la tasa de error por palabras (WER). Se ignoran diferencias de mayúsculas, puntuación y distribución en líneas; los números y las letras acentuadas sí cuentan. También conserva las operaciones y dudas de cada lectura. La opción `--fail-on-regression` termina con error si algún caso empeora respecto a su transcripción anterior.

Los originales, referencias e informes contienen información privada y permanecen fuera del código versionado. Los casos sintéticos de `procesamiento/tests` comprueban las mismas reglas con otros nombres, códigos y fechas, además de casos donde debe conservarse el texto. Las referencias de ejemplo son necesarias para repetir sus mediciones, pero no para ejecutar las reglas en producción.

Una mejora en estos ejemplos no garantiza lecturas perfectas en todas las fotografías. Deben mantenerse los avisos para caracteres ambiguos y firmas superpuestas, y añadir casos nuevos para comprobar cambios posteriores.

Cuando una fecha de cabecera carece de localidad, se amplía su recorte hacia la izquierda sin abarcar todo el membrete. La localidad solo se recupera si dos escalas del original producen la misma lectura y el prefijo tiene forma de nombre de lugar; no se deduce de la institución ni se copia de referencias humanas.

Las localidades seguidas de abreviaturas distritales (por ejemplo, «Ciudad, D.M.,») se conservan completas al recortar la fecha. Una abreviatura distrital aislada no cuenta como localidad: obliga a ampliar el recorte hacia la izquierda. La relectura no puede reemplazar un prefijo completo por uno reducido a la abreviatura.

La limpieza local retira una consonante minúscula que forme una línea aislada entre la fecha inicial completa y el tratamiento del destinatario. Conserva iniciales mayúsculas, abreviaturas con punto, preposiciones y letras del cuerpo. Se aplica tanto al resultado de OCR como a nuevas lecturas de Gemini, sin consumir una consulta adicional.

El control de contexto detecta el encabezado truncado «orden del dí», pares cortos sin interpretación léxica como «cong n» o «ua pp» y siglas aisladas posteriores al cierre de una oración. Estas señales se contrastan con el original, sin reemplazarlas por suposiciones. Los residuos finales de web («Waw.» como lectura dañada de «www.») junto a emblemas y símbolos se señalan como pie gráfico; la limpieza solo lo retira tras una despedida completa y conserva anexos explícitos y direcciones del cuerpo. El segundo control rechaza una nueva lectura que conserve esos defectos.


Si no aparece una línea de oficio en la transcripción y existe una fecha de cabecera, se relee una zona acotada encima de esa fecha. Solo se incorpora el identificador cuando tres lecturas (original, ampliada e iluminación corregida) coinciden en la línea completa. Las discrepancias generan una observación; la ausencia en las tres lecturas no supone que una carta deba tener número. El código interno del archivo nunca se utiliza para reconstruir el oficio.


Cuando faltan simultáneamente oficio y fecha, se buscan en dos recortes acotados de la cabecera, delimitados por el inicio del destinatario o asunto. No se necesita reconocer previamente ninguno de los dos datos. Solo se incorporan cuando tres variantes ópticas coinciden en ambas líneas completas. Se eliminan únicamente fragmentos redundantes de la cabecera que coincidan con lo recuperado; se conserva el cuerpo. Si existen indicios pero no hay acuerdo, se informa de la incertidumbre. Una carta sin indicios de fecha ni número no se penaliza por carecer de ellos. El control local también comprueba la ausencia de fecha cuando el bloque del destinatario se perdió y solo sobrevivió el asunto.

El control de firmas reconoce también el cierre OCR «Atentamento». Examina las tres primeras líneas de la firma para detectar tres o más letras sueltas sin punto procedentes de una rúbrica. Las iniciales con punto se conservan. Esta señal requiere contraste visual de esa página; no basta una corrección ortográfica de fragmentos ni se deben reenviar páginas que ya se leyeron correctamente.

La revisión de contactos se realiza antes de ocultar correos y URL al diccionario: un dominio detrás de «Email» o «Correo» sin una dirección con arroba se señala como deteriorado, también cuando contiene mayúsculas. No se sustituye una O por @ sin contraste óptico. Las letras marginales repetidas y las bandas finales con período administrativo, teléfonos y símbolos deteriorados requieren contraste visual solo de las páginas afectadas. La limpieza local puede retirar una única letra aislada después de los cargos y de un cierre formal, conservando anexos, iniciales y contenido del cuerpo. Estas reglas también se aplican al resultado normalizado antes de publicar la lectura y a nuevas lecturas de Gemini; las variantes previas se conservan.

El interruptor de Procesamiento OCR se guarda como ajuste global. Cada nueva carga o reintento conserva su propia política de lectura. Al desactivar OCR, la interfaz admite solo PDF y no ofrece cámara; el servidor comprueba también el tipo real de los archivos. El procesador recibe `ocr=false`, extrae la capa digital y no ejecuta Tesseract ni la revisión visual de Gemini. El análisis de metadatos sigue disponible. Si falta texto digital suficiente, se informa de la necesidad de activar OCR o aportar un PDF con texto seleccionable. Las cargas ya en espera o en proceso conservan la política que tenían al encolarse.
