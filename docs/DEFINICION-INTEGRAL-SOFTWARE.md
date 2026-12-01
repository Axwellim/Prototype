# Definición funcional, técnica y alcance del software
## Sistema de Gestión Documental Inteligente del GAD Parroquial Rural de Imantag

**Versión documental:** 1.1. **Fecha de corte:** 7 de noviembre de 2026.
**Actualización parcial del 8 de noviembre de 2026:** sidebar, archivo documental, permisos administrador/consulta, papelera, catálogo de referencias versionadas, estadísticas básicas e historial documental implementados; véase [archivo funcional](ARCHIVO-DOCUMENTAL.md); véase [alcance, componentes y pendientes](SIDEBAR-ADMINISTRATIVO.md). El OCR se considera completado por ahora por decisión del usuario; su evaluación independiente se retomará con documentos nuevos. El resto del diagnóstico conserva el corte indicado.
**Finalidad:** establecer qué se construye, para qué, cómo funcionará, qué módulos tendrá, qué tecnologías utilizará y cómo se comprobarán sus resultados. Documento base para delimitar la investigación y orientar el estado del arte.

Este documento consolida el plan maestro, las decisiones expresas del usuario y la inspección del repositorio. Describe el producto objetivo y distingue su estado actual. No sustituye una revisión bibliográfica ni declara que las funciones previstas estén terminadas. Su aprobación conceptual tampoco ejecuta migraciones, instala nuevos componentes ni modifica el software.

## Índice

1. Identidad del proyecto y problema que atiende.
2. Objetivos, usuarios y alcance.
3. Reglas institucionales confirmadas.
4. Arquitectura y responsabilidades.
5. Flujo documental completo.
6. Catálogo de módulos y especificación funcional.
7. Modelo conceptual de información.
8. Tecnologías y papel de cada componente.
9. Estrategia de extracción digital y OCR.
10. Estrategia de metadatos, clasificación y resumen.
11. Estrategia de búsqueda documental.
12. Interfaz y experiencia del operador.
13. Seguridad, privacidad, auditoría y respaldos.
14. Rendimiento, operación local y despliegue.
15. Evaluación técnica, experimental e institucional.
16. Estado real y evidencias disponibles.
17. Hoja de ruta y dependencias entre fases.
18. Decisiones pendientes y límites del alcance.
19. Delimitación para el estado del arte.
20. Glosario y fuentes de consulta.

## 1. Identidad del proyecto y problema que atiende

### 1.1 Qué software se está construyendo

Se construye una aplicación web institucional para registrar, conservar, organizar, revisar y recuperar documentación del Gobierno Autónomo Descentralizado Parroquial Rural de Imantag, cantón Cotacachi, provincia de Imbabura, Ecuador. Se ejecutará en un servidor local y se consultará desde navegadores dentro de la red institucional.

El producto combina cuatro capacidades: gestión documental; extracción de texto desde PDF e imágenes; asistencia para producir y revisar metadatos y comisiones; y recuperación de documentos mediante filtros, texto y, posteriormente, similitud semántica. La IA propone resultados que deben poder verificarse frente al original y corregirse por una persona.

**Definición breve:** plataforma web local de gestión documental con digitalización asistida, revisión humana, organización por comisiones y búsqueda documental, desarrollada de forma incremental y evaluada con documentación institucional.

### 1.2 Problema institucional

El problema a atender es la dificultad de localizar y organizar información cuando los documentos se conservan físicamente o como archivos digitales sin una descripción uniforme. Una fotografía o un PDF escaneado conserva la apariencia, pero no necesariamente permite buscar su contenido. El registro manual también puede introducir inconsistencias en nombres, fechas, comisiones y números.

La magnitud del problema —tiempos de búsqueda, volumen documental, errores actuales y satisfacción de los operadores— debe medirse mediante un diagnóstico institucional. No se dispone en esta documentación de cifras verificadas para afirmar una reducción porcentual del trabajo o un ahorro de tiempo determinado.

### 1.3 Resultado esperado

Un operador autorizado podrá cargar un documento, consultar su original y transcripción, revisar sus metadatos, confirmar su organización institucional y recuperarlo posteriormente sin depender exclusivamente del nombre del archivo. Cada resultado automático conservará suficiente procedencia para reconstruir cómo se obtuvo.

## 2. Objetivos, usuarios y alcance

### 2.1 Objetivo general del producto

Desarrollar una plataforma local que permita digitalizar, describir, organizar y recuperar documentación institucional de forma verificable, utilizando procesamiento documental e inteligencia artificial como apoyo a la revisión humana.

### 2.2 Objetivos específicos

- Conservar archivos originales íntegros en almacenamiento privado.
- Extraer texto digital y aplicar OCR cuando la página lo requiera.
- Mostrar advertencias de captura y resultados alternativos cuando exista evidencia disponible.
- Permitir transcripciones corregidas independientes del resultado automático.
- Proponer metadatos normalizados y una comisión, con revisión de los casos ambiguos.
- Organizar documentos recibidos y enviados por las seis comisiones.
- Ofrecer búsqueda estructurada, textual y semántica con acceso al original.
- Proporcionar estadísticas descriptivas basadas en registros existentes.
- Mantener autenticación, trazabilidad, respaldos y procedimientos de recuperación.
- Evaluar la calidad documental y el funcionamiento con pruebas independientes.

### 2.3 Usuarios

Se confirman dos roles: administrador y consulta. El administrador realiza la carga, la revisión humana y el archivo, y puede editar metadatos de documentos archivados, cambiar su comisión o movimiento y enviarlos a la papelera. El rol de consulta únicamente puede buscar, visualizar y descargar documentación autorizada; no puede cargar, guardar cambios, mover, eliminar ni restaurar documentos. La autenticación actual existe, pero esta separación efectiva de permisos todavía debe implementarse.

La incorporación de un rol adicional de operador no queda definida en esta actualización. Tampoco se confirma una asignación de usuarios a comisiones particulares: no debe presentarse como implementada una restricción de visibilidad por comisión. La papelera será recuperable y estará gestionada por administradores; no se establece un borrado definitivo automático ni un plazo de conservación.

### 2.4 Entradas y salidas

**Entradas:** PDF digitales, escaneados y mixtos; PDF de varias páginas; imágenes JPG/JPEG y PNG; fotografías; documentos con firmas, sellos y diseños gráficos; correcciones humanas; catálogos y competencias oficiales; consultas del operador.

**Salidas:** originales accesibles de forma autorizada; texto por página; variantes y observaciones de procesamiento; PDF derivados cuando corresponda; metadatos automáticos y revisados; organización virtual; identificadores; resultados de búsqueda con evidencia; estadísticas y registros de auditoría.

### 2.5 Fuera del alcance confirmado

No se ha definido implementar firma electrónica certificada, validación jurídica de firmas, gestión completa de expedientes y trámites, notificaciones a ciudadanos, aplicación móvil nativa, portal público, reconocimiento fiable de escritura manuscrita, respuesta autónoma de oficios ni decisiones administrativas automáticas. Tampoco se plantea entrenar desde cero un modelo neuronal grande.

Una futura ampliación requerirá requisitos y aprobación propios. La generación de resúmenes no convierte el producto en un chatbot ni en un sistema general de preguntas y respuestas.

## 3. Reglas institucionales confirmadas

### 3.1 Tipo documental

Por decisión expresa del usuario, el registro institucional utilizará **Oficio** como tipo documental, aunque el contenido tenga forma de invitación, solicitud o convenio. La forma visual y el componente adjunto pueden conservarse internamente para presentación y trazabilidad.

Existe una diferencia que requiere adaptación futura: el código de invitaciones independientes o adjuntas todavía contiene tratamientos específicos y el valor Invitación. Debe armonizarse con la regla institucional sin eliminar el flujo de carga compuesta ni perder archivos previos. La decisión de negocio está confirmada; su aplicación uniforme a todos los componentes todavía necesita revisión.

### 3.2 Fechas

