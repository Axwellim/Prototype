# Oficios con membretes gráficos y firma electrónica

El modo automático conserva su primera lectura completa. Cuando reconoce una
fecha anterior al asunto, un saludo y un firmante con cargo e institución,
delimita el contenido principal entre esos puntos. No depende de nombres,
instituciones ni textos de documentos de referencia.

Los huecos anómalos entre cajas de texto se releen localmente, con un máximo
de cuatro regiones. Solo se añaden líneas con confianza suficiente que no
coincidan geométricamente con líneas ya reconocidas. Una región de validación
electrónica limita la búsqueda para evitar interpretar el QR como prosa.
Si se recupera la despedida y se reconoce la validación electrónica, el texto
auxiliar entre esa despedida y el firmante se excluye de la transcripción
principal. Las líneas legibles de anexos posteriores impiden recortar el pie.

La variante conserva `texto_pagina_completa`, sus exclusiones y las operaciones
aplicadas. El original y el PDF mantienen todos sus gráficos. Un diseño sin
anclas suficientes mantiene el flujo previo; un error en la relectura no
sustituye el texto principal por un resultado parcial.

El formateador deja de unir el asunto al encontrar el destinatario o una
separación de párrafo. La lectura local del asunto también respeta nombres
introducidos por tratamientos. Los espacios geométricos entre bloques se
conservan como separaciones de párrafo.

Pruebas: `test_formal_regions.py`, `test_subject.py`, `test_paragraphs.py` y
`test_layout.py`. Las comprobaciones con el documento real se guardan como
diagnóstico local, sin introducir su referencia en el algoritmo.

## Recuperación de iluminación y correspondencia identificada

Una mejora de cobertura no sustituye sin más la lectura anterior. Se conservan
palabras de confianza alta que no se solapen geométricamente con la segunda
pasada, evitando perder fechas e identificadores cuando mejora la lectura del
pie. Las palabras que ya coinciden en ambas pasadas no se duplican.

El membrete decorativo lateral reconocido antes de la fecha se excluye del texto
principal, sin relectura adicional. La fecha, el identificador y las menciones
institucionales del destinatario o del cuerpo se conservan. El membrete sigue
visible en el original y en la lectura completa de respaldo.

Si aparecen fecha, identificador y saludo, se permite una relectura óptica de
una despedida omitida antes del firmante. La despedida se recupera
solo cuando Tesseract reconoce su palabra impresa con confianza suficiente;
las letras que produce la firma o el sello a su lado no se incorporan.
Los nombres y teléfonos no se completan con referencias ni con valores fijos.

El reflujo reconoce saludos singulares y plurales, como «De mis consideraciones».
También une notas largas y continuaciones de cargos sin mezclar el nombre del
firmante. Pruebas adicionales: `test_stationery.py`, `test_coverage.py` y
`test_paragraphs.py`.

## Fallos concentrados en el cuerpo inferior y firmantes

La cobertura se comprueba también por bandas. Una zona superior legible no
oculta una banda inferior con componentes sin transcribir. La recuperación de
iluminación conserva el texto fiable previo y funciona también sobre el cuerpo
recortado. El reconocimiento del membrete admite la abreviación óptica «Parr»
solo junto a GAD, Imantag y la identificación del oficio en su posición habitual.

Para leer la identificación se prefiere un recorte sin binarizar cuando su
estructura y confianza son suficientes; así se evitan deformaciones de cifras.
Para las firmas se conserva una copia en color alineada con la lectura del
cuerpo. La atenuación de tinta azul se limita a copias locales y no se aplica a
correos impresos en azul. Las bandas de nombres usan sus palabras y no la caja
grande de un sello superpuesto.

Las lecturas de precisión y estándar se comparan por cajas de palabra,
similitud óptica y confianza. No utilizan un repertorio de personas, cédulas,
teléfonos o direcciones. Si ambas reconocen el mismo nombre pero no su
tratamiento, se conserva únicamente el nombre coincidente. Los datos ocultos
por sellos y las líneas de contacto no recuperadas deben cotejarse con el PDF.
La referencia humana no se usa como entrada del OCR.

## Fecha, títulos de proyectos y un único firmante

El recorte de identificación incluye la fila de la fecha aunque empiece antes
que «OFICIO», evitando cortar el nombre de la localidad. El membrete lateral
permanece fuera del recorte. Los títulos en mayúsculas entre comillas cerradas
se reúnen dentro del cuerpo, con un límite de ocho filas; se conservan los
encabezados, las listas y los párrafos ajenos a la cita.

