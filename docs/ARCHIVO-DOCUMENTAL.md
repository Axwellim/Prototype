# Archivo documental, permisos y trazabilidad

Desarrollo funcional del 8 de noviembre de 2026, posterior a la maquetación del sidebar.

## Ampliación: pendientes del explorador

Se añadieron controles visibles de comisión, movimiento y comunidad, incluida la opción Sin comunidad aplicable. Se combinan con búsqueda normal y fechas. Al alternar cuadrícula/lista se conservan los filtros; Limpiar elimina la consulta, fechas y comunidad, manteniendo carpeta, movimiento y vista actuales.

Las invitaciones independientes, conservadas sin transcripción por elección del usuario, ahora permiten revisar y guardar metadatos desde el explorador y desde su pantalla anterior. Guardar confirma una única ubicación virtual y registra el evento. No genera OCR, no cambia el código ni el hash del original y no crea un segundo registro de metadatos del componente documento. Los adjuntos siguen vinculados a su documento principal y no se convierten automáticamente en otro documento archivado.

El tipo institucional público y las nuevas sugerencias fijas son siempre Oficio, también en este flujo. Las sugerencias históricas que decían Invitación se conservan como evidencia en `evaluacion.automaticos`; no se reescriben en bloque. La confirmación humana se guarda separada con tipo Oficio y fecha de carga como respaldo cuando falta fecha documental.

Se corrigió el formulario que se ocultaba con IA desactivada: el administrador puede introducir metadatos manuales y confirmar el archivo, sin activar IA ni ejecutar solicitudes externas. Los permisos, el control de edición concurrente y los eventos de auditoría siguen siendo los existentes.

Esta ampliación no requiere migraciones ni modificar configuración de OCR o modelos. Se comprobó además en Chrome, con base sintética aislada, a 1440 y 390 píxeles: selección de filtros, persistencia entre vistas, limpieza, confirmación de invitación, visor PDF y consulta de solo lectura; sin errores JavaScript ni desbordamiento horizontal.

Verificación final de la ampliación: **195 pruebas y 1375 aserciones satisfactorias** tanto en SQLite como en PostgreSQL de pruebas. Se añadieron casos para confirmación de invitaciones sin OCR ni cambio de código, conservación de sugerencias históricas, edición con IA desactivada y filtros completos, incluida comunidad nula. La vista móvil se revisó después de terminar la transición de cierre del sidebar.

## Funciones disponibles

Gestión documental consulta carpetas virtuales por las seis comisiones del catálogo y por movimiento Recibido/Enviado. No crea directorios ni mueve originales. Ofrece Todos los documentos, Pendientes y Papelera; cuadrícula/lista; selección, doble clic para abrir, menú contextual y botón de tres puntos; breadcrumbs y navegación mediante enlaces, teclado y controles táctiles.

Al guardar los metadatos mediante el formulario existente se confirma el archivo. Una extracción o predicción automática terminada no archiva por sí sola. Cada documento confirmado tiene una sola ubicación, representada por una fila única en `archivos_documentales`, vinculada al documento y a la revisión humana. La fecha efectiva usa la documental y, si falta, la de carga. El tipo institucional de la revisión es Oficio.

El administrador puede editar metadatos desde el explorador, cambiar comisión/movimiento, abrir la corrección de transcripción existente, descargar, consultar propiedades, enviar a papelera y restaurar. La edición actualiza la ubicación sin cambiar UUID, original o código documental existente. No hay eliminación física ni vaciado definitivo automático. La operación de reintento OCR se ofrece únicamente para estados de error, reutilizando la función existente; no se añade un reprocesamiento libre de documentos completados.

La previsualización usa el PDF normalizado existente, también para fuentes JPG/PNG y cargas compuestas. PDF.js local muestra una página, permite navegar y ampliar/reducir, limita el bitmap y mantiene las rutas protegidas. Las propiedades muestran metadatos confirmados o propuestas cuando un administrador consulta un pendiente.

La búsqueda normal consulta solo código, comisión, movimiento, fecha efectiva, comunidad, tipo, número y resumen; no consulta el texto OCR, nombres de archivo ni otros campos. Admite filtros por comisión, movimiento, comunidad y fechas, y mantiene los parámetros al paginar. La búsqueda semántica continúa pendiente y no se simula con una búsqueda literal.