Se utilizará la fecha original del documento cuando pueda identificarse de forma fundada. Si no está disponible, se utilizará la fecha de subida como respaldo. No se tomará automáticamente la fecha de una reunión o evento como fecha de emisión.

El diseño debe conservar separadas la fecha original detectada, la fecha de registro y el origen de la fecha efectiva utilizada. Así se respeta el respaldo solicitado sin presentar una fecha de subida como evidencia de una fecha original. La implementación ya aplica respaldo por fecha de carga en exportación y generación de códigos; la extracción automática puede conservar el valor original como nulo.

### 3.3 Comisiones

Las comisiones oficiales que se utilizarán son: Político Institucional, Vialidad, Sociocultura, Ambiente, Económico-Productiva y Bienes. Bienes reemplaza la categoría anterior denominada Petición de amplificaciones.

Los nombres ya están configurados. Las competencias que sustenten la clasificación deberán obtenerse del documento oficial del GAD, conservar su fuente y vigencia y ser validadas institucionalmente. Las descripciones orientativas del plan no se tratarán como una transcripción oficial ni se incorporarán inventando atribuciones.

### 3.4 Territorio y movimiento

El catálogo incluye Piñán, Guananí, Pucalpa, Peribuela, Quitumba, San Luis de la Carbonería, Morlán, Ambi Grande, Colimbuela y Perafán. Casco Parroquial se conserva como localidad diferenciada. Imantag, por sí solo, no identifica automáticamente una de las diez comunidades.

El movimiento se interpreta desde la perspectiva del GAD: Recibido o Enviado. El remitente, destinatario, propósito administrativo y contexto permiten fundamentar la propuesta. Las reglas institucionales ya confirmadas para gestiones internas deberán documentarse y contrastarse durante la evaluación.

### 3.5 Revisión humana e integridad

Una clasificación confirmada por el responsable institucional prevalecerá sobre la sugerencia automática. Las nuevas predicciones no sobrescribirán silenciosamente las correcciones. Se conservarán originales, texto automático, texto corregido, historial y procedencia. Una puntuación de confianza o similitud no se presentará como garantía de exactitud.

## 4. Arquitectura y responsabilidades

### 4.1 Enfoque general

La aplicación principal es Laravel. Python se encarga del procesamiento documental y de los componentes de análisis que lo requieran. PostgreSQL conserva registros y relaciones; los archivos binarios permanecen en un sistema de archivos privado. Un trabajador procesa tareas pesadas en segundo plano.

La arquitectura es una aplicación web con servicios locales especializados. No requiere una reconstrucción como aplicación de página única ni una arquitectura distribuida de numerosos microservicios. Se reutilizarán Blade, JavaScript y los componentes funcionales del repositorio.

```mermaid
flowchart TD
    U[Operador en navegador] --> W[Laravel: acceso, carga, revisión y consultas]
    W --> DB[(PostgreSQL: registros, textos, revisiones e historial)]
    W --> A[Archivos privados: originales y derivados]
    W --> Q[Cola de trabajos]
    Q --> T[Trabajador documental]
    T --> P[FastAPI y Python: extracción, OCR y calidad]
    P --> E[PyMuPDF y Tesseract]
    T --> L[Ollama: análisis local existente]
    T -. desarrollo previsto .-> S[Sentence Transformers: clasificación y búsqueda]
    S -. desarrollo previsto .-> V[pgvector y fragmentos documentales]
    V --> DB
    T --> DB
```

En la figura, las conexiones discontinuas representan componentes o integraciones pendientes. No describen servicios actualmente desplegados.

### 4.2 Distribución de responsabilidades

| Componente | Responsabilidad |
| --- | --- |
| Navegador | Presentar formularios, estado, originales, transcripciones, correcciones, búsquedas y gráficos. |
| Laravel/PHP | Autenticar, autorizar, validar cargas, registrar datos, despachar tareas, servir archivos privados y exponer la interfaz. |
| Cola y trabajador | Ejecutar OCR y análisis fuera de la petición web, limitar concurrencia, controlar errores y reintentos. |
| FastAPI | Recibir solicitudes internas autenticadas y devolver resultados estructurados de procesamiento. |
| Python | Analizar páginas e imágenes, ejecutar motores, conservar evidencias y calcular métricas. |
| Ollama | Ejecutar los modelos generativos locales utilizados actualmente para clasificación, extracción y resumen. |
| PostgreSQL | Guardar metadatos, textos, relaciones, revisiones, estados, ejecuciones y futuros vectores. |
| Almacenamiento privado | Conservar archivos originales, resultados derivados y respaldos documentales. |

### 4.3 Comunicación interna prevista

Laravel utiliza solicitudes HTTP locales autenticadas para procesamiento. Los resultados se validan antes de guardarlos. Ollama ya se consulta desde servicios PHP; no es necesario mover ese código a Python únicamente para uniformar tecnologías.

Los servicios internos se mantienen restringidos a conexiones locales.

## 5. Flujo documental completo

1. El operador inicia sesión y carga el archivo o los componentes permitidos.
2. Laravel verifica formato, tamaño, integridad y datos del formulario.
3. El original se guarda de forma privada con identidad interna y hash SHA-256.
4. Se registra el documento y se encola el procesamiento.
5. Python examina cada página; extrae texto digital utilizable o aplica OCR.
6. En imágenes sometidas a OCR se evalúan señales de captura y se conservan observaciones.
7. Se devuelven texto, método, tiempos y variantes disponibles por página.
8. Se guardan los resultados y se ejecuta el análisis de metadatos correspondiente.
9. El operador compara original, transcripción, advertencias y sugerencias.
10. En la revisión de metadatos, el botón existente «Guardar» confirma los datos y archiva el documento en una única comisión y en el movimiento Recibido o Enviado. No se añade un segundo botón de confirmación del archivo.
11. Se mantiene o genera el código visible conforme a la política aplicable.
12. En el producto objetivo, el texto validado se fragmenta e indexa para recuperación semántica.
13. El documento archivado se consulta posteriormente desde un menú de Archivo documental con carpetas visuales por comisión, al estilo de Google Drive, y las subcarpetas Enviados y Recibidos. Los pendientes y los documentos en papelera no aparecen en el archivo activo.
14. Las operaciones relevantes alimentan el historial, la auditoría y las estadísticas.

El flujo describe el producto objetivo. Las carpetas virtuales, los filtros de metadatos y las estadísticas descriptivas ya están implementados; la indexación semántica sigue pendiente. Los errores de IA deben poder reintentarse sin repetir innecesariamente una extracción ya correcta. El estado de procesamiento completado no equivale a documento archivado: el archivo requiere la revisión humana de metadatos y su confirmación con «Guardar», con una comisión y un movimiento válidos.

## 6. Catálogo de módulos y especificación funcional

Los módulos son agrupaciones funcionales del producto; no implican catorce aplicaciones o servicios independientes. Pueden compartir pantallas, modelos y servicios dentro de Laravel y Python.

### M01. Acceso y administración de usuarios

**Propósito:** restringir el uso a personas autorizadas. **Funciones:** ingreso, cierre de sesión, protección de rutas, limitación de intentos y administración del operador. **Entrada:** credenciales. **Salida:** sesión autorizada y operaciones permitidas. **Tecnologías:** autenticación, middleware y validación de Laravel.

**Estado:** autenticación y permisos administrador/consulta implementados en servidor; el rol consulta accede al archivo confirmado activo sin operaciones de escritura. Configuración incorpora creación y edición visual de cuentas, cambios de rol y contraseña, desactivación/reactivación, auditoría y revocación de sesiones, sin borrar autorías. También existe aprovisionamiento local por comando. Se protege el acceso propio de administración, la permanencia de un administrador activo y la edición concurrente. Véase [Configuración y usuarios](CONFIGURACION-USUARIOS.md). **Aceptación:** una persona sin sesión no accede a archivos privados; el rol de consulta tampoco modifica documentos ni cuentas mediante solicitudes directas. Una cuenta desactivada no inicia sesión y sus sesiones anteriores dejan de operar en la siguiente solicitud. Ocultar botones no sustituye la comprobación de permisos en el servidor.

