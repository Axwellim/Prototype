# Clasificación: bloque 1 — flujo, metadatos y referencias

Se conserva el motor OCR y sus resultados. Este bloque no instala ni ejecuta modelos de IA. Los documentos nuevos quedan con clasificación `pendiente_modelo`; los campos humanos permiten preparar referencias para evaluar el modelo del siguiente bloque.

## Cambios

- La carga abre el seguimiento del documento recién registrado. Al terminar el procesamiento se abre su revisión automáticamente. Los fallos dejan visible el estado y permiten volver al historial.
- La revisión muestra los diez campos de metadatos antes del visor y la transcripción. Se guardan revisiones humanas con usuario y fecha, separadas de la predicción automática. Se detectan formularios obsoletos para evitar sobrescribir una revisión concurrente.
- El JSON descargable incluye los 17 metadatos, predicción original, referencia humana, versión del esquema y diagnóstico. `automaticos: null` significa que aún no hubo predicción; no debe contarse como una clasificación correcta. La fecha de reemplazo no modifica la predicción original.
- Toda invitación exige Recibido/Enviado, tanto individual como adjunta, y se asigna por regla fija a Político Institucional. Se conserva sin transcripción ni formulario de revisión de metadatos. Una invitación adjunta tiene metadatos, movimiento y código independientes del documento principal.

## Códigos

Formato: `GADIM-AAAA-MMDD-COM-COMISION-SECUENCIA`. Año y día corresponden a la fecha documental, o a la carga si falta. Sin comunidad se usa SCO. Imantag se normaliza a Casco Parroquial.

Las invitaciones usan la fecha de carga e INV. Comisiones: PIN, VIA, SOC, AMB, EPR y BIE. Comunidades: PIN, GUA, PUC, PEB, QUI, SLC, MOR, AGR, COL, PER y CAS, respectivamente en el orden del catálogo acordado. Los catálogos están en `laravel/config/clasificacion.php`.

El contador es compartido por documentos e invitaciones y separado por año del código. Su asignación ocurre en una transacción con bloqueo. No se reutilizan números de registros eliminados. El ancho de cuatro dígitos es mínimo: después de 9999 se continúa con 10000.

El documento recibe código al confirmar su comisión. Si una corrección cambia fecha, comunidad o comisión, se asigna otro código y el anterior queda conservado en la revisión histórica. Guardar nuevamente los mismos segmentos conserva el código.

## Activación y comprobación

Desde la raíz:

```powershell
.\scripts\php.cmd .\laravel\artisan migrate
```

No ejecutar `migrate:fresh`: los originales, resultados OCR y referencias existentes se conservan. No se reclasifican documentos antiguos ni se inventa el movimiento de invitaciones anteriores; sus datos faltantes se muestran como tales.

1. Subir un documento y esperar en la pantalla de seguimiento hasta su revisión.
2. Confirmar los metadatos, dejando fecha y comunidad vacías para comprobar fecha de carga y SCO.
3. Descargar JSON y comprobar `automaticos`, `correccion_humana` y `fecha_utilizada_origen`.
4. Cargar invitación sola y adjunta, en ambos órdenes; seleccionar movimiento explícitamente. Comprobar PIN e INV en el código y movimiento independiente del oficio.
5. Compartir el JSON y una captura del panel de metadatos para validar este bloque antes de integrar un modelo local.

Pruebas automatizadas: `..\scripts\php.cmd vendor\bin\phpunit`, desde `laravel`. Usan SQLite temporal, sin modificar la base de trabajo.

Pendiente del siguiente bloque: inspeccionar disponibilidad del motor local, elegir un modelo pequeño compatible con el equipo, validar su salida estructurada y almacenar cada ejecución, configuración, tiempo, errores y predicción antes de realizar evaluación por campo. La calidad de la IA todavía no se ha evaluado.
