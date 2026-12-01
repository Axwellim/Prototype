# Estadísticas documentales

Ampliación del sidebar, 8 de noviembre de 2026. Disponible en **Estadísticas** para administradores. Consulta no puede acceder mediante la navegación ni solicitudes directas.

## Archivo confirmado

La pantalla agrupa documentos activos archivados después de la confirmación humana. Los documentos en papelera y los que todavía no tienen registro de archivo se excluyen de estas distribuciones.

- Filtros combinables por fecha documental efectiva, comisión, comunidad (incluida Sin comunidad) y movimiento Recibido/Enviado.
- Tabla por comisión y movimiento y gráfico de cantidades por comisión.
- Distribución por comunidad, con gráfico, tabla y enlaces al archivo con los mismos filtros.
- Agrupación mensual o anual por fecha documental, con gráfico y tabla.
- Distribución por tipo documental; la política institucional conserva Oficio.
- Acceso al explorador para consultar los documentos comprendidos en el total filtrado.

Se utiliza `archivos_documentales.fecha_documento`: al confirmar metadatos, la ausencia de fecha se resuelve con la fecha de carga, según la política existente. La agrupación no usa la fecha de modificación ni la fecha en que se abrió Estadísticas.

Todas las distribuciones del archivo se obtienen de un mismo conjunto agregado. No se une el historial de revisiones, para que guardar varias correcciones no multiplique el conteo del documento. Los datos proceden de PostgreSQL; no se generan ejemplos para llenar gráficos vacíos.

La vista temporal muestra hasta los últimos 24 periodos con registros, en orden ascendente. Indica los periodos anteriores omitidos; los periodos vacíos no se listan y no se representan como mediciones adicionales. Las fechas o la agrupación anual permiten consultar periodos anteriores. El total general conserva todos los documentos filtrados, aunque la vista temporal tenga ese límite.

## Estado operativo global

Pendientes de archivo y papelera son totales globales, separados del periodo documental y del resto de filtros del archivo. Se encuentran en un apartado desplegable independiente, identificado como estado general sin filtros. Las tarjetas principales muestran únicamente el total encontrado, los recibidos y los enviados del subconjunto filtrado.

El apartado de procesamiento muestra los documentos activos por estado de extracción: espera, procesamiento, extracción terminada y error. Las invitaciones independientes, que no pasan por OCR, se cuentan aparte. Para los documentos normales con extracción terminada se muestran además los estados de metadatos y clasificación, distinguiendo propuestas, confirmaciones, IA desactivada, cola y errores. Un OCR terminado no se interpreta como archivo confirmado ni como clasificación correcta. Los indicadores de distintas etapas no se suman entre sí.

## Implementación y comprobación

`EstadisticasDocumentales` realiza las consultas; el controlador valida los filtros y devuelve la vista con `Cache-Control: private, no-store`. Blade y **Chart.js 4.6.1** muestran barras verticales por comisión, comunidad y periodo. La biblioteca UMD y su licencia MIT se sirven desde `public/vendor/chartjs`, sin peticiones a CDN durante el uso. Se conservan los datos calculados en servidor, las tablas y los filtros existentes. Los gráficos requieren JavaScript; las tablas y un aviso de respaldo permanecen disponibles si se desactiva JavaScript o falla la biblioteca. Los canvas tienen nombre accesible y texto alternativo; las escalas numéricas empiezan en cero y usan cantidades enteras. No requiere migraciones ni reiniciar los servicios.

Pruebas específicas: concordancia entre distribuciones, revisiones sin duplicados, combinación de filtros, enlace al archivo, ausencia de comunidad, fecha de carga como respaldo, agrupación anual, límite de periodos, papelera, estados de procesamiento, permisos y validación. Chrome se comprueba con documentos sintéticos en una base SQLite separada: escritorio y móvil, filtros, gráficos, estado vacío, enlace al archivo, funcionamiento sin JavaScript y acceso restringido.

Resultado: suite completa de **232 pruebas y 1756 aserciones**, aprobada tanto en SQLite en memoria como en PostgreSQL de pruebas. Chrome pasó a 1440 y 390 píxeles, sin errores JavaScript ni desbordamiento horizontal de la página. El servidor sintético se detuvo al finalizar.

Comprobación posterior de Chart.js: las seis pruebas de estadísticas (88 aserciones) pasan. Chrome comprueba instancias reales de Chart.js y la igualdad entre etiquetas/valores del servidor y los datasets renderizados, filtros, estado vacío, vista móvil, permisos y respaldo con JavaScript desactivado o con la biblioteca bloqueada. El paquete npm 4.6.1 se descargó verificando su integridad SHA-512 contra el registro; la procedencia y el SHA-256 del archivo servido se documentan junto a la biblioteca.

Preferencia visual actualizada: todos los gráficos usan barras verticales. La distribución por comisión distingue recibidos y enviados mediante series apiladas cuando no hay un movimiento seleccionado; con un movimiento seleccionado, muestra únicamente esa serie. La tabla ya no agrega comisiones ajenas a los resultados con ceros.

## Actualización dinámica y alcance de los filtros

Cambiar una fecha, comisión, comunidad, movimiento o agrupación actualiza automáticamente el bloque de resultados mediante una solicitud JSON al mismo controlador autenticado, sin recargar la página. Aplicar conserva esa misma operación y Limpiar restablece filtros y resultados. Sin JavaScript se conserva el formulario GET tradicional.

El bloque muestra un resumen de los filtros efectivamente aplicados. Totales, gráficos, tablas y enlaces al archivo se reemplazan juntos con una única respuesta del servidor. Las instancias Chart.js anteriores se destruyen antes de crear las nuevas. El gráfico de comisión y movimiento suma las mismas series que las tarjetas de recibidos/enviados y su tabla. Los gráficos mantienen cantidades enteras y origen cero.

Durante una consulta se muestra el estado de actualización. Las solicitudes anteriores se cancelan y se comprueba la secuencia antes de presentar la respuesta; una respuesta tardía no reemplaza una selección posterior. Un error conserva el bloque anterior y comunica que siguen mostrándose los últimos filtros aplicados. Los intervalos invertidos se rechazan en navegador y servidor. La URL se actualiza después del éxito y la navegación atrás/adelante vuelve a consultar el estado correspondiente.

Chrome comprueba la actualización sin navegación completa, igualdad de los totales de los datasets con el conjunto filtrado, filtros combinados sin resultados, limpieza, cambios rápidos con respuestas demoradas, recuperación de errores, navegación histórica, móvil y formulario sin JavaScript. Los ensayos usan únicamente la base sintética separada.

La ampliación dinámica aprobó la suite completa con SQLite y PostgreSQL: 234 pruebas y 1783 aserciones. Las ocho pruebas específicas de estadísticas reúnen 115 aserciones. La consulta JSON devuelve exclusivamente el bloque filtrado; los indicadores globales permanecen separados. En vistas temporales recortadas se muestra además cuántos documentos representan los periodos visibles frente al total encontrado.
