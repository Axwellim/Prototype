# Revisión de oficios sin numeración — v47

El oficio de la junta de agua podía quedar fuera de la revisión documental reforzada: el disparador anterior cubría invitaciones y actores solapados, pero no una solicitud ordinaria con emisor y destinatario distintos. El flujo anterior podía conservar un número inventado y atribuir el movimiento al GAD por mencionar Imantag.

v47 amplía la revisión independiente a correspondencia formal con destinatario «Presente» y cierre «Atentamente» o «Cordialmente», sin encabezado numerado reconocido. Esta señal no asigna metadatos: activa las etapas de identidad y contenido. El esquema de revisión solo admite identificadores documentales sustentados por el texto, o null cuando no hay ninguno.

Las instituciones literales del cierre ahora incluyen juntas, comités, asociaciones, cabildos y comunidades. Una junta de agua o riego no se identifica como el GAD por compartir su localidad. La categoría no se impone indiscriminadamente a cualquier institución llamada «Junta»: una junta parroquial conserva la evaluación de su identidad. Se admiten líneas vacías antes de «Presente» y se normalizan los saltos de línea solo para leer los candidatos, sin reescribir la transcripción ni sus pasajes.

La etapa de contenido debe conservar organización y representante firmante, además de la petición y su finalidad explícita. La gestión de maquinaria para excavaciones en una vía, incluidas zanjas para redes de servicio, se distingue de una solicitud de conservación o administración del agua sin intervención de obra. Estas instrucciones no contienen el nombre del firmante, la calle ni el resumen de referencia.

El resumen debe narrar petición, propósito y beneficio documentados, sin explicar la clasificación ni rellenar con lo que el texto no menciona. La comisión se verifica al final mediante una consulta independiente que solo devuelve ese campo, sin recibir la clasificación anterior ni el resumen generado. Así una mejora de redacción no puede cambiar silenciosamente la comisión. Esta consulta admite hasta 80 tokens y mantiene el presupuesto global de 540 segundos; si no termina, no se publica una respuesta parcial.

## Verificación

La transcripción está en `laravel/tests/Fixtures/agua-retroexcavadora.txt`; la referencia humana, separada de las solicitudes a Ollama, en `agua-retroexcavadora.referencia.json`. La suite Laravel pasa con 112 pruebas y 780 aserciones. Incluye activación de la revisión sin invitación, junta externa de la misma localidad, ausencia de número, representante, salto de línea antes del destinatario y distinción de una junta parroquial.

La evaluación completa de identidad y contenido con Ollama se conserva en `.tools/agua-v45-verificacion.json` (325584 ms). La mejora del resumen se evaluó por separado en `.tools/agua-v46-verificacion.json` (126600 ms), reutilizando la identidad validada. La verificación final de comisión se conserva en `.tools/agua-v47-verificacion.json`, reutilizando ese resumen e identidad reales. Estos tiempos no deben sumarse ni presentarse como una medición completa desde cero de v47. No se modifican documentos, transcripciones ni metadatos de producción.

Resultado: los seis campos principales coinciden con la referencia revisada: Vialidad, Recibido, 2026-06-01, comunidad null, Oficio y número null. El resumen conserva junta, representante, petición de maquinaria, instalación de tuberías y beneficio explícito de acceso/distribución del agua. La redacción no es idéntica a la referencia y contiene la errata «Parrocial», por lo que no constituye una validación de perfección lingüística ni de generalización a documentos nuevos. La comparación está en `.tools/agua-v47-comparacion.json`. La suite final pasa con 112 pruebas y 780 aserciones.

La versión del clasificador se incrementó a v47 para distinguir estas ejecuciones y evitar reutilizar solicitudes diferentes. El trabajador debe reiniciarse ordenadamente para aplicar las instrucciones. Las revisiones humanas y los resultados anteriores se conservan; no se reencolan automáticamente.
