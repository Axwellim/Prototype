# Documentos de referencia

Entrega funcional del 8 de noviembre de 2026. Sustituye la página pendiente de la opción **Documentos de referencia** del sidebar.

## Recorrido disponible

1. Registrar y procesar un documento mediante el módulo existente.
2. Cotejar y guardar la transcripción de cada página desde la revisión documental. El OCR original permanece separado.
3. Revisar y guardar los metadatos después de corregir el texto, para confirmar comisión y movimiento y cerrar la advertencia de revisión pendiente.
4. Abrir Documentos de referencia y seleccionar un candidato del archivo confirmado. El sistema indica páginas o condiciones pendientes; no inventa anotaciones humanas.
5. Registrar procedencia y criterio de validación, grupo de documentos relacionados, conjunto y uso previo en ajustes. Confirmar expresamente el cotejo.
6. Consultar versiones, confirmar otra versión cuando cambia la fuente, retirar/reactivar ejemplos y exportar un conjunto vigente en JSON.

Solo el administrador puede consultar y modificar este catálogo y exportarlo. El rol consulta conserva su acceso al archivo documental, pero no a las referencias.

## Datos conservados

La tabla `referencias_documentales` vincula un único registro por documento, con grupo, partición, hash del original, uso previo en ajustes, estado y versión actual. `versiones_referencia` conserva cada confirmación y retirada sin sobrescribir las anteriores: texto revisado, páginas y sus revisiones humanas, metadatos y revisión de origen, procedencia, observaciones, actor, validador, fecha y hashes.

El tipo público es Oficio y la fecha efectiva utiliza la documental o la de carga según la regla existente, conservando su procedencia. Los originales, sus códigos, las extracciones y revisiones anteriores no se modifican al registrar una referencia. Se reutilizan los controles del original privado y su hash antes de confirmar.

No se incorporan documentos automáticamente. Guardar una referencia no entrena un modelo, no modifica las instrucciones de Gemini/Ollama ni activa embeddings. La integración del catálogo con un clasificador de referencias o un índice semántico es una etapa posterior.

## Conjuntos y controles

- **Referencia:** ejemplos confirmados para preparar el catálogo institucional.
- **Ajuste:** casos destinados a mejorar el sistema.
- **Evaluación final:** documentos declarados independientes, con confirmación adicional y sin uso previo en ajustes.

Grupo y conjunto quedan fijos al primer registro. Un antecedente de uso en ajustes no se borra al desmarcar una casilla, retirar o reactivar la referencia. Los conjuntos no se presentan como automáticamente certificados: la procedencia y el conocimiento del uso anterior siguen requiriendo una persona responsable.

Un original con el mismo SHA-256, un texto coincidente tras normalizar espacios y mayúsculas, o un grupo relacionado no puede registrarse en conjuntos diferentes. Se consideran también las versiones y referencias retiradas. Un bloqueo transaccional común del catálogo serializa esas comprobaciones en PostgreSQL. Se comprueban además la versión del formulario y la huella de las revisiones de texto y metadatos para evitar confirmar datos que cambiaron después de abrirlo.

Las versiones casi idénticas requieren que el responsable les asigne el mismo grupo. No se implementó ni se atribuye detección automática de similitud aproximada.

## Vigencia y exportación

Una referencia activa solo se muestra como vigente si la fuente sigue archivada, completa, fuera de papelera, con todas sus páginas revisadas y con las mismas revisiones de texto y metadatos. Al cambiar la fuente se conserva la referencia anterior, pero se solicita nueva confirmación y se excluye de la exportación vigente. Retirar un ejemplo conserva documento y versiones. Restaurar un documento desde papelera permite recuperar su vigencia si la fuente no cambió.

La exportación exige elegir un conjunto y usa el contrato `referencias-documentales-v1`: casos, documento UUID, grupo, partición, uso en ajustes, versión, hashes, procedencia, responsable, páginas, texto y metadatos. Indica cuántas referencias activas se excluyeron por cambios o disponibilidad. Un conjunto vacío se exporta vacío, sin crear ejemplos ficticios.

Se limita a 500 referencias y 20 MiB de texto por exportación. Cada ejemplo respeta el límite de texto revisado configurado. Se comprueba la longitud acumulada antes de cargar las transcripciones completas. La tabla `control_referencias` contiene únicamente el registro técnico usado para serializar cambios; no es un documento de muestra.

## Instalación y comprobación

La migración `2026_11_08_000002_create_referencias_documentales` ya se aplicó en esta instalación, con respaldo PostgreSQL privado previo. Se verificó que no cambiaron los conteos de documentos, usuarios, archivo, revisiones y transcripciones existentes. El catálogo comenzó con cero referencias y cero versiones.

En otra instalación existente, aplicar las migraciones de Laravel mediante el procedimiento habitual, sin recrear la base ni sus archivos. No se requieren paquetes nuevos, cambios en Python, descarga de modelos ni reprocesar OCR.

Validación: **206 pruebas y 1522 aserciones satisfactorias**, tanto en SQLite como en PostgreSQL de pruebas. Hay once pruebas específicas de autenticación, fuentes revisadas, ausencia de datos ficticios, versiones, vigencia, conjuntos, duplicados, papelera, retirada/reactivación, originales alterados y formularios obsoletos.

Chrome verificó registro real en una base sintética aislada, exportación, exclusión tras cambiar metadatos, nueva confirmación, retirada, historial, bloqueo del rol consulta y pantallas a 1440 y 390 píxeles sin errores JavaScript ni desbordamiento horizontal. Los documentos sintéticos y sus anotaciones no se añadieron a la base institucional.