### M02. Registro, carga y almacenamiento documental

**Propósito:** incorporar documentación y conservar sus originales. **Funciones:** carga PDF/JPG/PNG, documentos compuestos admitidos por la interfaz, validación, identificación interna, hash, registro y almacenamiento privado. **Salida:** documento registrado con estado y archivos asociados.

**Tecnologías:** Laravel, PostgreSQL y sistema de archivos. **Estado:** implementado en el prototipo; las invitaciones independientes ya admiten confirmación humana y archivo como Oficio sin transcripción; los adjuntos conservan su asociación al documento principal. **Aceptación:** el archivo recuperado coincide con su hash, las cargas inválidas se rechazan y un fallo de procesamiento no elimina el original registrado.

### M03. Digitalización y extracción de texto

**Propósito:** obtener una transcripción utilizable por página. **Funciones:** análisis de capas digitales, lectura PyMuPDF, OCR español, selección de tratamiento, orientación, preprocesamiento selectivo, relecturas regionales, conservación de variantes, tiempos y advertencias. Puede generar PDF derivados sin sustituir el archivo original.

**Tecnologías:** FastAPI, Python, PyMuPDF, Tesseract, Pillow, OpenCV y NumPy. **Estado:** flujo principal implementado. **Aceptación:** se respetan páginas, límites y separación de lecturas.

### M04. Revisión y corrección de transcripciones

**Propósito:** permitir cotejar y corregir el texto contra la evidencia visual. **Funciones:** original y texto en paralelo, navegación por páginas, zoom, consulta de lecturas completas y regionales, advertencias, edición y guardado de referencias humanas con autor e historial.

**Tecnologías:** Blade, JavaScript, visor PDF existente y Laravel. **Estado:** revisión y referencias implementadas; completar controles de revisión y reprocesamiento por página según el alcance pendiente. **Aceptación:** guardar una corrección no sobrescribe el texto automático; las versiones se distinguen y se controlan cambios concurrentes.

### M05. Evaluación de calidad del OCR

**Propósito:** medir fidelidad antes de atribuir mejoras al procesamiento. **Funciones:** asociar transcripciones humanas verificadas, calcular CER/WER, registrar variante y tiempo y comparar resultados sobre las mismas muestras. Se ampliará para estudiar omisiones y exactitud de fechas, nombres, identificadores y cantidades.

**Tecnologías:** Python, jiwer, PostgreSQL e interfaz de revisión. **Estado:** referencias y CER/WER implementados; protocolo comparativo independiente pendiente. **Aceptación:** las métricas pueden reproducirse con los mismos textos y política de normalización, y no se usa otro motor como verdad de referencia.

### M06. Catálogos y competencias institucionales

**Propósito:** centralizar el vocabulario utilizado por el sistema. **Funciones:** comisiones, comunidades, localidades, códigos y competencias oficiales con fuente, vigencia y versiones. **Entradas:** documentación institucional y validación del responsable.

**Tecnologías:** migraciones, servicios y formularios Laravel sobre PostgreSQL. **Estado:** catálogos persistentes, alta de comisiones/comunidades, edición de descripciones y registro de competencias con fuente, ubicación, fechas, responsable e historial de versiones implementados. Nombres y códigos conservan su identidad y no se renombran desde la interfaz. La instalación conserva las 17 entradas originales y aún no contiene competencias oficiales; falta incorporar y validar la documentación del GAD. Su consumo automático por IA y la asociación entre una ejecución y una versión siguen pendientes. Véase [Catálogos y competencias](CATALOGOS-COMPETENCIAS.md). **Aceptación:** toda competencia que llegue a utilizar el clasificador debe relacionarse con su fuente y versión; un cambio no debe borrar la versión que sustentó una clasificación previa.

### M07. Base de documentos de referencia

**Propósito:** disponer de ejemplos institucionales confirmados para construir y evaluar los clasificadores. **Funciones:** asociación del original, texto, corrección, metadatos, comisión validada, procedencia de etiqueta y conjunto experimental.

**Tecnologías:** Laravel, PostgreSQL, almacenamiento privado y futuros embeddings. **Estado:** catálogo de ejemplos desde archivos confirmados, procedencia, transcripciones humanas, versiones inmutables, retirada/reactivación, separación de conjuntos, control de duplicados exactos y grupos, y exportación implementados. La similitud aproximada depende del agrupamiento humano; no se implementó detección automática de casi duplicados ni consumo del catálogo por un clasificador de embeddings. **Aceptación:** se distingue referencia, ajuste y evaluación final, y se controlan duplicados y documentos casi idénticos entre conjuntos. La meta inicial orientativa es 60 documentos diversos: cinco recibidos y cinco enviados por comisión; no es una condición para comenzar.

### M08. Extracción y validación de metadatos

**Propósito:** producir una descripción documental uniforme. **Funciones:** identificar movimiento, fecha, comunidad, número, comisión propuesta y resumen, aplicar reglas institucionales y validar estructura, catálogos y valores ausentes.

**Tecnologías:** servicios Laravel, Ollama/modelos locales existentes, reglas verificables y apoyo futuro de clasificadores semánticos. **Estado:** implementado parcialmente frente al contrato objetivo; actualmente maneja diez campos. **Aceptación:** salida pública con siete claves, tipo Oficio, fecha efectiva con procedencia conservada, resumen de hasta 40 palabras y valores no sustentados enviados a revisión o nulos según corresponda.

### M09. Clasificación semántica por comisión

**Propósito:** proponer una comisión considerando el sentido administrativo del documento. **Funciones:** representar texto validado, comparar competencias y ejemplos, conservar candidatas y evidencias, aplicar reglas justificadas y marcar ambigüedad.

**Tecnologías previstas:** Sentence Transformers y PostgreSQL/pgvector. **Estado:** existe clasificación local generativa y basada en reglas; el clasificador de embeddings no está implementado. **Aceptación:** evaluación independiente por comisión, registro del modelo y referencias utilizadas, y posibilidad de abstenerse. Una similitud no se muestra como porcentaje de certeza sin calibración.

### M10. Validación de metadatos y mejora controlada

**Propósito:** confirmar o corregir los metadatos antes del archivo y conservar las correcciones posteriores autorizadas. **Funciones:** revisión de campos, sugerencia y corrección diferenciadas, usuario, fecha, motivo opcional y versión del procedimiento. El botón «Guardar» existente será el punto de archivo cuando comisión y movimiento sean válidos; después del archivo, solo el administrador podrá editar los metadatos o reclasificarlo. Las referencias de transcripción siguen guardándose por separado.

**Tecnologías:** Laravel, PostgreSQL y servicios de indexación. **Estado:** guardado humano, también con IA desactivada y para invitaciones independientes, archivo al Guardar, permisos, sincronización de ubicación y eventos de cambios implementados; catálogo de referencias controladas y versionadas implementado; integración con clasificación semántica pendiente. Una corrección de transcripción conserva el OCR y marca metadatos archivados para revisión. **Aceptación:** guardar varias veces actualiza el mismo documento sin crear copias; una nueva ejecución no elimina una corrección humana. Los cambios conservan autor, fecha, valores previos y nuevos, y actualizan o invalidan los índices afectados.

### M11. Organización e identificadores

**Propósito:** ofrecer un archivo institucional navegable desde un menú independiente del flujo de carga y revisión. **Funciones:** carpetas visuales por comisión al estilo de Google Drive, subcarpetas Enviados y Recibidos, consulta de documentos archivados, filtros y acceso al original. Cada documento pertenece a una sola comisión y a un movimiento; no se crean copias para mostrarlo en las carpetas. El administrador puede moverlo mediante el cambio autorizado de comisión o movimiento, editar sus metadatos y enviarlo a la papelera.

**Tecnologías:** Laravel y transacciones, relaciones y restricciones únicas de PostgreSQL. **Estado:** explorador de carpetas virtuales, permisos, cuadrícula/lista, pendientes, previsualización, edición, papelera y restauración implementados. Corregir metadatos o mover conserva el código existente, UUID y original. **Aceptación:** al guardar metadatos válidos el documento aparece una sola vez en su carpeta; cambiar su comisión o movimiento actualiza su ubicación visual sin alterar el UUID ni el original. La eliminación lo oculta del archivo activo sin destruirlo, y un administrador puede restaurarlo a la comisión y movimiento que conserve el registro.

