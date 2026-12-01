# Ejecución local con GPU

La comparación de cinco repartos y sus repeticiones se documenta en
[PRUEBAS-MODOS-IA-2026-10-18.md](PRUEBAS-MODOS-IA-2026-10-18.md).
En este equipo se conserva la selección automática para ambos modelos:
obtuvo la menor mediana medida y completó el flujo de metadatos sin reutilizar etapas.
Este es el perfil adoptado para los siguientes procesamientos: `num_gpu=-1`,
`num_thread=2`, contexto 8192, Qwen 2.5 1.5B para extracción/cronología y Qwen 3.5 4B
para clasificación/resumen. Mantenerlo salvo que una nueva comparación reproducible
justifique cambiarlo. La selección GPU está explícita también en `laravel/.env`.

El arranque `scripts\ia.cmd` habilita Vulkan y la GPU integrada mediante
`OLLAMA_VULKAN=1` y `OLLAMA_IGPU_ENABLE=1`. La tarea `Prototype: IA` de VS Code
utiliza ese script. Los modelos siguen siendo `qwen2.5:1.5b` para extracción
y cronología, y `qwen3.5:4b` para clasificación y componentes del resumen.

Las solicitudes usan `num_gpu=-1` para delegar la carga de capas a Ollama.
Para comparar con CPU, poner `CLASIFICACION_NUM_GPU=0` en `laravel/.env`;
para GPU, `CLASIFICACION_NUM_GPU=-1`. Después ejecutar:

```powershell
.\scripts\php.cmd .\laravel\artisan config:clear
.\scripts\php.cmd .\laravel\artisan queue:restart
.\scripts\cola-documentos.cmd
```

Esperar que termine el trabajador anterior antes de iniciar el siguiente.
Comprobar el procesador mientras el modelo está cargado con `ollama ps`.
Mantener iguales modelos, transcripción, parámetros de generación y contexto
al comparar. Distinguir carga en frío de modelos ya residentes y no comparar
ejecuciones que reutilicen etapas con ejecuciones completas. El cambio de
`num_gpu` invalida la reutilización de etapas con otras opciones.

La prueba corta de arranque está en `.tools/verificacion-gpu-2026-10-18.json`.
Sus tiempos incluyen carga y una respuesta mínima; no miden documentos completos.
Los registros del servidor están en `.tools/ollama-gpu-error.log`.

Referencia del fabricante: https://docs.ollama.com/gpu

## Tiempo del indicador IA

El indicador mantiene un único valor en minutos. Las nuevas ejecuciones registran
`duracion_total_ms` mediante reloj monotónico desde el comienzo del trabajo de
clasificación hasta después de escribir los metadatos, antes de registrar el cierre
de la ejecución. Incluye preparación de entradas, carga del modelo, lectura del texto,
generación de respuestas, validación, composición y asignación de campos. No incluye
OCR, subida ni espera en cola. `duracion_ms` conserva el mismo valor para compatibilidad.

`tiempos_ia` conserva los tiempos de ida y vuelta completos de las consultas reales,
incluidas las fallidas, y los nombres de las etapas reutilizadas. Cuando clasificación
y componentes del resumen proceden de una misma consulta, su tiempo se cuenta una vez.
No se sustituyen estos tiempos por estimaciones de tokens ni por el tiempo de generación
reportado por el motor. Las respuestas originales permanecen intactas.

Desde el ajuste del 19-10-2026, decisión y resumen se consultan por separado para
mejorar la distinción entre peticiones y actividades del programa. Usan consecutivamente
el modelo de 4B para evitar una recarga innecesaria; la cronología se consulta después.
El indicador cuenta cada consulta real y el perfil GPU adoptado se mantiene. Los tiempos
del benchmark del día 18 corresponden al flujo anterior; no se presentan como tiempos
de esta nueva distribución de tareas.

En reintentos, el indicador mide el trabajo real de esa ejecución; no suma otra vez
el procesamiento ya reutilizado ni los intentos fallidos anteriores. El detalle de
reutilización se conserva en diagnóstico y en la ayuda al pasar por el indicador.
Los registros anteriores conservan su duración histórica y siguen mostrándola.
