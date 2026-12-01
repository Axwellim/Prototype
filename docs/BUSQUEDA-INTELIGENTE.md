# Búsqueda inteligente dentro del archivo

Entrega del 8 de noviembre de 2026. En **Gestión documental**, el selector de modalidad permite buscar por metadatos o por contenido relacionado, combinando comisión, movimiento, comunidad y fecha documental. No se creó otra entrada en el sidebar.

## Funcionamiento implementado

La modalidad normal conserva sus consultas exclusivamente sobre metadatos. La inteligente genera un vector de la consulta mediante EmbeddingGemma 300M en Ollama local y compara su similitud coseno con fragmentos indexados. Devuelve hasta 20 documentos ordenados por su mejor fragmento, con número de página, extracto literal y procedencia: texto revisado o texto OCR sin revisión humana. Un enlace abre esa página en el visor autorizado. La similitud no se presenta como probabilidad de exactitud ni como garantía de relevancia.

Solo participan documentos archivados activos. Los filtros se aplican antes de seleccionar candidatos y se vuelven a respetar al consultar los documentos finales. Pendientes y papelera no admiten búsqueda inteligente. Consulta puede utilizarla y visualizar los originales activos, pero no administrar el índice ni modificar registros.

Por página se prioriza la última corrección con autor humano; si no existe texto humano utilizable, se utiliza el OCR original. Una corrección que deje metadatos pendientes impide utilizar el índice hasta confirmar los metadatos. La búsqueda no modifica el texto, los metadatos ni los códigos documentales.

## Preparación e invalidación

**Configuración → Administrar índice de búsqueda** muestra los estados de los documentos archivados y permite solicitar su preparación. Nuevos guardados de metadatos, correcciones de transcripción y restauraciones programan la actualización después de confirmar la transacción. Las invitaciones independientes sin transcripción se marcan Sin texto y no se envían al modelo.

La cola documental atiende `clasificacion`, después `ocr` y finalmente `busqueda`. No interrumpe una tarea que ya haya comenzado. Indexar no vuelve a ejecutar OCR ni clasificación. Cada documento tiene un identificador de solicitud: una tarea anterior no sobrescribe una preparación más reciente.

El índice conserva una huella de versión del servicio, hash original, revisión de metadatos y contenido y revisión humana por página, además del nombre y digest del modelo. La consulta verifica estas condiciones y el estado activo antes de comparar y al terminar; excluye índices obsoletos, retirados de servicio o preparados con otro modelo. Los errores no se sustituyen por una búsqueda literal presentada como inteligente.

Se fragmenta por página en bloques de hasta 2400 caracteres con avance de 2100. El prefijo del documento es `title: Documento institucional | text:` y el de la consulta `task: search result | query:`. Se solicitan vectores de 768 dimensiones con truncamiento desactivado, se validan componentes finitos y norma no nula y se normalizan antes de comparar. El modelo real instalado es `embeddinggemma:300m`; la instalación comprobó el digest `85462619ee721b466c5927d109d4cb765861907d5417b9109caebc4e614679f1`.

## Persistencia y límites actuales

Las tablas `indices_busqueda` y `fragmentos_busqueda` guardan estados, versiones de origen, fragmentos y vectores JSON en PostgreSQL. La comparación exacta se realiza en Laravel. Esta primera integración reutiliza Ollama y no añade dependencias al servicio Python de OCR. **No utiliza todavía pgvector ni Sentence Transformers.** La búsqueda mediante índices vectoriales nativos queda para la ampliación de escala y su evaluación.

Límites explícitos: 200 documentos candidatos, 2000 fragmentos por consulta, 100 fragmentos por documento, texto OCR y revisado de hasta 200000 caracteres y hasta 1000 páginas con extracciones completas. Ante exceso, se pide acotar filtros o se señala error de preparación; no se indexa silenciosamente una parte del documento. Los índices no vigentes o sin texto se cuentan entre los documentos omitidos. Los resultados siguen siendo candidatos que deben comprobarse en el original.

La clasificación con Gemini u Ollama mantiene sus modelos y controles anteriores. El índice de búsqueda usa el modelo local de embeddings de forma independiente; no entrena el clasificador ni incorpora automáticamente documentos de referencia a un conjunto de evaluación.

## Instalación y operación

La migración `2026_11_08_000005_create_busqueda_semantica` ya está aplicada con respaldo PostgreSQL previo verificado y conservación de documentos, revisiones, transcripciones, cuentas y archivo. Se descargó EmbeddingGemma mediante la API de Ollama y se reinició ordenadamente el único trabajador con la cola vacía para cargar la tercera prioridad. No requiere reiniciar ni modificar el procesador Python.