### M12. Búsqueda documental

**Propósito:** recuperar documentos por datos conocidos o por significado. **Funciones:** búsqueda normal por código generado, comisión, movimiento, fecha, comunidad, tipo documental, número y resumen; consultas inteligentes sobre el contenido documental; presentación de evidencias, página y enlace al original. Según la actualización del usuario, la búsqueda normal no consulta el texto OCR completo.

**Tecnologías previstas:** consultas Laravel/PostgreSQL, búsqueda textual y Sentence Transformers/pgvector para similitud. **Estado:** búsqueda normal por los metadatos acordados y filtros implementados dentro del explorador, sin consultar el texto OCR completo. Búsqueda semántica inicial implementada con EmbeddingGemma en Ollama local, vectores JSON en PostgreSQL y similitud coseno exacta, con filtros, procedencia y página del fragmento. pgvector y evaluación de relevancia institucional pendientes; véase [búsqueda inteligente](BUSQUEDA-INTELIGENTE.md). **Aceptación:** se respeta autorización, se muestra evidencia y se relaciona cada resultado con el documento y la revisión de texto indexada.

### M13. Estadísticas descriptivas

**Propósito:** describir el archivo documental y su estado. **Funciones:** totales y distribución por comisión, movimiento, comunidad, tipo, mes y año; pendientes de revisión, procesados y errores; filtros por periodo.

**Tecnologías:** agregaciones PostgreSQL/Laravel, tablas Blade y gráficos de barras con Chart.js 4.6.1 servido localmente. **Estado:** filtros combinables por fecha documental efectiva, comisión, comunidad y movimiento; distribuciones por comisión/movimiento, comunidad, tipo y mes/año; gráficos y tablas, enlaces al archivo filtrado y estados operativos globales de extracción y clasificación implementados. Véase [Estadísticas documentales](ESTADISTICAS-DOCUMENTALES.md). **Aceptación:** cada total se puede contrastar con los registros filtrados, se distingue fecha documental de registro y no se generan datos ficticios para presentar actividad real. La vista temporal limita a 24 periodos con registros y señala las omisiones sin recortar el total general.

### M14. Auditoría, respaldos y operación

**Propósito:** mantener trazabilidad y recuperación. **Funciones:** registrar operaciones sensibles, incluidas edición de metadatos, cambio de comisión o movimiento, envío a la papelera y restauración; supervisar tareas, errores y reintentos, gestionar configuración, respaldar base y archivos y probar restauraciones.

**Tecnologías:** mecanismos Laravel/PostgreSQL, registros de procesamiento, utilidades de respaldo y servicios del sistema operativo. **Estado:** historial documental persistente para archivado, edición, corrección, papelera y restauración implementado. Se conserva auditoría parcial de otras operaciones; faltan política operativa de respaldos y restauración integral validada. **Aceptación:** se reconstruye quién cambió qué, y un respaldo conjunto de base y archivos puede restaurarse en un entorno separado.

## 7. Modelo conceptual de información

### 7.1 Información que debe conservarse

| Entidad conceptual | Contenido principal | Relación |
| --- | --- | --- |
| Usuario | Identidad del operador y permisos asignados. | Autor de cargas, revisiones y operaciones. |
| Documento | ID/UUID, nombre, formato, hash, rutas privadas, fechas y estado. | Tiene componentes, páginas, metadatos y ejecuciones. |
| Componente documental | Originales de una carga compuesta y adjuntos diferenciados. | Pertenece a un documento y conserva orden y procedencia. |
| Página y extracción | Número, texto automático, método, tiempo y observaciones. | Relacionada con variantes y referencias humanas. |
| Variante/lectura regional | Motor, configuración, texto, región, duración, indicadores y discrepancias. | Evidencia independiente de una extracción. |
| Revisión de transcripción | Texto corregido, autor, fecha y versión. | Referencia verificable de una página. |
| Metadatos y revisiones | Sugerencias, valores confirmados, estado y procedencia. | Descripción y validación del documento. |
| Ejecución de análisis | Modelo/procedimiento, entrada o huella, respuesta, tiempo y error. | Historial del procesamiento. |
| Comisión y competencia | Denominación, código, redacción oficial, fuente y vigencia. | Fundamento de clasificaciones. |
| Comunidad/localidad | Nombre normalizado y código. | Referencia territorial y parte de códigos visibles. |
| Referencia institucional | Documento, etiqueta validada, procedencia y conjunto experimental. | Apoyo de clasificación y evaluación. |
| Fragmento/vector | Texto, página, revisión de origen, modelo y representación semántica. | Índice de clasificación y búsqueda. |
| Historial de código | Código visible anterior y nuevo, fecha y motivo. | Mantiene trazabilidad de cambios. |
| Evento de auditoría | Actor, acción, entidad, fecha y cambios relevantes. | Trazabilidad transversal. |

Es un modelo objetivo, no la afirmación de que todas estas tablas existan. Algunas entidades pueden representarse mediante relaciones o JSON cuando esté justificado. Las migraciones futuras deberán reutilizar el esquema funcional.

### 7.2 Estructura existente y evolución

El repositorio contiene, entre otras, las tablas documentales `documentos_prueba`, `extracciones_documento`, `evaluaciones_ocr`, `metadatos_documentales`, `revisiones_metadatos`, `secuencias_documentales`, `ejecuciones_clasificacion` y `ajustes_procesamiento`. Los nombres heredados del prototipo no justifican por sí solos renombrar tablas o reconstruir datos.

Las futuras comisiones, competencias, referencias, fragmentos y vectores requerirán migraciones. La auditoría del código revisó migraciones; no se debe confundir esa revisión con una certificación del esquema real, índices y extensiones instalados en cada servidor.

### 7.3 Contrato público objetivo de metadatos

| Clave | Significado y regla |
| --- | --- |
| comision | Una de las seis comisiones o nulo cuando la evidencia no permita proponerla. |
| tipo_movimiento | Recibido o Enviado; revisión o nulo ante ambigüedad. |
| fecha_documento | Fecha efectiva: original identificada o fecha de subida como respaldo, en YYYY-MM-DD. |
| comunidad | Comunidad/localidad normalizada o nulo cuando no se pueda determinar. |
| tipo_documental | Oficio, según la decisión institucional confirmada. |
| numero_documento | Identificador literal original o nulo si no existe evidencia. |
| resumen | Descripción fiel de hasta 40 palabras; nulo o revisión si no puede producirse con fundamento. |

La fecha efectiva de un documento registrado tiene fecha de subida disponible para respaldo. El sistema conservará internamente si la fecha original quedó sin identificar. Los diagnósticos, puntuaciones, evidencias, remitente, destinatario y asunto no deben añadirse silenciosamente a este JSON público.

Actualmente hay diez campos y una exportación ampliada para evaluación. La transición propuesta conserva los datos útiles internos y separa contratos; no elimina de manera automática campos, revisiones ni archivos existentes. Esa adaptación todavía debe implementarse.

### 7.4 Identificador visible

El plan propone `GADIM-AAAA-MMDD-COMUNIDAD-COMISION-SECUENCIAL`, manteniendo el número original del oficio como metadato independiente. El código actual puede incorporar también ese número original. Los códigos de comisión actuales incluyen PIN y EPR, mientras el plan propone POL y ECO; también hay diferencias en los códigos de localidad ausente.

La compatibilidad, el catálogo final y la migración de identificadores deben acordarse antes del cambio. Se mantendrá la fecha de subida como respaldo cuando falte la fecha documental. Ningún cambio del código visible debe alterar la identidad interna ni romper enlaces.

## 8. Tecnologías y papel de cada componente

