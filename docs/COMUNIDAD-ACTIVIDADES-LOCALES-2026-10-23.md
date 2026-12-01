# Comunidad de actividades locales — v59

El oficio GADPRI-015-2026 identifica una Feria de Salud y Nutrición Imantag. La revisión del usuario establece Casco Parroquial como comunidad para ese ámbito local. El filtro anterior solo admitía el nombre canónico o la expresión comunidad de Imantag: para este texto dejaba exclusivamente null y el modelo no podía elegir Casco Parroquial.

El esquema incorpora Casco Parroquial como candidato cuando constan centro/cabecera/casco de Imantag o una feria, festival, fiesta o jornada vinculada explícitamente con Imantag. No asigna el valor por coincidencia: el modelo debe distinguir el ámbito de una actividad local de un membrete, fecha, contacto o referencia a toda la parroquia. Otra comunidad específicamente beneficiaria conserva su prioridad. El criterio se incluye en las instrucciones de extracción, revisión formal y análisis integral.

Se añade `clasificacion:encolar UUID --solo-comunidad`: una consulta específica devuelve comunidad e identificador de un pasaje. Los demás metadatos automáticos se conservan, al igual que el OCR y las revisiones humanas. No se permite combinar la opción con solo-movimiento. La selección debe pertenecer a los candidatos y tener evidencia cuando no sea null. Las respuestas y alcance parcial se conservan en la ejecución y se recalcula el código de sistema si corresponde por el segmento territorial.

Pruebas: 131 pruebas, 889 aserciones. Cubren candidatos territoriales, exclusión de Imantag como membrete o ámbito parroquial general, otra comunidad, rechazo de selección sin evidencia, conservación de la respuesta original y recorrido por el trabajador sin alterar los demás campos ni el OCR.

Antes del reanálisis del documento 123, la huella SHA-256 de los campos automáticos excepto comunidad era `b740110069aa670bbebef97b87721b2025fa59084fccb00b32bdce02de17147d`. Se encoló la revisión específica con v59 sin copiar el valor de la referencia en los datos.

Resultado real: completado sin error en 76807 ms. Ollama seleccionó Casco Parroquial. La huella de todos los otros campos es idéntica a la anterior, por lo que solo cambió comunidad en los metadatos automáticos. El trabajador permanece activo con v59.
