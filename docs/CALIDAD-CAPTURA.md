# Advertencias de calidad de captura — 6 de noviembre de 2026

Antes de Tesseract se evalúa una copia en gris de hasta 1200 píxeles por lado.
El original no se modifica, no se bloquea la extracción y no se reconstruyen palabras.
Los avisos viajan en las observaciones de la página, visibles en la revisión existente,
tanto para imágenes como para páginas que requieren OCR. No afectan PDF digitales
que se extraen directamente. Se conservan sin duplicarse cuando se confirma un giro.

Criterios iniciales, ajustables mediante CaptureThresholds en capture_quality.py:
- Posible oscuridad: percentil 90 del nivel de gris inferior a 80 (escala 0–255).
- Posible iluminación desigual o sombras: diferencia superior a 65 entre percentiles
  90 y 10 de los fondos estimados en una cuadrícula de 6 por 6 bloques. Cada fondo
  se estima con el percentil 85 para reducir la influencia de las letras.
- Posible desenfoque: varianza del Laplaciano inferior a 50, contraste entre percentiles
  99 y 1 de al menos 25 y proporción de bordes Sobel de magnitud superior a 8 entre
  0,5 % y 35 %. La condición de bordes evita diagnosticar páginas uniformes como borrosas.

Son señales heurísticas, no una medición de exactitud del OCR ni diagnósticos seguros.
Imágenes con gráficos, sombras, texto muy pequeño y patrones distintos pueden generar
falsas alertas u omisiones. Una imagen sin alertas no queda certificada como legible.
Los umbrales deben contrastarse con fotografías institucionales nuevas antes de
atribuirles una mejora cuantitativa. No se afirma detectar texto cortado. La detección de posible perspectiva se describe a continuación.

Se reutilizan OpenCV, NumPy y Pillow. No hay dependencias ni migraciones nuevas.
El perfil de filtros conserva sus decisiones; su mensaje ahora se refiere únicamente
a la necesidad de filtros y no declara ausencia general de degradación.


Validación: 6 pruebas nuevas de captura e integración aprobadas. Suite Python completa:
197 pruebas aprobadas en 165,56 segundos, incluidos los escenarios con Tesseract real.
Permanece la advertencia de deprecación del cliente HTTP de pruebas de Starlette.
No se midió una mejora de exactitud ni se calibraron los umbrales con fotos reales.


## Contorno candidato y posible perspectiva

Se analiza la misma copia reducida con bordes Canny y aproximación de contornos.
Se consideran hasta 20 contornos grandes: convexos, de cuatro vértices y que ocupen
al menos el 30 % de la imagen. Se descartan candidatos que toquen la franja exterior
del 1,5 %, porque no permiten verificar un borde completo. Esto no demuestra que el
texto esté cortado. Se exige además una diferencia de al menos 25 niveles de gris
entre el interior claro (percentil 70) y el fondo exterior (mediana).

Los bordes duplicados se agrupan cuando su intersección sobre unión supera 0,85.
Si queda otro candidato cuya área alcance el 60 % del mayor, la detección se considera
ambigua y no genera un aviso de perspectiva. Ausencia de contorno o ambigüedad nunca
activa recortes ni bloquea el OCR.

En el candidato seleccionado se advierte de posible perspectiva marcada cuando algún
ángulo difiere al menos 12 grados del ángulo recto, o una pareja de lados opuestos
presenta una razón de longitudes de al menos 1,25. Un rectángulo simplemente girado
no cumple estos criterios. Los tres umbrales principales (área, ángulo y razón) son
ajustables mediante CaptureThresholds.

Esta es una detección heurística: un gráfico claro grande puede parecer una hoja y
un documento sobre fondo claro, con bordes ocultos o poco contraste puede no detectarse.
No identificar un contorno no certifica que la captura esté bien alineada. Falta contrastar
los criterios con fotografías institucionales antes de afirmar mejoras cuantitativas.
No se rectifica perspectiva, no se cambia el tamaño del original y no se recorta el fondo.

Pruebas añadidas: trapecio deformado, rectángulo frontal y girado, marco impreso,
figura pequeña, borde incompleto, imagen vacía, varios documentos e integración de
la advertencia por página conservando bytes del original y transcripción literal.

Validación del bloque de perspectiva: 11 pruebas de calidad de captura aprobadas;
suite Python completa con 202 pruebas aprobadas en 158,72 segundos. Se mantiene
la advertencia existente de deprecación del cliente HTTP de pruebas de Starlette.