| Tecnología | Uso en el producto | Situación |
| --- | --- | --- |
| PHP / Laravel | Aplicación principal, autenticación, validación, persistencia, cola y servicios. | PHP 8.2.12 y Laravel 12.70.0 verificados localmente. |
| Blade / JavaScript | Interfaz actual, formularios y visor interactivo. | En uso; no se plantea sustituirlos por React o Vue. |
| Bootstrap 5 / visor PDF existente | Componentes visuales y consulta de originales. | Recursos locales existentes; ampliar la interfaz conservando su estructura. |
| PostgreSQL | Registros, textos, relaciones, revisiones y consultas. | Base del proyecto; PostgreSQL 18.6 según la documentación local, a verificar en despliegue. |
| Python 3.12.10 | Procesamiento, OCR, análisis de imágenes y métricas. | En uso en entorno virtual separado de PHP. |
| FastAPI / Uvicorn | API interna local y ejecución del servicio Python. | FastAPI 0.143.1 y Uvicorn 0.54.0 en requisitos principales. |
| PyMuPDF | Lectura de páginas PDF, extracción digital y renderizado cuando haga falta. | 1.28.2 en el entorno principal. |
| Tesseract OCR / español | Motor principal de reconocimiento óptico. | Integrado; 5.5.3 según la documentación local. |
| OpenCV / Pillow / NumPy | Geometría, preprocesamiento selectivo y advertencias de captura. | 5.0.0.93 headless / 12.3.0 / 2.5.4 en el entorno principal. |
| Ollama / modelos Qwen | Análisis generativo local existente: extracción, clasificación y resumen. | Configuración con qwen2.5:1.5b y qwen3.5:4b; uso efectivo depende de configuración y modelos locales disponibles. |
| Sentence Transformers | Embeddings para comparar competencias, referencias y consultas. | Previsto; modelo y versiones deben seleccionarse experimentalmente. |
| pgvector | Almacenamiento y consulta de vectores dentro de PostgreSQL. | Previsto; instalación y compatibilidad todavía deben comprobarse. |
| Chart.js | Gráficos descriptivos en el navegador. | Previsto; se servirá localmente para uso sin CDN. |
| jiwer | Cálculo reproducible de CER y WER. | 4.0.0 integrado. |
| PHPUnit / pytest | Pruebas de aplicación y procesamiento. | En uso; no demuestran por sí solas exactitud documental institucional. |

Los números reflejan el corte documental y los archivos inspeccionados; no son una recomendación de soporte indefinido. Las dependencias y revisiones mantenidas se comprobarán antes del despliegue definitivo.

### 8.1 Tecnologías previstas y decisiones abiertas

Sentence Transformers ofrece modelos de representación de texto; su elección requiere experimentar sobre la tarea y los recursos disponibles [F4]. Se evaluará un modelo multilingüe compacto para español. No se ha fijado una arquitectura, tamaño, número de dimensiones o modelo ganador.

pgvector permite búsqueda por similitud en PostgreSQL [F5]. Se evaluará primero el comportamiento con el volumen real; no se presupone que un índice aproximado sea necesario para una colección pequeña. Chart.js permitirá representar agregaciones obtenidas de la base, sin generar datos de actividad artificial [F6].

### 8.2 Opción de IA externa existente

El repositorio incluye un proveedor Gemini seleccionable. Su presencia se documenta porque forma parte del código actual, pero no se define como dependencia necesaria del producto local. La funcionalidad esencial deberá operar sin servicios comerciales de IA. No se presupone que disponer del código signifique que exista una clave configurada o que su uso esté autorizado para documentos institucionales.

## 9. Estrategia de extracción digital y OCR

### 9.1 Selección por página

Cada página se analiza de forma independiente. Si contiene texto digital utilizable, se extrae directamente con PyMuPDF. Se revisan cantidad, caracteres, distribución y presencia de imágenes para no aceptar como correcta cualquier capa de texto. Una página escaneada o con capa insuficiente se renderiza y pasa a OCR.

La decisión no se toma una sola vez para todo el PDF: un documento mixto puede contener páginas digitales y escaneadas. El sistema debe conservar qué método se utilizó y el orden de las páginas. PyMuPDF y Tesseract atienden funciones distintas: extracción de contenido digital frente a reconocimiento de caracteres en imágenes.

### 9.2 Preprocesamiento y captura

El preprocesamiento existente aplica operaciones selectivas: orientación, inclinación leve, contraste, escala de grises, ruido, binarización opcional y ampliación acotada. Hay mecanismos de compensación de iluminación y recuperación regional en diseños reconocidos.

Se incorporaron advertencias heurísticas de oscuridad, desenfoque, iluminación desigual y posible perspectiva. Se analizan copias reducidas; no se certifica legibilidad ni se mide exactitud con esas señales. El detector de contornos descarta casos ambiguos o bordes incompletos. No rectifica perspectiva ni recorta el original. Los criterios requieren calibración con fotografías institucionales.

### 9.3 Motores y lecturas independientes

Tesseract es el motor de OCR del sistema.

El contrato interno deberá identificar motor, versión, configuración, página, texto, regiones, tiempo e indicadores disponibles. La selección no se basará únicamente en confianza; las escalas de motores distintos no se considerarán equivalentes. Comparar dos motores no significa mezclar automáticamente sus palabras.

Ya se conservan parejas de relecturas de firmas con coordenadas, texto previo y discrepancias. Si hay contradicción se conserva la lectura previa para revisión. Una coincidencia entre motores o modelos tampoco garantiza que la palabra sea correcta: ambos pueden coincidir en un error.

### 9.4 Reconstrucción y revisión

La reconstrucción organiza encabezados, cuerpo, listas, párrafos, firmantes y tablas sencillas cuando la geometría lo permite. Debe evitar unir zonas distintas o completar nombres, números y correos sin evidencia. Los originales y las lecturas previas permiten revisar exclusiones o cambios de formato.

Se distinguirán errores de reconocimiento de errores de orden o reconstrucción. Las firmas manuscritas y sellos se conservan visualmente, pero eso no implica que el sistema interprete su autenticidad o lea de forma fiable su contenido manuscrito.

## 10. Estrategia de metadatos, clasificación y resumen

### 10.1 Separación de tareas

Extraer metadatos no es lo mismo que clasificar comisiones. Fechas y números exigen localizar evidencia literal; comisión y movimiento requieren interpretar relaciones y propósito administrativo; el resumen debe condensar hechos sin añadirlos.

El diseño combinará reglas justificadas, modelos locales y catálogos. El contrato y las validaciones de Laravel servirán para aceptar una estructura válida; la revisión humana y las evaluaciones determinarán si el contenido es correcto. Un JSON válido no demuestra fidelidad.

### 10.2 Análisis local existente

El clasificador actual usa Ollama y modelos configurados de la familia Qwen, con reglas e instrucciones específicas y ejecución por etapas. Conserva intentos, respuestas, versiones y tiempos. El límite configurado de texto local es de 14.000 caracteres; los documentos extensos requieren una estrategia adicional, no recortes silenciosos de contenido.

No se puede afirmar que el clasificador actual ya utilice embeddings, pgvector o un entrenamiento supervisado con la base institucional. Tampoco se debe describir una modificación de instrucciones como si fuera reentrenar el modelo.

### 10.3 Clasificación semántica prevista

Se priorizará el texto corregido o validado. Si se usa texto automático por ausencia de corrección, su procedencia deberá quedar identificada. El sistema representará fragmentos relevantes y los comparará con competencias oficiales y ejemplos confirmados.

Se evaluarán reglas simples, similitud con competencias, similitud con ejemplos y una combinación controlada. La decisión debe considerar el propósito administrativo: una palabra como agua, maquinaria o invitación no basta por sí sola para escoger una comisión. Cuando las candidatas estén próximas o la evidencia sea insuficiente, el documento se marcará para revisión.

La selección del modelo, la combinación de evidencias y los umbrales se ajustarán con datos separados del conjunto final. Se registrarán versión del modelo, versión de referencias, texto utilizado y candidatas. El objetivo no es ocultar la ambigüedad, sino hacerla revisable.

### 10.4 Resumen