En otra instalación:

```powershell
ollama pull embeddinggemma:300m
php artisan migrate
php artisan queue:restart
# Ejecutar nuevamente el trabajador según el procedimiento local:
php artisan documentos:trabajar
```

Después se confirma el archivo de los documentos o se solicita **Preparar índice**. Para más de 500 documentos se dispone del comando por lotes:

```powershell
php artisan documentos:indexar-busqueda --limite=100 --desde=0
```

El comando indica el último ID para continuar con `--desde`. Las tareas quedan encoladas; no se deben ejecutar trabajadores duplicados.

## Evidencia y pendientes

Se verificaron vectores reales de 768 dimensiones y un recorrido de Chrome sobre tres documentos sintéticos indexados, más una invitación Sin texto, en una base SQLite separada. El recorrido comprobó búsqueda, filtros, extractos, página del visor, rol Consulta, permisos y diseños de 1440 y 390 píxeles. Es una prueba de integración, no una medición de calidad con documentación institucional.

Las pruebas automáticas cubren ordenación por vectores, filtros, lectura autorizada, búsqueda normal sin llamadas IA, invalidación por corrección y modelo, papelera, solicitudes obsoletas, fallos de servicio y vectores inválidos, límites, páginas incompletas y aprovisionamiento del índice por cola y consola. Los vectores de esas pruebas son controlados para verificar la lógica; no representan resultados empíricos del modelo.

Quedan pendientes calibración de relevancia y evaluación con documentos institucionales nuevos, optimización del índice para mayor escala y comparación de motores. Ninguno se presenta como completado por instalar el modelo.

Verificación final: **244 pruebas y 1842 aserciones** aprobadas tanto con SQLite en memoria como con PostgreSQL de pruebas. Las 10 pruebas específicas del buscador también se ejecutaron por separado (56 aserciones). El servidor de navegación sintética se detuvo al terminar; el trabajador institucional permanece activo con las tres prioridades. No se insertaron ejemplos ni vectores sintéticos en la base institucional.

Fuentes técnicas: [API de embeddings de Ollama](https://docs.ollama.com/api/embed), [EmbeddingGemma en Ollama](https://ollama.com/library/embeddinggemma).

## Corte de relevancia (20 de noviembre de 2026)

Antes, la consulta devolvía siempre los 20 documentos más parecidos, aunque ninguno tratara el tema: la similitud de vectores ordena bien, pero nunca es cero. Ahora un documento solo aparece si cumple alguna de estas condiciones (valores en `config/busqueda.php`, clave `relevancia`):

- **Semántica:** similitud de su mejor fragmento de al menos 0,32 y de al menos el 85 % de la mejor similitud de la consulta.
- **Términos:** contiene los términos de la consulta (sin tildes, palabras vacías ni plurales, ponderados por su rareza en los candidatos): cobertura de al menos 0,9 con similitud de al menos 0,10, o cobertura de al menos 0,5 con similitud de al menos 0,25. Así se encuentran nombres propios como comunidades, sectores o personas, que el modelo de vectores representa mal.

El orden combina similitud y cobertura de términos. Como evidencia se muestra el fragmento más parecido o, si el documento entró por sus términos, el fragmento que los contiene. Cuando nada cumple el corte se indica que ningún documento trata claramente la consulta.

**Medición con los 18 documentos del archivo y 42 consultas** (32 con documentos esperados y 10 sin ninguno: computadoras, mascotas, pasaporte, becas…):

| Versión | Documentos esperados encontrados | Resultados devueltos | Resultados sin relación | Resultados en consultas sin respuesta |
| --- | --- | --- | --- | --- |
| Anterior (20 más parecidos) | 100 % | 756 | 705 | 180 |
| Con corte | 98 % | 49 | 4 | 0 |

Los parámetros se eligieron por búsqueda en rejilla y se validaron entrenando con la mitad de las consultas y midiendo en la otra mitad (cinco particiones): se encontró entre el 89 % y el 100 % de los documentos esperados y ninguna consulta sin respuesta devolvió resultados. Cambiar el tamaño de los fragmentos o el prefijo del documento apenas mejoraba la separación, por lo que se conserva el índice existente. Son umbrales medidos con `embeddinggemma:300m` y un archivo pequeño; deben revisarse si cambia el modelo o crece el archivo.

Al reactivar la búsqueda inteligente también se vuelven a preparar los documentos cuyo índice dejó de corresponder a su contenido, por ejemplo los archivados mientras estaba desactivada.

