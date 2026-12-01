# Sidebar y navegación administrativa

Las descripciones generales de pantalla ahora se definen en `page-description` y el layout las presenta directamente debajo del título en la barra superior. Se retiraron sus copias del cuerpo; los enlaces de retorno, ayudas de campos y explicaciones de subsecciones permanecen junto a sus controles. La cabecera adapta la descripción al ancho móvil sin recortar el texto.

Unificación de títulos (9 de noviembre de 2026): las pantallas autenticadas comparten un único título principal H1 en la barra superior. Se retiraron los títulos y rótulos de categoría repetidos del cuerpo, conservando descripciones, enlaces de retorno y acciones. Los detalles muestran el nombre del documento o catálogo en la cabecera; Papelera y Pendientes muestran su ubicación correspondiente. Los encabezados de subsecciones se conservan. Comprobación: suite de 248 pruebas y 1893 aserciones, y ocho vistas de navegador a 1440/390 píxeles con un único H1, sin desbordamiento ni errores JavaScript.

Actualización del 9 de noviembre de 2026: las opciones de perfil (Administrador o Consulta según la cuenta) y Cerrar sesión se trasladaron a un desplegable junto al avatar y nombre de usuario en la cabecera. Ya no forman un grupo del sidebar. El menú utiliza apertura nativa, navegación con Tab y cierre mediante Escape, clic exterior o salida del foco; el cierre de sesión conserva POST y CSRF.

Configuración también se encuentra en ese menú superior, visible únicamente para administradores, y se retiró del sidebar. Conserva sus rutas y permisos existentes.

Implementación incremental del 8 de noviembre de 2026, autorizada después de revisar la guía del usuario y el plan integral.

**Actualización funcional posterior:** Gestión documental, Estadísticas, Historial de actividad y permisos administrador/consulta ya tienen implementación. Véase [Archivo documental](ARCHIVO-DOCUMENTAL.md). Las secciones siguientes describen la primera entrega del sidebar y sus pendientes en ese momento; el documento enlazado establece el estado posterior.

La siguiente entrega incorporó [Documentos de referencia](REFERENCIAS-DOCUMENTALES.md): catálogo, confirmación, historial de versiones, conjuntos separados y exportación. Después se añadió [Configuración y gestión de cuentas](CONFIGURACION-USUARIOS.md): creación, edición, roles, desactivación y revocación de sesiones. Configuración también incorpora [Catálogos y competencias](CATALOGOS-COMPETENCIAS.md): alta de entradas, edición de descripciones y competencias con fuentes e historial. La carga de las atribuciones oficiales reales y su consumo por IA siguen pendientes.

## Alcance terminado

La entrega de [Búsqueda inteligente](BUSQUEDA-INTELIGENTE.md) agrega el selector Normal/Inteligente dentro de Gestión documental, filtros combinables, evidencias por página y administración del índice local en Configuración. No agrega otra entrada de búsqueda al sidebar ni modifica el OCR. Los apartados históricos posteriores conservan el alcance de cada entrega anterior.

Ampliación posterior: [Estadísticas documentales](ESTADISTICAS-DOCUMENTALES.md) incorpora gráficos, comunidades, periodos mensuales/anuales, filtros combinables y estados operativos globales. Los apartados históricos siguientes describen la entrega inicial y no sustituyen esos documentos de estado posterior.

- Sidebar Blade con las agrupaciones Principal, Gestión documental, Inteligencia artificial, Administración y Perfil.
- Panel principal con accesos directos, sin indicadores inventados.
- Registrar documento reutiliza `/documentos`: carga compuesta, seguimiento, OCR, clasificación, reintentos y revisión permanecen disponibles. Se conservan las rutas existentes.
- Configuración reúne el formulario existente para activar la extracción de metadatos, elegir Ollama/Gemini, seleccionar modelo y guardar la clave. No se cambian proveedores, modelos ni claves al mostrar la pantalla.
- Superusuario abre el perfil de la cuenta autenticada; este rótulo de navegación no asigna permisos ni crea un rol. Cerrar sesión mantiene el POST con CSRF y la invalidación de sesión existentes.
- Gestión documental, Documentos de referencia, Estadísticas e Historial de actividad tienen páginas de alcance, identificadas explícitamente como pendientes de implementación.
- En móvil el menú se abre mediante botón, se cierra con botón, fondo o Escape y mantiene el foco dentro del menú mientras está abierto. Sin JavaScript, la navegación sigue visible y utilizable. Se respeta la preferencia de movimiento reducido.

Todas las nuevas páginas están bajo la autenticación existente. Esto no equivale a implementar la separación futura entre administrador y consulta.

## Componentes reutilizados

`layout.blade.php` incorpora el sidebar y la cabecera. `partials/sidebar.blade.php` contiene la navegación, `components/icono.blade.php` los iconos SVG locales y `app-shell.css` / `app-shell.js` la presentación y el comportamiento del menú. No se añaden frameworks ni dependencias externas.

El formulario de Configuración usa el mismo controlador, validaciones y servicio de ajustes anteriores. Su nueva ruta POST es `/configuracion/procesamiento`; `/debug/procesamiento` sigue disponible por compatibilidad. La clave nunca se rellena en el HTML ni en los datos antiguos de formularios con errores.

## Complementos al plan para la próxima etapa

1. Crear permisos de administrador y consulta, aplicados en servidor antes de habilitar operaciones del explorador.
2. Integrar el archivado con la confirmación Guardar y distinguirlo de OCR terminado. Una predicción automática no confirma el archivo.
3. Construir carpetas virtuales por comisión y movimiento, con pendientes accesibles y papelera dentro de Gestión documental; sin entradas independientes de revisión o búsqueda.
4. Abrir previsualización, edición y corrección desde el explorador, reutilizando los componentes actuales. No crear otro módulo de revisión.
5. Revisar el cambio actual del código documental al editar metadatos: cualquier cambio deberá ser explícito y conservar trazabilidad.
6. Limitar la búsqueda normal a los metadatos autorizados por la guía. Reservar la consulta del contenido para la búsqueda inteligente y relacionar sus índices con la revisión de texto de origen.

No se implementan en esta etapa carpetas, búsquedas, nuevos reprocesamientos, restauración, auditoría general ni administración de usuarios. Los originales, los resultados OCR y los servicios de procesamiento no se modifican por esta maquetación.

## Verificación

- Suite Laravel: 183 pruebas y 1244 aserciones satisfactorias con SQLite en memoria, incluidas autenticación de nuevas rutas, conservación del registro, guardado de configuración sin exponer claves, escape del perfil y cierre de sesión.
- Chrome: 15 vistas renderizadas por Blade con datos sintéticos a 1440, 1024 y 390 píxeles; sin desbordamiento horizontal del documento ni errores JavaScript. Comprobación de apertura, cierre, navegación, foco, Tab, Shift+Tab, Escape y navegación sin JavaScript.
- Las capturas de interfaz se generaron en `.tools/sidebar-preview/`, usando una base SQLite en memoria. No representan un lote institucional ni una prueba de rendimiento o precisión OCR.

No se requieren migraciones ni reiniciar Python o el trabajador documental por este cambio. Actualizar la página de Laravel permite ver el sidebar.
