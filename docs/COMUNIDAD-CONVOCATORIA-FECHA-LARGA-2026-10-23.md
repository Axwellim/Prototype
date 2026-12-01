# Sede de convocatoria con fecha y hora intermedias — v63

El oficio GADPRI-288-2026 sitúa explícitamente la reunión del 4 de septiembre, 11h00, en las instalaciones del GAD Parroquial de Imantag. El filtro anterior buscaba reunión y sede con una distancia máxima de 100 caracteres y cortaba en ciertos signos de puntuación. Fechas largas, horarios con dos puntos y abreviaturas podían excluir Casco Parroquial de los candidatos, dejando al modelo únicamente null.

La convocatoria en la sede se analiza ahora por párrafos, sin ese límite de caracteres ni cortes en horarios. Se conserva la necesidad de contexto institucional de Imantag y se excluyen sedes explícitas de otro GAD. Las menciones de contacto en un párrafo separado no se convierten en convocatoria. Se incorporan las instalaciones explícitas del GAD Parroquial de Imantag al catálogo de lugares confirmados. La IA sigue decidiendo si el lugar corresponde a la actividad; no se sustituye un valor por el JSON de referencia.

Suite: 137 pruebas, 930 aserciones. Cobertura nueva de frases largas, fecha intermedia, hora 11:00 a.m., sede completa y abreviada, contactos separados y otro GAD. Se mantiene la cobertura de persistencia y continuación por etapas.

Se encoló el documento 130 con `--solo-comunidad`. La huella inicial de todos los demás campos automáticos es `288e96a489f65a2164c12c80143c6b989639b89c3a0d049090fa40a2ac3ac938`. El alcance solicitado es exclusivamente territorial; esta revisión no certifica ni reescribe el resumen previo.

Resultado real v63: completado sin error en 97428 ms. Ollama seleccionó Casco Parroquial y la huella del resto de los campos permaneció idéntica. Trabajador activo con la mejora para nuevas cargas.
