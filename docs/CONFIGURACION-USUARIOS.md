# Configuración y gestión de cuentas

## Acceso con usuario (14 de noviembre de 2026)

El inicio de sesión utiliza `username` y contraseña. Los usuarios de acceso son únicos sin distinguir mayúsculas y se guardan en minúsculas, con 3 a 50 caracteres: letras ASCII, números, punto, guion o guion bajo; comienzan con una letra o un número. El nombre visible del perfil es independiente del usuario de acceso. El correo es opcional y se conserva como contacto; no permite iniciar sesión.

Usuarios y roles incorpora el usuario en la creación, edición, listado y búsqueda. Cambiarlo revoca las sesiones anteriores mediante la versión de acceso; si el administrador cambia su propio usuario, conserva la sesión que realizó el cambio. El perfil muestra el usuario de acceso y permite cambiar el nombre visible por separado. `documentos:crear-operador` solicita usuario en lugar de correo. Se mantienen el bloqueo de cuentas desactivadas, el límite de intentos de ingreso y la auditoría sin contraseñas.

La migración `2026_11_14_000001_add_username_to_users` genera usuarios a partir del prefijo de los correos existentes, normaliza los caracteres y resuelve coincidencias con sufijos numéricos. Se aplicó con respaldo PostgreSQL previo y comprobación de conservación de contraseñas, roles, estados, versiones de acceso, fotografías y conteos documentales. La cuenta institucional existente tiene usuario `operador` y conserva su contraseña. La suite completa pasó con 258 pruebas y 2037 aserciones; Chrome verificó ingreso, creación sin correo y acceso Consulta en una base sintética aislada, con presentación a 1440 y 390 píxeles.

## Límites OCR editables (11 de noviembre de 2026)

Procesamiento OCR incorpora un formulario para tamaño máximo en MB, tiempo HTTP y tiempo de tarea en segundos. El registro atómico `limites_ocr` en `ajustes_procesamiento` conserva los valores; las páginas de carga y su validación los leen por solicitud. Las nuevas tareas OCR capturan ambos tiempos al encolarse y conservan esa versión aunque luego cambie la configuración. Las tareas antiguas mantienen su tiempo de tarea y utilizan una espera HTTP compatible al ejecutarse. Guardar no reinicia el OCR ni reprocesa documentos; registra autor y valores anteriores/nuevos en el historial, y rechaza formularios obsoletos.

Solo administradores pueden consultar y guardar. El tamaño editable no supera la capacidad configurada mediante `DOCUMENTOS_MAX_UPLOAD_KB` (20 MB en esta instalación); aumentar la capacidad del servicio y los límites PHP requiere configuración técnica separada. El tiempo de tarea debe superar al HTTP en al menos 16 segundos y quedar al menos 61 segundos por debajo de `retry_after` (900 segundos actualmente, máximo editable de tarea 839). Los tiempos internos del procesador Python no se modifican. No cambian modelos, claves ni ajustes de IA. Se conserva el formulario compacto y las descripciones en la cabecera.

Comprobaciones: suite completa de 253 pruebas y 1976 aserciones; incluye persistencia, autorización, carga rechazada por tamaño, márgenes de tiempo, concurrencia y uso del tiempo HTTP capturado al encolar. Navegación visual a 1440 y 390 píxeles sin desbordamiento ni errores JavaScript. Se reinició el único trabajador ordenadamente con la cola vacía, sin reprocesar documentos institucionales.

## Navegación de ajustes (11 de noviembre de 2026)

Configuración muestra una lista vertical de cinco accesos: Inteligencia artificial, Usuarios y roles, Catálogos y competencias, Búsqueda inteligente y Procesamiento OCR. Cada fila abre su pantalla individual con un enlace de regreso. Los ajustes IA se consultan en `/configuracion/inteligencia-artificial` y conservan el formulario y el guardado existentes; los límites OCR se consultan en `/configuracion/ocr` y siguen siendo de solo lectura. La lista no contiene formularios de ajustes ni consulta la clave de Gemini. Todos los accesos continúan restringidos a administradores. No se cambian proveedores, modelos, claves ni parámetros al navegar.

## Perfil personal (9 de noviembre de 2026)

La presentación aprovecha el ancho disponible y separa nombre y foto en dos columnas en escritorio y una en móvil. Cambiar nombre y Actualizar foto de perfil abren editores independientes; inicialmente los campos están ocultos y deshabilitados con JavaScript. Guardar vuelve al perfil con los editores cerrados, mientras que una validación fallida conserva abierto el editor enviado. Cancelar descarta la edición local y cierra el formulario. La apertura también funciona sin JavaScript mediante controles nativos.

