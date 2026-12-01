# Catálogos institucionales y competencias

Entrega del 8 de noviembre de 2026. Acceso: **Configuración → Administrar catálogos y competencias**. Rutas y escrituras restringidas a administradores; Consulta recibe 403 en solicitudes directas.

## Catálogos

La migración `2026_11_08_000004_create_catalogos_institucionales` incorpora tablas para catálogos, control de concurrencia y versiones de competencias. Inicializa las seis comisiones y once comunidades ya configuradas, con sus nombres y códigos exactos. No modifica documentos, revisiones, códigos ni referencias existentes.

Se pueden agregar comisiones o comunidades y editar sus descripciones orientativas. Los nombres y códigos son identidades permanentes en esta interfaz: no se renombran, eliminan ni recodifican. Una reorganización institucional que necesite esos cambios requiere una migración expresa de las relaciones y reglas existentes. Se valida duplicación de nombre sin distinguir mayúsculas o acentos, código único dentro del mismo tipo y códigos y alias reservados del sistema. Los códigos se admiten entre 2 y 10 caracteres, comenzando con una letra mayúscula.

Las entradas nuevas aparecen en la revisión de metadatos, las carpetas y los filtros. Mover un documento a una comisión nueva o existente conserva su identificador documental previo. La configuración de vocabularios se carga desde la base en cada solicitud autenticada y antes de cada tarea de OCR o clasificación; no se consulta ni modifica el catálogo por página OCR. El trabajador ya fue reiniciado de forma ordenada con la cola vacía para cargar ese mecanismo. En futuras instalaciones se debe reiniciar el trabajador tras desplegar este código; los cambios posteriores de catálogo no requieren reiniciarlo.

Las listas disponibles para el esquema de IA incluyen las entradas del catálogo. Esto no implica que las reglas actuales estén calibradas para comisiones nuevas: la evaluación y adaptación de las decisiones siguen siendo necesarias. Agregar una descripción no la convierte en instrucción para el modelo ni en una atribución oficial.

## Competencias por comisión

Se registra texto, fuente institucional, página/artículo/sección, inicio y eventual fin de vigencia y enlace opcional HTTP/HTTPS. El responsable debe confirmar que cotejó el contenido, su fuente y las fechas. Se conserva su identidad y la fecha de registro. Se admite una fuente física identificada; el sistema no descarga ni certifica el contenido de los enlaces.

Cada guardado agrega una versión publicada o retirada. La primera versión debe ser publicada. Se puede retirar y volver a publicar mediante nuevas versiones; no se sobrescriben las anteriores. La publicación es un estado del registro, no una afirmación automática de vigencia en la fecha actual. Las fechas declaradas se muestran en el historial. Comunidades no admiten competencias.

La versión esperada impide sobrescribir una edición ajena. Una fila de control serializa las modificaciones; en PostgreSQL esto protege la comprobación de duplicados y la numeración de versiones frente a escrituras concurrentes. Los cambios aparecen en Historial de actividad.

**Límite funcional:** estas competencias se conservan para consulta y preparación de la siguiente etapa. Todavía no se utilizan automáticamente en los prompts ni en un clasificador semántico. La relación entre una clasificación y una versión de competencias se implementará cuando se incorpore y evalúe ese consumo. No se afirma que ya exista esa trazabilidad en ejecuciones actuales.

## Estado y verificación

En la base institucional se aplicó la migración con respaldo PostgreSQL previo verificado y los conteos de documentos, revisiones, transcripciones, cuentas y archivo conservados. Se verificaron 17 entradas idénticas a la configuración anterior y cero competencias: no se inventaron atribuciones ni se insertaron ejemplos de prueba en esa base.

Suite completa: 226 pruebas y 1664 aserciones aprobadas con SQLite en memoria y PostgreSQL de pruebas. Se comprobaron permisos, duplicados, edición con versión, identidad estable al mover documentos, rechazo de fuentes incompletas y fechas inconsistentes, historial inmutable y recarga de catálogos por tarea. Las pruebas no llaman a IA ni reprocesan originales.

Chrome: alta de comunidad, edición de descripción, publicación y retirada de versiones, historial y permisos. Vistas a 1440 y 390 píxeles, sin errores JavaScript ni desbordamiento de la página. Los datos visuales fueron sintéticos y permanecen en una base SQLite separada.