El producto objetivo generará un resumen de hasta 40 palabras que identifique el asunto y la acción principal, considerando todas las páginas relevantes. La implementación actual permite resúmenes más extensos; el límite del plan todavía necesita adaptación.

En documentos extensos se evaluará procesamiento por fragmentos y una síntesis posterior que conserve evidencia. No se aceptará truncar el texto a la primera página ni completar hechos para obtener una redacción más natural. Se revisarán fidelidad, omisiones importantes y afirmaciones no sustentadas.

### 10.5 Correcciones y actualización

Antes del archivo, el administrador revisa comisión, movimiento, fecha, comunidad, número y resumen mediante el formulario de metadatos existente. Al pulsar «Guardar», los datos válidos determinan la carpeta de destino. Después del archivo, la edición y el cambio de ubicación quedan reservados al administrador. El rol de consulta no tiene acciones de escritura. Se conservan sugerencias, correcciones y autor; una corrección solo se incorpora como referencia bajo las reglas del conjunto de datos.

Actualizar referencias o regenerar embeddings no equivale a reentrenar el modelo neuronal. Los cambios se evaluarán para detectar efectos adversos y no se incorporarán documentos de prueba final al ajuste sin declarar una nueva ronda experimental.

## 11. Estrategia de búsqueda documental

### 11.1 Búsqueda estructurada y textual

La búsqueda normal recuperará documentos únicamente mediante código generado, comisión, movimiento, fecha, comunidad, tipo documental, número documental y resumen. No buscará dentro del texto OCR completo. La recuperación sobre el contenido se ofrecerá mediante la modalidad inteligente, combinable con filtros de metadatos dentro del mismo explorador.

Las consultas deben utilizar campos normalizados y conservar filtros al paginar. No se requiere mover archivos entre carpetas para que aparezcan bajo una comisión.

### 11.2 Búsqueda semántica

El operador podrá escribir consultas como «solicitudes de maquinaria para mejorar las vías» o «oficios relacionados con riego». Se representará la consulta y se buscarán fragmentos próximos en el espacio semántico. El resultado será una lista de evidencias documentales, no una respuesta generada presentada como hecho.

Los documentos extensos se dividirán en fragmentos que conserven página, revisión de texto y vínculo al original. El tamaño y posible solapamiento se decidirán mediante evaluación. Al corregir el texto se deberá actualizar o invalidar su índice para evitar resultados basados en una versión obsoleta.

### 11.3 Presentación y evaluación

Cada resultado mostrará documento, comisión, fecha, número o código y fragmento relevante. Se evaluarán relevancia, omisiones, resultados incorrectos y tiempo de respuesta usando consultas institucionales y juicios humanos. Podrán utilizarse indicadores como precisión entre los primeros k resultados y recuperación, si el conjunto de relevancias permite calcularlos.

La búsqueda semántica y la clasificación pueden reutilizar infraestructura de embeddings, pero cumplen objetivos diferentes: recuperar evidencias frente a proponer una categoría administrativa. Deben evaluarse por separado.

## 12. Interfaz y experiencia del operador

La navegación implementada desde el 8 de noviembre de 2026 comprende Panel principal, Registrar documento, Gestión documental, Documentos de referencia, Estadísticas, Configuración, Historial de actividad y Perfil, con cierre de sesión. Registrar documento aloja la carga, seguimiento y revisión inicial existentes. Configuración reúne ajustes de IA, gestión de cuentas y roles, catálogos y registro versionado de competencias; los parámetros OCR se muestran en modo de lectura. El explorador, las estadísticas y el historial consultan registros reales según los permisos. Documentos de referencia permite confirmar, versionar, retirar y exportar ejemplos revisados. Estadísticas incorpora gráficos, filtros y distribuciones por comunidad y periodo, además de los estados globales del procesamiento. Las competencias oficiales reales deben incorporarse y validarse antes de avanzar a su consumo por IA.

La revisión posterior y las dos modalidades de búsqueda pertenecen a Gestión documental, sin entradas duplicadas en el sidebar. El archivo muestra carpetas visuales por comisión, Recibidos y Enviados, con pendientes accesibles y papelera recuperable, sin utilizar servicios de Google ni mover físicamente los originales. Las carpetas, permisos por rol y catálogos administrables ya están implementados; la búsqueda inteligente inicial ya está integrada con filtros y evidencias por página; su evaluación de relevancia institucional y ampliación de escala siguen pendientes.

La revisión central presenta el original a un lado y el texto con sus observaciones al otro. Las lecturas regionales muestran texto previo y alternativas cuando existen. Las correcciones se guardan por separado y se distingue lo sugerido de lo confirmado. Los controles de zoom, páginas, rotación visual y reprocesamiento deben completar el alcance de la fase sin confundir un cambio visual con una modificación del original.

Las carpetas virtuales tendrán las comisiones institucionales y, dentro de cada una, Enviados y Recibidos. Solo contienen documentos archivados mediante «Guardar» después de la revisión humana de metadatos. Los registros pendientes permanecen en el flujo de revisión. La papelera recuperable es una vista administrativa separada; los documentos eliminados no aparecen en carpetas, búsquedas ni descargas del archivo activo para el rol de consulta.

Se priorizan etiquetas comprensibles, estados visibles, errores recuperables y confirmación de operaciones sensibles. Se evaluarán uso mediante teclado, legibilidad, estados de espera y comprensión por parte del operador. No se declarará accesibilidad certificada sin evaluarla.

## 13. Seguridad, privacidad, auditoría y respaldos

Los originales se almacenan fuera del directorio público. Laravel sirve los archivos mediante rutas autenticadas con controles de ruta e integridad. Las cargas se validan por formato, contenido y tamaño; los formularios y operaciones utilizan los mecanismos de protección de Laravel.

La API Python dispone de autenticación interna y restricción local. Los límites de páginas, píxeles, texto y tiempo reducen el consumo descontrolado. El almacenamiento de PDF completos como binarios en PostgreSQL no forma parte del diseño: la base conserva referencias, hashes y contenido textual.

La autorización se comprobará en el servidor para cada operación. El rol de consulta no podrá editar, mover, eliminar ni restaurar, aunque invoque directamente una ruta. La auditoría registrará actor, fecha, operación y valores previos y nuevos en guardados, correcciones, movimientos entre comisiones, eliminaciones recuperables y restauraciones. Los registros técnicos existentes todavía no equivalen a una auditoría integral. Los prompts y respuestas con texto institucional se conservan como información privada.

Los respaldos deberán incluir PostgreSQL, archivos originales y derivados necesarios y configuración indispensable. Se definirá periodicidad, conservación, destino externo al servidor y responsables. Debe comprobarse la restauración conjunta de base y archivos en un entorno separado. El plazo máximo de pérdida aceptable y el tiempo objetivo de recuperación requieren acuerdo institucional; no se han fijado cifras.

## 14. Rendimiento, operación local y despliegue

### 14.1 Restricción de recursos

El servidor previsto tiene Ryzen 3 3250U, 12 GB de RAM instalada y almacenamiento SSD/HDD. El equipo inspeccionado coincide en procesador; Windows informa aproximadamente 9,9 GiB de memoria física visible. La capacidad libre efectiva debe verificarse al desplegar y no se confunde con la RAM instalada.

Se priorizarán modelos compactos, concurrencia limitada, procesamiento por página, liberación de temporales y tareas en segundo plano. No se ejecutarán simultáneamente todos los motores y modelos por documento. Las pruebas deben registrar memoria y tiempos con documentos representativos, no extrapolar una muestra pequeña a cientos de páginas.

### 14.2 Operación sin servicios comerciales

Los componentes esenciales operarán localmente después de preparar dependencias y modelos. La descarga inicial y actualizaciones pueden requerir Internet. Interfaz, visor y gráficos se servirán localmente para no depender de CDN durante la operación institucional.

El funcionamiento local de extremo a extremo con la red físicamente desconectada todavía deberá comprobarse.

### 14.3 Windows y Ubuntu