Desde el menú superior → Perfil, ambas clases de cuenta pueden cambiar su propio nombre y cargar, reemplazar o quitar una foto. El correo, rol y estado no se editan desde este formulario. Sin foto se muestra el icono de persona en el perfil y la cabecera. Se aceptan JPG, PNG y WebP de hasta 2 MB y 4096 × 4096 píxeles; las imágenes se guardan en almacenamiento privado y la ruta autenticada sirve exclusivamente la foto de la cuenta actual. El guardado utiliza la versión de cuenta para rechazar cambios simultáneos y registra `perfil_actualizado` en el historial, sin cambiar permisos ni revocar sesiones. Los archivos sustituidos o retirados se eliminan; una operación rechazada limpia la nueva carga.

La migración `2026_11_09_000001_add_foto_perfil_to_users` incorpora un campo opcional y se aplicó con respaldo PostgreSQL previo, conservando los registros existentes. No necesita enlace de almacenamiento público. Verificación: 248 pruebas y 1893 aserciones en la suite completa; las cuatro pruebas específicas de perfil también pasaron en PostgreSQL aislado (51 aserciones). Revisión visual a 1440 y 390 píxeles, sin errores JavaScript ni desbordamiento.

Actualización posterior: [Catálogos y competencias](CATALOGOS-COMPETENCIAS.md) ya incorpora alta de comisiones/comunidades, descripciones y registro versionado de competencias. Los pendientes de esa parte indicados más abajo describen el estado de la entrega de usuarios, previo a esa ampliación.

Entrega del 8 de noviembre de 2026. La opción **Configuración** del sidebar incorpora **Usuarios y roles**, disponible únicamente para administradores. El módulo OCR y los documentos existentes se conservan.

## Operaciones disponibles

- Listar cuentas, buscar por nombre, usuario o correo y abrir formularios de creación o edición.
- Crear cuentas con nombre, usuario único, correo opcional, contraseña confirmada de 12 a 128 caracteres y rol explícito. El formulario propone Consulta.
- Editar datos, cambiar entre Administrador y Consulta y establecer una nueva contraseña. Dejar ambos campos de contraseña vacíos conserva la anterior.
- Desactivar y reactivar cuentas sin borrarlas ni perder sus revisiones o autoría en el historial.
- Registrar creación y modificación en Historial de actividad, con identificador de la cuenta afectada. La auditoría no incluye contraseñas, hashes ni tokens.

Consulta mantiene acceso de lectura y descarga de documentos confirmados activos. Los permisos se verifican en servidor; las solicitudes directas de consulta a rutas de administración reciben 403.

## Protección del acceso

La migración `2026_11_08_000003_add_control_usuarios` agrega estado activo y versiones de acceso y cuenta. Las cuentas existentes permanecen activas y conservan su rol.

La desactivación bloquea nuevos inicios de sesión. Cambiar contraseña, rol o estado incrementa la versión de acceso y revoca las sesiones anteriores en su siguiente solicitud; reactivar una cuenta no revive aquellas sesiones. Cambiar la contraseña propia conserva la sesión desde la que se hizo el cambio y revoca las demás. Las contraseñas se almacenan mediante el mecanismo de hash de Laravel y no se vuelven a mostrar ni se incluyen en datos antiguos de formularios fallidos.

Una persona administradora no puede desactivar ni degradar su propia cuenta desde este formulario. Otra persona administradora puede hacerlo. Las modificaciones se serializan mediante una fila de control y se comprueba que quede al menos un administrador activo. La versión de cuenta impide sobrescribir cambios hechos desde otro formulario abierto previamente. Los correos se normalizan a minúsculas y se comprueban sin distinguir mayúsculas, incluso frente a cuentas antiguas.

## Otros ajustes y límites actuales

Configuración conserva el formulario existente de IA (activación, Ollama/Gemini, modelo y clave cifrada). Mostrar la pantalla no cambia su configuración. También muestra los límites OCR realmente configurados y los catálogos vigentes de comisiones y comunidades, en modo de lectura.

La edición visual de catálogos y el registro versionado de competencias con fuentes oficiales siguen pendientes. No se inventaron competencias ni se modificaron los códigos o metadatos históricos. No hay eliminación de cuentas ni envío automático de credenciales por correo. El aprovisionamiento local mediante `documentos:crear-operador` sigue disponible.

## Instalación y comprobación

En esta instalación la migración ya está aplicada, con respaldo PostgreSQL previo verificado y conservación de los conteos de documentos, revisiones, transcripciones, cuentas y archivo documental. En otra instalación se requiere ejecutar `php artisan migrate` antes de servir el código actualizado. No requiere reiniciar el procesador OCR.

Las comprobaciones abarcan permisos por rol, creación con hash, auditoría sin secretos, validación, cuentas desactivadas, revocación y reactivación, contraseña propia, formularios obsoletos y correos duplicados. Chrome se comprueba sobre una base SQLite sintética separada, con creación, edición y desactivación, navegación y diseños de escritorio y móvil.

La suite completa pasó tanto con SQLite en memoria como con PostgreSQL aislado: **216 pruebas y 1593 aserciones** en cada motor. Chrome pasó a 1440 y 390 píxeles, sin errores JavaScript ni desbordamiento horizontal de la página. El servidor de pruebas se detuvo al terminar; las cuentas sintéticas no se incorporaron a la base institucional.
