# Comparación CPU/GPU — 18 de octubre de 2026

Equipo: AMD Ryzen 3 3250U (2 núcleos, 4 hilos), Radeon integrada y Ollama 0.40.3. Se mantuvieron 2 hilos de CPU, contexto 8192, temperatura 0, semilla 42, modelos y solicitudes reales del documento 81. Solo se modificó `num_gpu`.

Cada medición descarga primero el modelo de Ollama: no reutiliza contexto ni etapas. La caché de archivos de Windows no se vacía. Los tiempos incluyen carga, lectura y generación. Se compararon cinco modos por modelo, se repitieron las dos mejores opciones y se añadió una tercera medición cuando los rangos se solapaban o la diferencia entre medianas era menor del 5 %. Las pruebas se ejecutaron secuencialmente con la cola del proyecto pausada.

Se conservaron solicitudes y respuestas completas, métricas del motor, uso real de memoria GPU y comprobaciones de JSON/campos de referencia. Estas comprobaciones se limitan a este documento y no equivalen a una evaluación general de exactitud.

## Extracción: Qwen 2.5 1.5B

| Modo | Mediciones | Mediana (s) | Rango (s) | Memoria del modelo en GPU | Validación |
|---|---:|---:|---:|---:|---|
| Solo CPU | 1 | 179.34 | 179.34–179.34 | 0.0% | Correcta |
| Mixto: 8 capas GPU | 1 | 166.46 | 166.46–166.46 | 37.7% | Correcta |
| Mixto: 16 capas GPU | 1 | 101.82 | 101.82–101.82 | 55.8% | Correcta |
| Mixto: 24 capas GPU | 3 | 87.89 | 82.23–92.71 | 74.7% | Correcta |
| Automático | 3 | 81.66 | 72.40–108.43 | 100.0% | Correcta |

Menor mediana entre opciones válidas: **Automático**, 81.66 s; 2.20 veces más rápido que la referencia CPU medida.

## Clasificación y resumen: Qwen 3.5 4B

| Modo | Mediciones | Mediana (s) | Rango (s) | Memoria del modelo en GPU | Validación |
|---|---:|---:|---:|---:|---|
| Solo CPU | 1 | 312.12 | 312.12–312.12 | 0.0% | Correcta |
| Mixto: 8 capas GPU | 1 | 264.98 | 264.98–264.98 | 30.7% | Correcta |
| Mixto: 16 capas GPU | 1 | 200.32 | 200.32–200.32 | 46.3% | Correcta |
| Mixto: 24 capas GPU | 2 | 168.47 | 167.91–169.02 | 61.9% | Correcta |
| Automático | 2 | 160.11 | 155.34–164.87 | 100.0% | Correcta |

Menor mediana entre opciones válidas: **Automático**, 160.11 s; 1.95 veces más rápido que la referencia CPU medida.

## Comprobación del flujo completo

Con la selección ganadora, el flujo real del clasificador terminó en **248.61 segundos**, sin reutilización de etapas: True. Comparación de los seis campos de referencia: True.

Esta comprobación ejecuta extracción, decisión/componentes y cronología con el código de la aplicación. Se valida y compone el JSON público sin escribir metadatos en producción. No incluye OCR ni subida. La respuesta íntegra se conserva en `verificacion-pipeline.json` junto a las mediciones.

## Configuración conservada

Se conserva `num_gpu=-1` (selección automática) para ambos modelos, Vulkan y GPU integrada habilitados, 2 hilos de CPU y contexto 8192. No se modifican prompts, modelos ni límites de tiempo. En este equipo y documento, forzar reparto mixto no redujo la mediana. Los rangos de extracción automática y 24 capas se solapan; la diferencia es pequeña y no se afirma significación estadística.

## Alcance

El reparto ganador puede diferir por modelo. Las proporciones GPU indican memoria/capas descargadas, no porcentaje de utilización instantánea ni reparto del tiempo. La mejora medida corresponde a estas consultas; no incluye OCR, subida ni toda la interacción del usuario.

No se modificaron documentos, transcripciones, referencias humanas ni metadatos de producción durante el benchmark. Las respuestas originales están en `.tools/benchmark-modos-2026-10-18/`. Las mediciones de variantes no finalistas son únicas; las diferencias pequeñas requieren cautela.

Documentación del motor: https://docs.ollama.com/gpu
