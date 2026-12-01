# Límite de tiempo de documentos compuestos — 8 de noviembre de 2026

Una carga de nueve imágenes alcanzaba el límite exterior de 120 segundos para todo
el documento. El tamaño comprimido del ZIP no refleja el tiempo necesario para reconocer
todas sus páginas y realizar sus relecturas. Los intentos terminaban como error sin
persistir una extracción parcial, conservando los originales.

Se ajustó la configuración de esta instalación y los ejemplos:

| Capa | Límite |
| --- | --- |
| Procesamiento completo Python | 600 segundos por documento. |
| Conexión HTTP Laravel al procesador | 650 segundos. |
| Tarea documental Laravel | 690 segundos. |
| Reserva/reentrega de la cola | 900 segundos. |

Se mantiene `HTTP + 15 < tarea` y `tarea + 60 < reserva`. El límite de cada llamada
individual a Tesseract no cambia. Continúan los límites de tamaño, páginas, píxeles
y texto. No se eliminan los controles ni se habilita procesamiento ilimitado.

La comparación experimental conserva un presupuesto exterior máximo de 120 segundos,
aunque el tiempo permitido para una extracción documental sea mayor. Sus límites HTTP
y de tarea son independientes. Se añadieron pruebas que comprueban esta separación.

Se comprobó que no hubiera documentos procesándose ni tareas reservadas antes de
reiniciar FastAPI y solicitar el reinicio ordenado del trabajador. El cambio no requiere
migraciones ni modificar los originales, los metadatos o las referencias humanas.

Verificación: 32 pruebas del servicio y de comparación aprobadas. Se reprodujo la carga
problemática en un directorio temporal privado, registrando únicamente tiempos y número
de páginas; este documento no incorpora su transcripción ni se utiliza como evaluación
independiente del OCR.

La reproducción completa terminó en 271.652 ms (4 minutos y 32 segundos), con nueve
páginas y el original intacto. Después de verificar el resultado se volvió a encolar
únicamente el registro afectado mediante el servicio habitual de reintento, conservando
su identidad y sus archivos. La reproducción no se importa manualmente a la base.

El reintento normal concluyó como completado en aproximadamente 4 minutos y 6 segundos:
se guardaron nueve extracciones y se verificaron tanto el hash del original como el del
PDF generado. La tarea posterior de clasificación también terminó. Estas duraciones
corresponden a este caso y no representan una garantía de rendimiento para otros archivos.