Windows es el entorno de desarrollo verificado. Para Ubuntu se preparará una instalación con versiones compatibles de PHP, PostgreSQL, Python, Tesseract y español; un servidor web apuntará exclusivamente al directorio público de Laravel. Los trabajadores y servicios deberán reiniciarse de manera controlada mediante el gestor del sistema.

Se separarán configuración, secretos, originales, derivados y respaldos. Las rutas y lanzadores Windows no se copiarán literalmente como procedimientos Linux. No se ha realizado ni certificado todavía un despliegue Ubuntu.

## 15. Evaluación técnica, experimental e institucional

### 15.1 Tres niveles de verificación

**Pruebas de software:** comprueban rutas, validaciones, formatos, errores, límites, persistencia y conservación. **Evaluación documental:** mide la fidelidad de OCR, metadatos, clasificación y búsqueda frente a referencias verificadas. **Validación institucional:** estudia si los usuarios pueden realizar tareas útiles con claridad y tiempos aceptables.

Aprobar pruebas de software no demuestra que el OCR sea exacto sobre documentos nuevos ni que el clasificador tenga una tasa de acierto institucional determinada.

### 15.2 Diseño del conjunto documental

Se reunirán muestras reales diversas: PDF digitales y escaneados, fotografías, páginas múltiples, firmas, sellos y diseños complejos. Los responsables verificarán las transcripciones y etiquetas. Se registrará qué documentos participaron en ajustes previos para no presentarlos como evaluación independiente.

Los conjuntos de referencia, ajuste y prueba final se separarán a nivel documental y con control de versiones o duplicados cercanos. La diversidad importa más que acumular copias del mismo formato. Se conservará procedencia y criterios de inclusión.

### 15.3 Indicadores

| Capacidad | Indicadores previstos | Referencia necesaria |
| --- | --- | --- |
| OCR | CER, WER, omisiones, tiempo y memoria. | Transcripción humana cotejada con el original. |
| Datos críticos | Exactitud de nombres, fechas originales, números y cantidades. | Valores anotados y verificados. |
| Comisiones | Exactitud, precisión, recall, F1 por comisión, matriz de confusión y tasa de revisión. | Etiqueta institucional confirmada. |
| Metadatos | Corrección por campo, valores ausentes, revisión y afirmaciones sin evidencia. | Ficha humana validada. |
| Resumen | Fidelidad, cobertura de la acción principal, omisiones y límite de 40 palabras. | Revisión humana con criterios explícitos. |
| Búsqueda | Relevancia de resultados, precisión/recuperación cuando sean calculables y latencia. | Consultas y juicios de relevancia. |
| Operación | Tiempo por página/documento, memoria máxima, fallos y recuperación. | Escenarios y registros reproducibles. |
| Usabilidad | Tareas completadas, tiempo, errores y comprensión/satisfacción. | Sesiones con usuarios y protocolo definido. |

La fecha de subida utilizada como respaldo no debe contabilizarse como acierto al extraer la fecha original. Asimismo, fijar el tipo documental en Oficio es una regla de negocio, no un clasificador multiclase cuya exactitud deba presentarse como logro de IA.

### 15.4 Comparaciones y aceptación

Se compararán Tesseract actual, variantes de preprocesamiento y estrategias híbridas justificadas. Para clasificación se compararán reglas y enfoques semánticos con las mismas particiones.

Los umbrales de aceptación de calidad y rendimiento se fijarán después de obtener una línea base y acordar prioridades con la institución. No se prometen porcentajes de exactitud ni tiempos máximos finales antes de medirlos. Una mejora requiere resultados cuantitativos y revisión de sus efectos sobre datos críticos.

## 16. Estado real y evidencias disponibles

| Área | Estado al corte documental |
| --- | --- |
| Aplicación Laravel/Blade y autenticación | Implementadas en el prototipo. |
| Carga privada, hashes y documentos compuestos | Implementados; conservar y armonizar reglas pendientes. |
| Extracción PyMuPDF y Tesseract | Integradas, con tratamiento por página y pruebas. |
| Revisión y referencias humanas | Implementadas, con historial y métricas CER/WER. |
| Lecturas regionales de firmas | Implementadas con resultados independientes y discrepancias. |
| Avisos de calidad y posible perspectiva | Implementados como heurísticas, sin calibración institucional ni rectificación automática. |
| Análisis local Ollama y metadatos | Existentes, con reglas y ejecución por etapas; requieren adaptación al contrato objetivo. |
| Competencias oficiales estructuradas | Registro versionado con fuente, ubicación, vigencia y responsable implementado; carga y validación institucional y consumo por IA pendientes. |
| Base de referencias con particiones controladas | Catálogo versionado, procedencia, separación de conjuntos, hashes y grupos, retirada/reactivación y exportación implementados. Consumo por IA y similitud aproximada pendientes. |
| Embeddings y pgvector | Embeddings locales de EmbeddingGemma y vectores JSON en PostgreSQL implementados para búsqueda; pgvector y Sentence Transformers no están instalados por esta entrega. |
| Carpetas virtuales y filtros | Implementados por comisión y movimiento, con archivo al Guardar, permisos, pendientes y papelera recuperable. |
| Búsqueda normal y estadísticas | Búsqueda por metadatos y estadísticas básicas por comisión/movimiento implementadas. Búsqueda semántica inicial implementada con EmbeddingGemma en Ollama local, vectores JSON en PostgreSQL y similitud coseno exacta, con filtros, procedencia y página del fragmento. pgvector y evaluación de relevancia institucional pendientes; véase [búsqueda inteligente](BUSQUEDA-INTELIGENTE.md). |
| Respaldos y restauración integral | Pendientes de definición y validación. |

La entrega del archivo, roles y papelera aprobó 192 pruebas y 1327 aserciones tanto en SQLite como en PostgreSQL de pruebas, además de un recorrido funcional en Chrome con datos sintéticos aislados.

## 17. Hoja de ruta y dependencias entre fases

| Fase | Entregable principal | Dependencia o condición de avance |
| --- | --- | --- |
| 1. Digitalización | Extracción y revisión fiables; motores alternativos experimentales. | Conservar original, lecturas y errores; validar cada bloque. |
| 2. Evaluación OCR | Protocolo, referencias y comparación reproducible. | Contar con muestras diversas y transcripciones verificadas. |
| 3. Competencias | Catálogos y fuentes institucionales versionadas. | Disponer del documento oficial y validación del GAD. |
| 4. Referencias | Ejemplos confirmados y particiones controladas. | Definir procedencia y separación de conjuntos. |
| 5. Metadatos | Contrato público de siete campos y validación. | Respetar las reglas Oficio y fecha de subida como respaldo. |
| 6. Clasificación semántica | Comparación de competencias y ejemplos con evaluación. | Calidad de texto, referencias y protocolo independiente. |
| 7. Mejora controlada | Correcciones trazables e incorporación evaluada a referencias. | Evitar sobrescritura y contaminación del conjunto final. |
| 8. Identificador | Política y catálogos definitivos, unicidad e historial. | Acordar transición desde los códigos existentes. |
| 9. Organización | Archivo por comisión, Enviados/Recibidos y papelera recuperable. | Roles administrador/consulta, archivo al Guardar y metadatos confirmados. |
| 10. Búsqueda | Recuperación textual/semántica con fragmentos y evidencia. | Texto versionado, fragmentación e índices actualizables. |
| 11. Estadísticas | Panel descriptivo con datos reales y filtros. | Definir métricas y fecha utilizada en cada indicador. |
| 12. Operación segura | Auditoría, respaldos y restauración. | Seguridad básica desde todas las fases, no solo al final. |
| 13. Validación integral | Resultados técnicos y evaluación con usuarios. | Protocolo, evidencias y criterios acordados. |

No es una instrucción de reconstruir componentes existentes ni una secuencia de aprobación automática. La evaluación independiente de OCR continúa pendiente. La entrega del 8 de noviembre implementa el núcleo de la fase 9 con roles, archivo confirmado, carpetas, edición, previsualización y papelera, con filtros visibles e invitaciones independientes confirmadas como Oficio. Incluye búsqueda normal de la fase 10, estadísticas básicas de la fase 11 e historial documental de la fase 12. El catálogo técnico de referencias está implementado, pero requiere incorporación y validación de ejemplos institucionales. La búsqueda semántica inicial ya funciona; clasificación semántica con competencias/referencias, evaluación independiente y operación integral siguen pendientes; no se considera terminado todo el plan.

