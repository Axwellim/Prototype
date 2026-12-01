# Peticiones materiales dentro de invitaciones — 19 de octubre de 2026

La carga 86 conservaba la petición final de apoyo con un regalo sorpresa en el OCR,
pero la decisión v32 devolvió Sociocultura y el resumen fusionó el regalo con los
filtros de agua del programa. El error no se corrigió modificando los metadatos.

v33 destacó las peticiones literales y añadió `peticion_material_id`, un identificador
de fragmento elegido por IA antes de la comisión. La prueba real no resolvió el error:
el modelo siguió devolviendo Sociocultura y evidencia material null. Se conserva esa
respuesta en `.tools/aporte-imantag-metadatos-v33-verificacion.json`.

v34 separa la decisión de comisión/movimiento de la redacción de componentes del resumen.
Ambas usan Qwen 3.5 4B y se ejecutan consecutivamente para mantener el modelo cargado;
después se comprueban los datos temporales con Qwen 2.5 1.5B. Se mantiene GPU automática,
2 hilos CPU, contexto 8192 y el límite global de 540 segundos. El tiempo se mide por
consulta real, sin duplicar etapas.

Las peticiones candidatas son citas del documento con sus identificadores originales;
no son valores de referencia ni reglas que asignen una comisión en el servidor. El modelo
elige libremente entre las seis comisiones. Se valida que la evidencia elegida exista y
se conserva su cita original. El resumen recibe la cita material seleccionada por IA y
debe mantener separadas las actividades del programa y las solicitudes adicionales,
sin presentar una petición como compromiso ya aceptado.

Pasan 98 pruebas con 708 aserciones. Las contrapruebas reales incluyen el oficio original,
el mismo evento sin pedir un regalo, un obsequio con distinta redacción, préstamo de local,
maquinaria vial y delegación ambiental. Los valores esperados se usan solo para evaluar;
las solicitudes a Ollama contienen exclusivamente texto, instrucciones generales y esquema.
No se reentrenaron pesos del modelo. Los resultados reales y la verificación de publicación
se registran al terminar; las pruebas simuladas no se presentan como prueba de exactitud.

La decisión separada v34 todavía falló en el oficio largo, aunque identificó bien un
obsequio en otro evento. v35 incorporó ejemplos sintéticos y presentó primero peticiones
breves conservando sus identificadores. Acertó el original y su cita material, pero el
contraste sin regalo detectó sobreclasificación: interpretó la entrega de filtros del
programa como petición de aportarlos. Estos resultados se conservaron como fallos,
sin presentar el acierto de una sola muestra como validación del ajuste.

v36 usa un par de ejemplos sintéticos con el mismo programa deportivo: uno añade una
petición de obsequio y el otro solo pide presencia para premiar y entregar medallas.
Las instrucciones distinguen asistencia/participación de aportar/donar/prestar/facilitar
un bien. Los ejemplos no contienen nombres, números ni datos de la referencia del usuario.
La prueba real devolvió Bienes y la cita exacta del regalo en el original, y Sociocultura
con evidencia material null al retirar esa petición. La comisión sigue siendo elegida
por IA entre seis opciones; no existe una regla del servidor que cambie Sociocultura
por Bienes al detectar una palabra.

Los resultados reales de v36 quedan en `.tools/contrapruebas-imantag-metadatos-v36-resultados.json`,
con solicitudes y respuestas originales separadas por caso. La reclasificación completa
de la carga 86 se verifica en `.tools/aporte-imantag-metadatos-v36-verificacion.json`.

La carga 86 terminó correctamente en v36. La IA devolvió Bienes, Enviado, 2026-10-12,
comunidad null, Oficio y GADPRI-015-2026. El resumen mantiene separados el programa
de participación/entrega de filtros y el aporte de un regalo sorpresa. El formulario
recibe el JSON de esa ejecución, con Bienes seleccionado. PDF y OCR se conservaron.
La reclasificación reutilizó únicamente la extracción previa idéntica; decisión,
resumen y temporal se consultaron nuevamente. Los 258601 ms registrados corresponden
a esa ejecución, no a una carga nueva desde cero.

No se modifica el tratamiento de invitaciones cargadas mediante su opción específica:
su clasificación fija y el movimiento indicado por el usuario siguen independientes
de este flujo de oficios procesados por IA.

## Resultado de las seis decisiones reales

| Caso | Comisión de IA | Movimiento de IA |
|---|---|---|
| Oficio original con regalo solicitado | Bienes | Enviado |
| Mismo evento sin solicitar regalo | Sociocultura | Enviado |
| Obsequio para otro evento y otra redacción | Bienes | Recibido |
| Préstamo de salón, sillas y parlante | Bienes | Recibido |
| Mantenimiento vial de Piñán | Vialidad | Enviado |
| Delegación para prevención de incendios | Ambiente | Enviado |

Las seis respuestas terminaron completas, eligieron identificadores existentes y
distinguieron correctamente las peticiones materiales evaluadas. En el original,
obsequio y préstamo, las citas seleccionadas son las solicitudes explícitas de apoyo.
En el evento sin regalo y la delegación ambiental, la evidencia material fue null.
Las respuestas esperadas se usaron solo en evaluación, no se enviaron a Ollama.
El informe consolidado está en `.tools/contrapruebas-v36-informe.json`.

El resumen se verificó en el flujo completo del oficio original; los otros cinco casos
comprueban decisión y evidencia, no una evaluación completa de todos sus metadatos.
Esta matriz valida los contrastes probados y no garantiza exactitud universal.