Estadísticas consulta documentos archivados activos por comisión y movimiento, con filtros por fecha efectiva. Distingue el total del periodo de los pendientes y la papelera globales. Historial de actividad consulta eventos persistidos de archivado, edición, corrección de transcripción, papelera y restauración, mostrando persona, fecha, documento y cambios anteriores/nuevos.

## Permisos

Hay dos roles: `administrador` y `consulta`. Las rutas de carga, registro, revisión técnica, corrección, metadatos, clasificación, comparación de motores, configuración, estadísticas, auditoría, eliminación y restauración exigen administrador. El rol consulta puede acceder al archivo confirmado activo, propiedades, PDF y descarga, pero no a pendientes ni papelera ni a sus archivos mediante URLs directas.

El sidebar se ajusta al rol, pero los permisos se comprueban además en middleware Laravel. Las cuentas anteriores conservan el acceso administrador que ya tenían. Las nuevas cuentas tienen consulta por defecto en la base; el comando de aprovisionamiento permite escoger explícitamente:

```powershell
.\scripts\php.cmd laravel\artisan documentos:crear-operador --rol=consulta
.\scripts\php.cmd laravel\artisan documentos:crear-operador --rol=administrador
```

No existe registro público ni editor web de roles en esta etapa.

## Persistencia e integridad

- Migración `2026_11_08_000001_create_archivo_documental`: rol de usuario; proyección normalizada `archivos_documentales` con clave primaria del documento; tabla `actividades_documentales` con claves foráneas.
- Las revisiones y predicciones siguen separadas. Se preservan sus tablas y el texto OCR original. El guardado usa el control de concurrencia `revision_id` existente y una transacción con bloqueo del documento.
- Corregir la transcripción guarda una versión aparte, conserva el OCR e identifica que los metadatos archivados requieren revisión. No publica automáticamente otra clasificación ni elimina correcciones humanas. No se declara invalidación de embeddings existentes porque no hay índice vectorial implementado.
- El guardado humano sincroniza los campos de consulta en la misma transacción. Corregir o mover no duplica el documento. El código visible se conserva incluso si sus segmentos históricos ya no coinciden con los metadatos corregidos; no se presenta como un reflejo recalculado de su ubicación actual.
- La papelera usa la eliminación lógica existente; restaurar recupera la ubicación previa, el código, los archivos y las revisiones. Los documentos eliminados desde el historial anterior también son recuperables.
- La migración incorpora revisiones humanas anteriores válidas, incluidas las de documentos eliminados para su eventual restauración. En la instalación actual había 57 registros documentales, una cuenta y cero revisiones de metadatos; no se archivaron predicciones automáticamente.
- Se generó y verificó un respaldo privado PostgreSQL antes de aplicar la migración. Se conservaron los conteos anteriores de documentos, usuarios y revisiones. No se ejecutó un reinicio ni reprocesamiento del OCR para instalar el archivo.

## Verificación

- **192 pruebas y 1327 aserciones satisfactorias** tanto en SQLite en memoria como en PostgreSQL de pruebas, ejecutadas separadamente para no compartir simultáneamente los directorios temporales de `Storage::fake`.
- Pruebas específicas: archivo solo por confirmación humana; fecha de carga de respaldo; traslado con código y hash conservados; permisos de lectura/escritura; bloqueo de pendientes y archivos directos para consulta; papelera/restauración; búsqueda sin OCR; filtros; cambios concurrentes; advertencias después de corregir transcripción; agregaciones y eventos de actividad.
- Chrome sobre una instalación de prueba aislada con cuatro documentos sintéticos, dos roles y un PDF de dos páginas. Se verificaron selección/contextual, previsualización real PDF.js y zoom, edición y cambio de carpeta, código estable, papelera/restauración, estadísticas, historial, rol consulta y ausencia de desbordamiento a 390 píxeles. Sin errores JavaScript. Las imágenes de prueba no se añadieron a la base institucional.

## Pendientes que conserva el plan

Actualización posterior: el catálogo de [Documentos de referencia](REFERENCIAS-DOCUMENTALES.md) ya está implementado con versiones, procedencia, conjuntos y exportación; su uso automático por un clasificador semántico sigue pendiente.

Documentos de referencia con procedencia y particiones controladas; búsqueda inteligente; editor visual de usuarios/roles, catálogos y competencias; ampliación de estadísticas por comunidad/periodo; auditoría de otras operaciones y respaldos/restauración integral. La confirmación y el archivo de invitaciones independientes ya están integrados; se conservan sin transcripción y solo se archivan tras revisión humana.
