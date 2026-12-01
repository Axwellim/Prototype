# Recuperación de orientación por página

El texto digital válido se extrae directamente. En páginas que necesitan OCR,
primero se realiza la lectura normal. El modo automático aprovecha su TSV:
solo intenta recuperar la orientación si la confianza ponderada de palabras
es inferior a 65 o hay menos de ocho palabras con confianza de al menos 50.
Estos indicadores son señales de lectura insuficiente, no una garantía de exactitud.

La recuperación consulta OSD. Si su resultado no es concluyente, compara copias
reducidas en 0, 90, 180 y 270 grados. Solo acepta una orientación con al menos
ocho palabras reconocibles, confianza ponderada de 55 y diez puntos de ventaja
sobre la siguiente. Ante duda conserva la orientación y registra una advertencia.
Las proporciones de la hoja no determinan el giro: una hoja horizontal legible
puede ser correcta.

Cuando se confirma un giro, se repite el OCR sobre la copia a resolución completa.
La variante registra `rotacion_aplicada`. El PDF de consulta aplica esa corrección
a cada hoja individualmente, también en cargas compuestas. No se modifica el
archivo original ni se rasterizan las capas de los PDF para aplicar la rotación.
Los modos original y comparar también intentan primero su lectura habitual;
su recuperación usa una señal conservadora de palabras funcionales españolas.

Pruebas: `tests/test_orientation.py`, `tests/test_ocr.py`,
`tests/test_automatic_pdf.py` y `tests/test_composition.py` en `procesamiento`.
