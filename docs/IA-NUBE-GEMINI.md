# Extracción de metadatos con Gemini

El menú **Debug** permite mantener Ollama local o seleccionar Gemini. El
interruptor «Extraer metadatos con IA» sigue permitiendo conservar solo OCR y PDF.

Para activar la nube, crea una clave en https://aistudio.google.com/apikey con
un proyecto en el **nivel gratuito**, selecciona Gemini, introduce la clave y
guarda. La clave se cifra en la base de datos mediante la clave de Laravel;
no se muestra otra vez. Dejar el campo vacío conserva la clave guardada.

Los modelos actuales ofrecidos son Gemini 3.8 Flash y Gemini 3.5 Flash-Lite,
con cuota gratuita publicada por Google. También se conservan Gemini 2.5 Flash
y Flash-Lite para proyectos que ya tenían acceso: Google limita su disponibilidad
para proyectos nuevos. El nivel de razonamiento se adapta a cada familia de
modelos; no se envía el presupuesto de 2.5 a modelos 3.x. La cuota y disponibilidad
dependen del proyecto y de Google. La aplicación no puede comprobar si el
proyecto tiene facturación: con un proyecto de pago puede haber cargos incluso
usando estos modelos. No activar facturación si se requiere uso exclusivamente
gratuito. No hay cambio de modelo, proveedor ni plan ante una cuota agotada.

Se envía únicamente la transcripción, las instrucciones institucionales y el
esquema JSON, mediante HTTPS al endpoint oficial de Google. En una revisión
parcial también se incluyen los metadatos anteriores del documento. No se
envían imágenes ni PDF. Se hace una consulta por extracción, sin búsquedas web,
herramientas adicionales ni reintentos automáticos. La transcripción no se
trunca: si supera 60.000 caracteres, se solicita revisión.

Se mantienen las reglas de Oficio, Recibido/Enviado, comisiones y comunidades,
así como las validaciones locales del JSON y sus candidatos documentales. La
respuesta incompleta, bloqueada o inválida no se publica. El historial registra
el modelo, tiempos y tokens de la ejecución. La selección se fija al encolar;
las tareas ya encoladas conservan su proveedor. El cambio se aplica a nuevas
extracciones; los documentos anteriores no se reclasifican automáticamente.

El perfil `gemini-metadatos-v14` añade instrucciones generales para escribir el
asunto sin mayúsculas sostenidas y conservar en el resumen tanto la petición como
su finalidad explícita de fondo (distinta de las actividades del evento), con
hasta cuatro frases sin repeticiones telegráficas.
El asunto conserva acción, objeto o finalidad y lugar específico de la gestión
cuando constan, incluso si debe inferirse del cuerpo porque no hay un rótulo de
asunto. La ciudad de emisión y las direcciones de contacto no se usan como lugar
de la actividad sin evidencia.
Los campos restringidos exclusivamente a null se transmiten a Gemini como tipo
JSON null explícito, manteniendo el esquema original para la validación local.
Ambos esquemas se guardan en la solicitud. En convenios bilaterales se distinguen
partes comparecientes de remitente/destinatario, con Oficio y el criterio de
movimiento institucional, sin usar fechas legales ni cláusulas como metadatos.
El resumen conserva las condiciones de disponibilidad de aportes y distingue
vigencia del convenio y cronogramas de anexos. Se reconocen encabezados de
antecedentes con dos puntos o seguidos de salto de línea, incluidos los de cláusulas.
Las circulares con varios bloques «Presente» conservan un destinatario colectivo:
se agrupan cargos e instituciones o territorios sin seleccionar una sola persona
por cercanía al GAD. La validación rechaza una selección individual sin alcance
colectivo ni enumeración suficiente. Cupos por territorio no se interpretan como
un límite global de asistentes.
Los resúmenes conservan requisitos obligatorios de firmas, aprobación previa,
autorizaciones y forma de entrega documental cuando estén expresos. Se distingue
disponibilidad presupuestaria de autorización de gasto y se conserva la secuencia
entre borrador, aprobación y ejecución, sin describir solicitudes como ya aprobadas.
Estas instrucciones se guardan junto con la solicitud para que el hash del
prompt corresponda a lo que realmente se envió. No incluyen respuestas de Ollama
ni referencias revisadas como ejemplos del documento evaluado.

Cuando hay un apartado de antecedentes, o una lista de al menos tres recursos
acompañada de una causa explícita, o una delegación con informe y tareas
complementarias de obtención de información o perifoneo, o coordinación expresa
entre entidades, la misma consulta solicita componentes
auxiliares de resumen (solicitud, motivo, actividades y apoyos). Se validan y
componen en orden para evitar perder la causa y finalidad al abreviar. Se
conservan recursos, compromisos y horarios diferenciados de ingreso e inicio. Los componentes
incluyen las tareas solicitadas en notas finales, sin tratarlas como ya realizadas, y
conservan entidades coordinadoras u organizadoras sin confundirlas con destinatarios,
financiadores ni supervisores citados. Los componentes
permanecen en el diagnóstico: el JSON público conserva los diez campos de siempre.

La política confirmada de actividades locales de Imantag sin otra comunidad
candidata se expresa también en el esquema de generación de la nube: Casco
Parroquial. No se aplica por una mera fecha o membrete, ni si hay otra comunidad
candidata, y no sustituye valores de la respuesta con resultados de Ollama.

Google indica que los servicios gratuitos pueden usar entradas y respuestas
para mejorar sus productos y tener revisión humana. Sus condiciones piden no
enviar datos personales, sensibles o confidenciales. Para esos documentos se
puede mantener Ollama local.

Referencias oficiales:

- Precios y cuotas gratuitas: https://ai.google.dev/gemini-api/docs/pricing
- Crear clave: https://aistudio.google.com/apikey
- API: https://ai.google.dev/api/generate-content
- Condiciones de datos: https://ai.google.dev/gemini-api/terms

La integración se verifica mediante respuestas simuladas en
`ClasificacionGeminiTest`; una comprobación real requiere la clave del usuario.
No introducir claves en pruebas, código fuente o mensajes del chat.

El perfil v14 refuerza la perspectiva del GAD para comunicaciones externas y distingue el objeto audiovisual o cultural de sus beneficios econ?micos secundarios.