## 18. Decisiones pendientes y límites del alcance

Deben resolverse de manera explícita: el documento oficial de competencias; el contrato público de siete campos frente a los diez actuales; la adaptación del resumen a 40 palabras; los códigos definitivos y su migración; el modelo de embeddings y sus umbrales; la configuración de pgvector; el protocolo de partición documental; la política de respaldo/restauración y los criterios finales de aceptación.

Son decisiones técnicas e institucionales pendientes, no hechos que puedan presentarse como implementados. No impiden describir el producto objetivo: una plataforma local de gestión documental con digitalización, revisión, organización, clasificación asistida y recuperación de información.

## 19. Delimitación para el estado del arte

### 19.1 Objeto de estudio

El objeto es la gestión y recuperación de documentos institucionales con asistencia de extracción y análisis de texto en un entorno local de recursos limitados. La búsqueda bibliográfica debe relacionar necesidades del dominio, métodos, recursos, revisión humana y evaluación; no limitarse a explicar qué es cada biblioteca.

El aporte previsto es la integración y evaluación de estas capacidades en el contexto documental del GAD. La originalidad académica debe establecerse contrastando trabajos previos; no se afirma haber inventado OCR, embeddings o un nuevo modelo de aprendizaje.

### 19.2 Ejes de revisión bibliográfica

| Eje | Qué estudiar | Relación con el proyecto |
| --- | --- | --- |
| Gestión documental institucional | Captura, descripción, organización, trazabilidad, acceso y conservación. | Define funciones del archivo y necesidades del operador. |
| Extracción y OCR | PDF digital frente a escaneado; Tesseract, orden de lectura y documentos mixtos. | Fundamenta M03 y sus comparaciones. |
| Captura y preprocesamiento | Iluminación, desenfoque, geometría, sellos, fotografías y riesgos de degradación. | Fundamenta advertencias y correcciones selectivas. |
| Evaluación OCR | CER/WER, datos críticos, conjuntos independientes y normalización. | Evita confundir confianza con exactitud. |
| Extracción y resumen | Metadatos con evidencia, modelos locales, validación estructurada y fidelidad. | Fundamenta M08 y revisión humana. |
| Clasificación documental | Reglas, supervisión, representaciones semánticas, pocos ejemplos y ambigüedad. | Fundamenta las comisiones y M09. |
| Recuperación semántica | Embeddings de fragmentos, similitud, índices vectoriales y evaluación de relevancia. | Fundamenta M12. |
| Intervención humana | Correcciones, procedencia de etiquetas y mejora controlada. | Fundamenta M04, M07 y M10. |
| Operación local | CPU, memoria, latencia, privacidad, uso sin servicios externos y mantenimiento. | Delimita viabilidad de la arquitectura. |
| Evaluación con usuarios | Usabilidad y utilidad en tareas institucionales concretas. | Fundamenta validación del producto. |

### 19.3 Preguntas que puede orientar la investigación

¿Qué métodos conservan mejor nombres, fechas y números en fotografías y escaneos reales? ¿Cuándo el preprocesamiento mejora o empeora esos datos? ¿Cómo combinar competencias oficiales y pocos ejemplos para proponer comisiones sin forzar casos ambiguos? ¿Qué aporta la búsqueda semántica frente a filtros y palabras? ¿Cómo influye la revisión humana en calidad y uso del archivo?

Estas preguntas delimitan la revisión y posibles experimentos; no constituyen hipótesis ya aprobadas ni resultados demostrados.

### 19.4 Matriz sugerida para analizar trabajos relacionados

Registrar por estudio: referencia verificable, año, dominio y país, tipos de documentos, idioma, tamaño y procedencia del conjunto, método, herramientas/modelos, hardware, métricas, separación entre ajuste y prueba, resultados, revisión humana, limitaciones y relación concreta con el GAD.

Se deben distinguir artículos científicos, tesis, documentación de fabricantes y evidencia propia. Las páginas oficiales de herramientas ayudan a describir implementación y requisitos, pero no sustituyen estudios comparativos independientes. No se inventarán referencias ni se trasladarán tasas publicadas sobre otros conjuntos como si fueran resultados del proyecto.

Términos iniciales de búsqueda: gestión documental inteligente, institutional document management, Spanish OCR scanned documents, mobile document image quality, Tesseract OCR evaluation, semantic document classification, human-in-the-loop document processing y semantic information retrieval. Los criterios temporales y de inclusión deben definirse con el alcance académico.

### 19.5 Texto base para presentar el proyecto

Se propone una plataforma web de gestión documental para el GAD Parroquial Rural de Imantag, orientada al registro, conservación, organización y recuperación de documentación institucional. La solución combinará extracción de texto digital y reconocimiento óptico de caracteres, revisión humana, normalización de metadatos y clasificación asistida por comisiones. Incorporará progresivamente búsqueda semántica y estadísticas descriptivas, con procesamiento local y evaluación de calidad y rendimiento sobre documentos institucionales. La arquitectura utiliza Laravel y PostgreSQL para la aplicación y persistencia, y servicios Python para el procesamiento documental, conservando originales y trazabilidad de resultados.

Este párrafo describe la propuesta global. Si se utiliza para describir resultados obtenidos, debe reescribirse diferenciando los componentes implementados de los pendientes.

## 20. Glosario y fuentes de consulta

**OCR:** reconocimiento de caracteres a partir de imágenes. **Extracción digital:** recuperación del texto ya codificado en un PDF. **Preprocesamiento:** transformación controlada de una copia para facilitar lectura. **Metadatos:** campos que describen el documento. **Embedding:** representación numérica del contenido para comparar similitud. **Búsqueda semántica:** recuperación por relaciones de significado, además de coincidencias literales. **CER/WER:** tasas de error de caracteres y palabras frente a una referencia. **Clasificación:** asignación o propuesta de una categoría. **Referencia humana:** anotación verificada contra el original. **Trazabilidad:** posibilidad de reconstruir procedencia y cambios. **Cola:** mecanismo para ejecutar tareas fuera de la petición web. **Carpeta virtual:** agrupación mediante consultas, sin necesidad de mover el original.

### Fuentes del proyecto

El plan maestro proporcionado por el usuario y sus decisiones expresas fijan el alcance. El estado actual se contrastó con rutas, servicios, modelos, migraciones, configuración y requisitos del repositorio. Evidencias locales principales: `docs/LECTURA-REGIONAL-OCR.md`, `docs/CALIDAD-CAPTURA.md`, `docs/CLASIFICACION-IA-LOCAL.md`, `docs/EJECUCION.md`, `laravel/composer.lock` y `procesamiento/requirements.txt`.

### Fuentes técnicas oficiales

- [F1] Laravel 12, documentación: https://laravel.com/docs/12.x
- [F2] PyMuPDF y Tesseract: https://pymupdf.readthedocs.io/ y https://tesseract-ocr.github.io/tessdoc/
- [F4] Sentence Transformers, selección de modelos y necesidad de experimentación: https://www.sbert.net/docs/sentence_transformer/pretrained_models.html
- [F5] pgvector, extensión de búsqueda vectorial para PostgreSQL: https://github.com/pgvector/pgvector
- [F6] Chart.js, documentación: https://www.chartjs.org/docs/latest/
- [F7] Ollama, salidas estructuradas: https://docs.ollama.com/capabilities/structured-outputs
- [F8] FastAPI y PostgreSQL: https://fastapi.tiangolo.com/ y https://www.postgresql.org/docs/
- [F9] jiwer, documentación: https://jitsi.github.io/jiwer/

F3–F6 se consultaron para esta consolidación; las demás se incluyen como puntos oficiales de consulta y no como referencias bibliográficas ya revisadas exhaustivamente. No se cita ninguna de ellas como evidencia de una tasa de acierto institucional.
