# Documentos compuestos

El selector acumula PDF e imágenes aunque se elijan uno por uno. Se admiten varios PDF, con un máximo de 19 archivos y el límite total de tamaño configurado. El navegador conserva el borrador; el servidor guarda todos los componentes en su orden y el procesador conserva el orden interno de cada PDF. Con OCR desactivado se permiten varios PDF con texto digital y se siguen rechazando imágenes.

La composición `composicion_v2` detecta documentos independientes, no bolsas de páginas por tipo. `LimitesDocumentales` reconoce nuevos encabezados, números documentales y comienzos de cartas; los códigos repetidos en cabeceras de continuación no bastan para abrir otro documento. Se separan también cargas formadas exclusivamente por varios oficios o por varias invitaciones. Una tarjeta y una carta del mismo evento se conservan juntas, comparando su contenido distintivo; eventos diferentes se separan.

La primera pieza conserva la identidad de la carga; cada pieza adicional recibe una identidad propia, aunque sea del mismo tipo. `composicion.grupo_uuid` e `instancias` mantienen el vínculo y permiten navegar con las flechas junto a Datos del documento. Cada instancia tiene PDF original, PDF normalizado, transcripción, clasificación y guardado propios. La navegación también está disponible mientras se preparan los datos y en la consulta del archivo, respetando el acceso de cada cuenta.

La separación reutiliza las lecturas disponibles; el oficio vuelve a comprobarse y clasificarse con sus hojas, y la invitación pasa a la transcripción y extracción de metadatos con Gemini. Los textos corregidos y sus referencias se trasladan a la página correspondiente. El usuario confirma y archiva cada instancia por separado.

Se conserva el archivo de origen completo y un respaldo privado de la información previa en `compuestos`. El oficio no pasa a la papelera. La operación se protege con una transacción y bloqueo del documento: si falla, se revierten los cambios y se retiran los archivos recién creados. Repetir una separación terminada devuelve las mismas instancias. Los documentos ya archivados o con metadatos confirmados no se separan automáticamente.

Pruebas: `ComposicionDocumentalTest` cubre oficios independientes del mismo tipo, continuaciones y cabeceras repetidas, invitaciones de eventos distintos, tarjeta y carta del mismo evento, cola automática, PDFs accesibles, navegación, repetición y reversión de errores.

La función manual de organización de páginas fue retirada, incluidas sus rutas, pantalla y herramientas de recomposición. Los documentos distribuidos anteriormente y sus respaldos se conservan; las referencias a instancias sustituidas continúan dirigiendo a los documentos vigentes.
