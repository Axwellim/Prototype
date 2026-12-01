# Seguimiento de proyectos en oficios numerados — v49

El oficio GADPRI-288-2026 evitaba la revisión especializada porque tenía un encabezado numerado válido y actores distintos. La clasificación podía atender al formato de reunión y conservar un resumen que solo repetía el asunto, sin la intervención del proyecto ni los datos de convocatoria.

La revisión se activa ahora también cuando el texto contiene reunión, taller, seguimiento o avances junto con proyecto o subproyecto, aunque tenga numeración. Es una señal de análisis adicional: no asigna una comisión. La IA debe leer el título y objetivos del proyecto y clasificar la coordinación según su finalidad sustantiva.

Las instrucciones distinguen fortalecimiento de economía familiar/comunitaria y riego para producción agropecuaria de conservación ambiental del agua. Una reunión de seguimiento productivo no se convierte en Sociocultura por ser reunión, ni en Ambiente por mencionar reservorios. Un proyecto ambiental o cultural conserva su sector correspondiente; el catálogo completo sigue disponible para la decisión de la IA.

El resumen debe identificar proyecto concreto, beneficiarios e intervención relevante, en lugar de repetir «actividades del proyecto». Conserva representante firmante, período de avances, fecha/hora/lugar de la reunión y coordinación pedida cuando consten, distinguiendo el período revisado de la fecha del evento y de las acciones futuras. Se eliminan comas residuales al delimitar el nombre del emisor en fórmulas «A nombre de…».

La etapa de resumen solo solicita y admite ese campo: se retiraron de su esquema y sus instrucciones las decisiones de comisión. Su validación conserva comisión y actores aunque una respuesta añada campos extra. La comisión mantiene su consulta independiente basada en el documento completo. Esto reduce la incorporación de justificaciones de clasificación dentro de la narración y evita que la redacción cambie otros metadatos.

## Verificación

La transcripción está en `laravel/tests/Fixtures/seguimiento-riego.txt`; la referencia humana, en `seguimiento-riego.referencia.json`. La referencia solo interviene en pruebas y comparación posterior: no se envía a Ollama ni se incorpora a las instrucciones del modelo. No se modifica el documento ni sus metadatos de producción.

Suite Laravel final: 115 pruebas y 804 aserciones. Incluye protección de comisión y actores frente al resumen, activación con encabezado numerado, conservación de código/fecha/movimiento/tipo y recepción de los pasajes con finalidad, hora y lugar. Un caso sintético de seguimiento sanitario también activa la revisión sin restringir su comisión a Económico-Productiva.

La evaluación real completa v48 está en `.tools/seguimiento-riego-v48-verificacion.json` y duró 419360 ms. Acertó los seis campos principales, pero el resumen añadió una valoración sectorial y vinculó incorrectamente al mes revisado las acciones por coordinar. v49 revisó la redacción en `.tools/seguimiento-riego-v49-verificacion.json`, reutilizando identidad y comisión reales de v48. La consulta de resumen duró 148982 ms; no mide un flujo completo desde cero.

Resultado final: los seis campos principales coinciden con la referencia: Económico-Productiva, Enviado, 2026-09-01, comunidad null, Oficio y GADPRI-288-2026. El resumen recupera representante firmante, proyecto de economía familiar comunitaria, reservorios, riego parcelario por goteo, fecha de reunión 04-09-2026, 11:00, instalaciones del GAD y coordinación institucional. No reproduce literalmente la referencia ni implica exactitud garantizada en otros documentos. La comparación está en `.tools/seguimiento-riego-v49-comparacion.json`. Las evaluaciones no modificaron metadatos de producción.

Los modelos, opciones de GPU y presupuesto global de 540 segundos se conservan. El trabajador debe reiniciarse para cargar v49; los resultados anteriores y revisiones humanas se conservan. La validación de este caso no garantiza exactitud en documentos nuevos.