Cuando una despedida y un único nombre/cargo impresos están mezclados con
trazos auxiliares, se separan usando sus cajas de palabras. El nombre se relee
con atenuación de tinta azul; si está disponible, el modelo de precisión debe
coincidir. El correo conserva el color de impresión y se relee en un recorte
independiente, normalizando únicamente delimitadores ópticamente confundidos.
Si no se recupera un correo válido, se conserva la lectura anterior.

El pie con administración, período y contactos institucionales se aparta solo
si está debajo del firmante. Un anexo o varios firmantes cancelan este flujo.
Un cierre que ya está separado y sin pie auxiliar no ejecuta estas relecturas.
No se añaden nombres, contactos ni leyendas de firma desde referencias humanas.
Pruebas: `test_single_signer.py`, `test_layout.py` y `test_paragraphs.py`.

## Convenios y otras páginas con cláusulas numeradas

La confianza alta del OCR no garantiza un orden de lectura correcto. Tesseract
puede reconocer palabras laterales y devolverlas mezcladas. En modo automático,
cinco o más palabras alargadas verticalmente y una mayoría del 60 % activan la
verificación de orientación de esa hoja. Las páginas legibles con geometría
horizontal mantienen el camino rápido. No se fuerza una orientación por las
dimensiones del papel.

Las cláusulas numeradas permiten una lectura regional del contenido con luz
compensada. Los márgenes laterales se calculan desde palabras reconocidas para
evitar que el borde fotografiado se mezcle con cada renglón. Se conservan las
continuaciones anteriores a una cláusula. La segunda lectura se acepta solo si
mantiene las cláusulas y una cantidad suficiente de contenido; ante duda se
conserva el OCR anterior. El texto completo queda disponible como respaldo.

El reflujo usa separaciones físicas y mantiene títulos, cláusulas, subcláusulas,
listas y correspondencia. Los pies institucionales identificados se excluyen;
los teléfonos y correos del cuerpo permanecen. Un correo válido de la lectura
previa puede conservarse en la misma fila si la nueva pierde el delimitador,
sin completar usuarios ni dominios. Dos rótulos «Por» alineados permiten ordenar
los bloques de firmantes por columnas, sin entrelazar nombres y cargos.

Pruebas: `test_orientation.py` y `test_clause_document.py`. Las referencias
humanas no se utilizan como entrada ni como diccionario del procesamiento.

## Orientación inconclusa, destinatarios y prosa de continuación

Si la primera comparación de giros es inconclusa pero detecta palabras, se
permite una segunda prueba con iluminación compensada, ampliación limitada y
recorte del borde fotografiado. Se mantienen los umbrales de confianza y margen
entre giros. Las páginas legibles y las páginas vacías no recorren esta segunda
prueba.

Las listas con varios tratamientos y cargos pueden releerse en una región
acotada cuando presentan fragmentos espurios o cobertura insuficiente. Se
conserva la lectura anterior si disminuye la cantidad de cargos o tratamientos.
No se usa una lista de nombres ni la referencia humana para sustituirlos.

En páginas de continuación, fecha/hora/lugar, despedida y firmante permiten
detectar prosa inicial sin transcribir mediante componentes de imagen. La
relectura se acepta únicamente si recupera contenido adicional. Los nombres y
el cierre fuera del recorte se conservan. El enlace recuperado y un correo no
validado quedan señalados para cotejo: sus caracteres no se completan desde
la referencia. La numeración romana confundida con una barra se normaliza en
prosa, conservando separadores de tablas.

Pruebas adicionales: `test_continuation.py` y `test_orientation.py`.

## Oficios con antecedentes y solicitud numerada

Los apartados «Antecedente» o «Solicitud», junto con fecha/identificador o un
cierre y firmante únicos, autorizan una lectura regional del texto impreso.
Se conserva el color hasta alinear la imagen y se atenúan trazos azules sobre
una copia. Los márgenes se calculan desde palabras reconocidas; el membrete y
los pies identificados quedan fuera del contenido principal. La lectura completa
y el original permanecen disponibles para cotejo.

La relectura se rechaza si pierde números de oficio, importes, cédulas, teléfonos
o una cantidad significativa del contenido anterior. Los nombres del destinatario
reconocidos con confianza alta se conservan ante una lectura regional discrepante.
El marcador de cada elemento numerado se confirma mediante OCR local, sin
deducirlo de la secuencia. Los subrayados solo se separan si una nueva lectura
confirma las mismas letras. Una comprobación acotada de m/rn requiere tanto un
término fiable en esa misma página como confirmación óptica; no usa referencias
humanas ni un repertorio de palabras o personas.

