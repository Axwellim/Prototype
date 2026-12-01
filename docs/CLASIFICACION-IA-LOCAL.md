# Clasificación local — primera versión evaluable

El flujo usa Ollama ya instalado: `qwen2.5:1.5b` para extracción y `qwen3.5:4b` para decisión de comisión/movimiento y resumen. Se compararon los modelos con la referencia corregida y un caso vial; ver [ajuste del 17 de octubre](AJUSTE-CLASIFICACION-2026-10-17.md). No se descargaron modelos ni se modificó el OCR. La calidad general sigue pendiente de evaluación independiente.

Después de guardar los resultados OCR, se encola otra tarea en la misma cola documental. El único trabajador ejecuta OCR e IA secuencialmente. La pantalla de seguimiento espera ambas etapas y abre la revisión con los metadatos autocompletados. La invitación individual o adjunta no se envía al modelo.

## Configuración y ejecución

Opciones en `laravel/config/clasificacion.php`: temperatura 0, semilla 42, contexto 8192, máximo de 1200 tokens para extracción, 300 para decisión y 350 para resumen, dos hilos. El modelo pequeño se libera antes de cargar el de 4B; este se conserva solo entre clasificación y resumen, y se libera al terminar. Qwen 3.5 se ejecuta sin pensamiento extendido. Variables opcionales en `laravel/.env`:

```dotenv
CLASIFICACION_URL=http://127.0.0.1:11434
CLASIFICACION_MODELO=qwen2.5:1.5b
CLASIFICACION_MODELO_DECISION=qwen3.5:4b
CLASIFICACION_TIMEOUT=420
DOCUMENTOS_RETRY_AFTER=600
```

La dirección debe ser loopback, sin redirecciones a otros servidores. No se permiten endpoints externos desde este cliente. El modelo seleccionado debe existir localmente (`ollama list`); no hay descarga automática. Usar las etiquetas locales indicadas, sin variantes cloud.

Desde la raíz:

```powershell
.\scripts\php.cmd .\laravel\artisan migrate
.\scripts\php.cmd .\laravel\artisan config:clear
```

Reiniciar la terminal de `scripts/cola-documentos.cmd` para cargar el nuevo código. Mantener el servidor OCR, Laravel y Ollama activos. No es necesario volver a subir un documento ya procesado: ejecutar `clasificacion:encolar UUID_DEL_DOCUMENTO` con Artisan. El botón de reclasificación fue retirado de la interfaz a petición del operador.

## Resultados y errores

La IA devuelve diez campos con tipos y catálogos restringidos por un esquema JSON. Laravel valida otra vez la estructura, fechas reales, longitudes y categorías. Los datos ausentes deben ser null. La fecha de carga y SCO se aplican fuera de la predicción original. El código se genera automáticamente cuando hay comisión; si falta, queda pendiente de revisión.

Un JSON válido no demuestra exactitud. Las predicciones necesitan evaluación contra documentos y referencias aprobadas por el operador. Si hay campos null, se marca `requiere_revision`. Un fallo del motor o de validación no invalida el OCR; queda registrado y permite reintentar solo IA. Las referencias humanas existentes tienen prioridad en el formulario y nunca son sobrescritas por una nueva ejecución.

Se conserva una ejecución por intento: modelo, versión de instrucciones, solicitud completa (incluida la transcripción usada), respuesta original, JSON validado, tiempo y error. El archivo descargable de evaluación contiene el historial y parámetros. Los datos documentales permanecen en el almacenamiento privado de la aplicación.

Para proteger el contexto de un modelo pequeño se rechazan entradas de más de 14000 caracteres, sin recortarlas. También se rechaza una respuesta cuyo conteo de tokens de entrada se aproxima al límite configurado. Documentos extensos pueden requerir revisión manual hasta implementar procesamiento por fragmentos. No se mejora ni reescribe el OCR con el modelo.

## Evaluación con otra IA

Usar **Descargar JSON original de IA** para obtener únicamente los diez campos predichos, sin correcciones ni valores de reemplazo. **Descargar JSON de evaluación** incluye el código, los datos del servidor, las correcciones y las ejecuciones anteriores.

Para la otra IA, adjuntar el documento original completo y el archivo `docs/REFERENCIA-METADATOS.md`. Revisar su respuesta contra el documento antes de aceptarla. La referencia debe respetar los mismos catálogos y claves. Los campos de revisión permiten guardar la referencia humana por separado. No interpretar una diferencia literal en asunto o resumen como error sin revisar su significado y fidelidad.

Prueba directa del motor sin modificar registros:

```powershell
.\scripts\php.cmd .\laravel\artisan clasificacion:probar ruta\transcripcion.txt --salida=ruta\resultado.json
```

Pruebas automatizadas desde `laravel`: `..\scripts\php.cmd vendor\bin\phpunit`. Usan respuestas simuladas para verificar integración, validación, idempotencia, espera, errores, conservación de referencias y códigos. La calidad semántica debe medirse con la ronda de documentos reales.

La API estructurada sigue la documentación oficial de Ollama: https://docs.ollama.com/capabilities/structured-outputs y https://docs.ollama.com/api/chat.

## Comprobación inicial en este equipo

Oficio sintético: comunidad de Perafán solicita al GAD maquinaria para rehabilitar su vía, con fecha 2026-05-14 y número 045-2026. No se usaron ni modificaron documentos institucionales.

| Modelo e instrucciones | Tiempo | Comisión | Movimiento | Limitaciones observadas |
| --- | --- | --- | --- | --- |
| qwen2.5:1.5b, v1 | 130 s | Político Institucional (incorrecta) | Enviado (incorrecto) | Resto de datos extraídos; resumen fiel |
| qwen2.5:1.5b, v2 | 134 s | Político Institucional (incorrecta) | Enviado (incorrecto) | El ajuste no corrigió estos errores |
| gemma3:1b, v2 | 121 s | Vialidad | Recibido | Comunidad y destinatario quedaron null pese a estar en el texto |

Se eligió Gemma como punto de partida por comisión y movimiento correctos en este caso, dejando explícitos los campos faltantes. Estos resultados no son una tasa de acierto ni validación independiente. Se necesitan los documentos reales y sus referencias humanas para comparar el rendimiento general. Los archivos privados de esta prueba están en `.tools/clasificacion-prueba*-resultado.json`.

Verificación técnica: 70 pruebas PHP con 438 aserciones y cinco escenarios de carga en Chrome sin ventana (documento, invitación recibida, invitación enviada y ambos órdenes de carga combinada). La comprobación de navegador utiliza peticiones interceptadas y no guarda documentos en la base real.
