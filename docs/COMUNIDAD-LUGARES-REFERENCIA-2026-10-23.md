# Lugares como referencia territorial — v60

El oficio CCPFI-2026 solicita usar el Centro Cívico de la parroquia de Imantag para una reunión general de familias de la Unidad Educativa Imantag. La revisión del usuario establece Casco Parroquial. El esquema v59 no ofrecía esa comunidad porque buscaba nombres comunitarios, centro/cabecera o actividades locales específicas; no reconocía un equipamiento territorial identificado explícitamente en la fuente.

Se incorpora `clasificacion.lugares_comunidades`, un catálogo configurable de lugares confirmados: Centro Cívico de la parroquia de Imantag y Centro Cívico de Imantag → Casco Parroquial. La coincidencia habilita el candidato, pero no sustituye la inferencia: la IA debe comprobar que ese lugar corresponde a la actividad solicitada, no a un contacto o mención incidental. No se asigna automáticamente la comunidad por mencionar cualquier centro cívico, un membrete del GAD o la Unidad Educativa Imantag. Las instrucciones de extracción, revisión e integral y revisión específica reciben ese criterio compartido.

Suite: 132 pruebas, 894 aserciones. Casos de nombres de lugares con y sin acentos/saltos de línea, centro cívico en Pucalpa y menciones institucionales sin actividad territorial. Se conserva la cobertura de revisión de un solo campo sin alterar OCR u otros metadatos.

Se encoló el documento 125 con `--solo-comunidad`, sin copiar el valor esperado a sus datos. Huella inicial de todos los demás campos automáticos: `ae2535ce60841c5f4c36ae6e7066b3ab21ccd12212483e24539da89803706ab4`.

Resultado real v60: completado sin error en 107169 ms. Ollama seleccionó Casco Parroquial; la huella de todos los otros campos permaneció idéntica. Trabajador activo para futuras cargas.