El reflujo conserva apartados, incisos legales y los elementos numerados, une
sus continuaciones y separa el texto posterior al inciso. El bloque impreso de
un firmante mantiene nombre, cargo, CI y teléfono. Un anexo legible posterior
impide excluir ese bloque como zona auxiliar. Pruebas: `test_structured_letter.py`,
`test_paragraphs.py` y `test_subject.py`.

Las listas con menos títulos o marcadores «Presente» que cargos se consideran
incompletas. El recorte incluye un margen anterior al primer cargo para recuperar
el nombre inicial desde la imagen, sin un repertorio de personas. Los asuntos
con palabras de baja confianza se releen después de compensar la iluminación.

En continuaciones con un único destinatario, un cargo y «Presente» sirven de
anclas para recuperar el encabezamiento y saludo omitidos. La nueva lectura debe
confirmar el saludo y conservar al menos el 80 % de las palabras anteriores.
Un cierre con firmante y nota «cc.» permite separar el ruido del sello electrónico;
una anotación legible en ese espacio impide excluirlo. Se conservan el nombre
impreso y la copia institucional. Los enlaces recuperados por OCR llevan aviso
de cotejo: nunca se completan usando la referencia revisada.

El filtro final `ocr_noise.py` aparta fragmentos gráficos usando su estructura,
aislamiento, confianza OCR y relación con el comienzo formal del documento.
No necesita otra llamada al OCR ni a Ollama. Conserva siglas, nombres, cifras,
contactos, marcadores de listas y palabras desconocidas. La lectura sin filtrar
permanece disponible para cotejo. No se usa una lista de los errores reportados
ni se inventa texto para sustituir residuos.


## Lecturas independientes de firmas — 6 de noviembre de 2026

Las relecturas por parejas de nombres, cargos, continuaciones y correo de las dos
columnas de firmas conservan sus resultados en `lecturas_regionales` dentro de cada
variante OCR. Se usa cuando está configurado el modelo español de precisión. No se
instalan modelos ni se agrega concurrencia: las dos consultas siguen siendo secuenciales.

Cada registro contiene la región, su caja normalizada respecto a la página preparada
completa, el texto previo y ambas lecturas con motor, perfil de modelo (principal o
precisión), idioma, PSM, DPI, confianzas por palabra y duración. Los recortes ampliados
conservan las coordenadas previas a su ampliación. La orientación e inclinación aplicadas
pueden hacer que estas coordenadas difieran de las del archivo original.

Ante discrepancias, incluida una lectura vacía frente a otra no vacía, se conserva la
lectura previa: no se escogen palabras por confianza ni se intenta otro recorte para
resolver automáticamente esa contradicción. Una coincidencia solo permite pasar a las
validaciones existentes de formato; no demuestra fidelidad al original. Las lecturas
quedan disponibles aunque el resultado completo de columnas no sea utilizable.

Laravel valida la estructura y conserva los registros en el JSON privado de variantes,
sin migraciones. La revisión muestra cada región, su texto previo y las dos lecturas
en secciones desplegables. El contenido reconocido se escapa como texto; no se ejecuta
HTML. Las variantes anteriores que no contienen este campo siguen siendo válidas.
Los documentos ya procesados no se reprocesan automáticamente.

Comprobación: pruebas de coincidencia y discrepancia de nombres, confianza por palabra,
coordenadas de recortes, serialización y variantes antiguas; prueba Laravel de validación,
persistencia, revisión y escape de HTML. Las pruebas sintéticas no sustituyen la evaluación
con documentos institucionales nuevos.

Se mantienen las reglas confirmadas por el usuario: registro como Oficio y fecha de
subida como respaldo cuando no esté disponible la fecha documental. Este bloque no
modifica la extracción de metadatos ni los identificadores.


Resultados de esta intervención: suite Python completa, 191 pruebas aprobadas en
164,43 segundos; suite Laravel completa, 167 pruebas y 1.130 aserciones aprobadas.
Starlette emite una advertencia de deprecación del cliente HTTP de pruebas; no se
cambiaron dependencias en este bloque. No se realizó una inspección visual en navegador.

Tras el último ajuste de conservación ante discrepancias, se repitieron las 28 pruebas
de OCR, columnas de firmas y lecturas independientes: todas aprobadas (59,50 segundos).
