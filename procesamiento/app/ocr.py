"""OCR secuencial sobre copias; nunca modifica el documento original."""
import math
import csv
import io
import os
from pathlib import Path
import re
import subprocess
from tempfile import TemporaryDirectory
from time import perf_counter
import warnings

import cv2
import numpy as np
from PIL import Image, ImageOps, UnidentifiedImageError

from .schemas import OcrVariant
from .capture_quality import capture_warnings
from .layout import tsv_lines, render_lines, body_copy, letter_bounds, identification_copy, merge_fragments
from .coverage import text_components, coverage, illumination_copy, retain_missing_words, incomplete_regions, recover_line_starts, recover_missing_bands
from .signatures import read_closing
from .signature_columns import read_signature_columns
from .colored_heading import refine_heading, omit_single_signature
from .paragraphs import reflow_paragraphs, format_ocr_letter
from .list_marks import restore_checkmarks
from .numbered_lists import recover_numbered_list
from .optical_consistency import refine_anchors, retain_reliable_words, check_signature, exclude_decorative_prefix, recover_incomplete_subject, recover_missing_identifier, recover_missing_header
from .tables import detect_tables
from .subject import refine_subject, normalize_office_number
from .formal_regions import recover_formal_regions
from .stationery import recover_stationery, exclude_conagopare_header, exclude_municipal_logo, exclude_institutional_stationery
from .single_signer import read_single_signer
from .clause_document import read_clause_document
from .continuation import recover_continuation
from .addressees import recover_addressees, fragmented_addressees
from .structured_letter import recover_structured_letter
from .formal_blocks import recover_formal_blocks
from .ocr_noise import exclude_ocr_noise
from .regional_coverage import recover_missing_regions, exclude_graphic_letterhead, exclude_graphic_footer


class OcrError(Exception):
    def __init__(self, code, message, status=422):
        super().__init__(message)
        self.code, self.message, self.status = code, message, status


def tesseract(image_path, settings, osd=False, tsv=False, psm=3):
    command = [settings.tesseract_cmd, str(image_path), 'stdout', '-l', 'osd' if osd else 'spa',
               '--psm', '0' if osd else str(psm)]
    if settings.tessdata_dir:
        command += ['--tessdata-dir', settings.tessdata_dir]
    if not osd:
        command += ['--dpi', str(settings.render_dpi)]
    if tsv:
        # No depender del archivo auxiliar configs/tsv: el modelo de precisión
        # puede contener únicamente el idioma entrenado.
        command += ['-c', 'tessedit_create_tsv=1']
    env = dict(os.environ, OMP_THREAD_LIMIT='1')
    try:
        result = subprocess.run(command, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
                                timeout=settings.ocr_timeout_seconds, env=env, check=False,
                                creationflags=subprocess.CREATE_NO_WINDOW if os.name == 'nt' else 0)
    except FileNotFoundError:
        raise OcrError('tesseract_no_disponible', 'No se encontró Tesseract en el servidor.', 503)
    except subprocess.TimeoutExpired:
        raise OcrError('ocr_tiempo_excedido', 'Tesseract superó el tiempo permitido.', 504)
    if result.returncode:
        if b'Error opening data file' in result.stderr or b'Failed loading language' in result.stderr:
            raise OcrError('idioma_no_disponible', 'No se encontró el idioma requerido de Tesseract.', 503)
        raise OcrError('ocr_fallido', 'Tesseract no pudo reconocer esta imagen.')
    return result.stdout.decode('utf-8', errors='replace')


def load_image(path, settings):
    try:
        with warnings.catch_warnings():
            warnings.simplefilter('error', Image.DecompressionBombWarning)
            with Image.open(path) as image:
                expected = {'image/jpeg': 'JPEG', 'image/png': 'PNG'}[settings.input_mime]
                if image.format != expected:
                    raise OcrError('imagen_invalida', 'El contenido no coincide con el formato de la imagen.')
                if image.width * image.height > settings.max_image_pixels:
                    raise OcrError('pixeles_excedidos', 'La imagen supera el límite de píxeles permitido.')
                if getattr(image, 'n_frames', 1) != 1:
                    raise OcrError('imagen_animada', 'Las imágenes animadas no están permitidas.')
                image.verify()
            with Image.open(path) as image:
                # EXIF se aplica en una copia, incluida en las dos variantes comparables.
                return ImageOps.exif_transpose(image).convert('RGBA')
    except OcrError:
        raise
    except (UnidentifiedImageError, OSError, ValueError, Image.DecompressionBombError, Image.DecompressionBombWarning):
        raise OcrError('imagen_invalida', 'La imagen está dañada, no es compatible o supera el límite de píxeles.')


def white_background(image):
    rgba = image.convert('RGBA')
    background = Image.new('RGBA', rgba.size, 'white')
    return Image.alpha_composite(background, rgba).convert('RGB')


def rotated_copy(image, degrees, settings):
    angle = math.radians(degrees)
    width = math.ceil(abs(image.width * math.cos(angle)) + abs(image.height * math.sin(angle)))
    height = math.ceil(abs(image.height * math.cos(angle)) + abs(image.width * math.sin(angle)))
    if width * height > settings.max_image_pixels:
        return image, False
    return image.rotate(degrees, expand=True, fillcolor='white'), True


def orientation_score(raw):
    """Confianza y cantidad de palabras legibles; no depende de nombres concretos."""
    words = []
    for row in csv.DictReader(io.StringIO(raw), delimiter='\t'):
        text = (row.get('text') or '').strip()
        try:
            confidence = float(row.get('conf', -1))
        except (ValueError, TypeError):
            continue
        if sum(char.isalpha() for char in text) >= 3 and confidence >= 0:
            words.append((confidence, min(len(text), 12)))
    if not words:
        return 0., 0
    score = sum(conf * weight for conf, weight in words) / sum(weight for _, weight in words)
    return score, sum(conf >= 50 for conf, _ in words)


def sideways_word_geometry(raw):
    """Tesseract puede leer texto lateral con confianza alta pero orden erróneo."""
    words = [word for line in tsv_lines(raw) for word in line.get('words', [])
             if word.get('conf', -1) >= 50 and sum(char.isalpha() for char in word['text']) >= 4]
    vertical = [word for word in words if word['h'] > word['w'] * 1.4]
    return len(vertical) >= 5 and len(vertical) >= len(words) * .6


def correct_page_orientation(base, source, settings):
    """OSD primero; lectura comparativa acotada cuando no ofrece certeza."""
    notes = []
    rotation = None
    try:
        osd = tesseract(source, settings, osd=True)
        angle = re.search(r'Rotate:\s*(0|90|180|270)\b', osd)
        confidence = re.search(r'Orientation confidence:\s*([\d.]+)', osd)
        if angle and confidence and float(confidence[1]) >= settings.osd_min_confidence:
            rotation = int(angle[1])
    except OcrError as error:
        if error.code == 'tesseract_no_disponible':
            raise
    if rotation is None:
        # Solo copias reducidas para decidir el giro; el OCR final usa toda la resolución.
        sample = base.copy()
        sample.thumbnail((1600, 1600))
        scores = {}
        for angle in (0, 90, 180, 270):
            candidate = sample.rotate(-angle, expand=True, fillcolor='white')
            probe = source.parent / f'orientacion-{angle}.png'
            candidate.save(probe)
            try:
                scores[angle] = orientation_score(tesseract(probe, settings, tsv=True, psm=6))
            except OcrError as error:
                if error.code == 'tesseract_no_disponible':
                    raise
                notes.append('No se completó la comprobación comparativa de orientación; se conserva la fuente para revisión.')
                return base, 0, notes
        ranked = sorted(scores, key=lambda angle: scores[angle][0], reverse=True)
        best, runner = ranked[:2]
        score, count = scores[best]
        if not (count >= 8 and score >= 55 and score - scores[runner][0] >= 10) and any(value[1] >= 8 for value in scores.values()):
            for angle in (0, 90, 180, 270):
                probe_image = illumination_copy(sample.rotate(-angle, expand=True, fillcolor='white'))
                factor = min(1.5, 2400/max(probe_image.size), math.sqrt(settings.max_image_pixels/(probe_image.width*probe_image.height)))
                if factor > 1:
                    probe_image = probe_image.resize((round(probe_image.width*factor),round(probe_image.height*factor)), Image.Resampling.BICUBIC)
                probe_image = probe_image.crop((round(probe_image.width*.06),round(probe_image.height*.06),round(probe_image.width*.94),round(probe_image.height*.94)))
                probe = source.parent / f'orientacion-refinada-{angle}.png'
                probe_image.save(probe)
                try:
                    scores[angle] = orientation_score(tesseract(probe, settings, tsv=True, psm=6))
                except OcrError as error:
                    if error.code == 'tesseract_no_disponible':
                        raise
                    return base, 0, notes + ['No se completó la segunda prueba de orientación; se conserva la fuente.']
            ranked = sorted(scores, key=lambda angle:scores[angle][0],reverse=True)
            best, runner = ranked[:2]
            score,count = scores[best]
            notes.append('Segunda prueba de orientación con iluminación compensada y ampliación acotada tras una lectura inconclusa.')
        if count >= 8 and score >= 55 and score - scores[runner][0] >= 10:
            rotation = best
            notes.append('Orientación verificada mediante lectura comparativa de los cuatro giros de esta página.')
        else:
            notes.append('Orientación no concluyente; se conservó la orientación disponible. Requiere revisión visual.')
            rotation = 0
    if rotation:
        # Transposición exacta de cuartos de vuelta, sin interpolación ni recorte.
        base = base.rotate(-rotation, expand=True, fillcolor='white')
        base.save(source)
        notes.append(f'Orientación corregida {rotation} grados antes de ambas variantes.')
    return base, rotation, notes


def preprocess(image, settings):
    operations = []
    array = np.array(image.convert('RGB'))
    if settings.preprocess_grayscale or settings.preprocess_contrast or settings.preprocess_deskew or settings.preprocess_binarize or settings.preprocess_denoise:
        array = cv2.cvtColor(array, cv2.COLOR_RGB2GRAY)
        operations.append('escala de grises')
    if settings.preprocess_contrast:
        array = cv2.createCLAHE(clipLimit=1.5, tileGridSize=(8, 8)).apply(array)
        operations.append('contraste local moderado')
    if settings.preprocess_denoise:
        array = cv2.medianBlur(array, 3)
        operations.append('reducción de ruido mediana 3x3')
    result = Image.fromarray(array)
    if settings.preprocess_deskew:
        ratio = min(1, 1400 / result.width)
        small = cv2.resize(array, None, fx=ratio, fy=ratio) if ratio < 1 else array
        edges = cv2.Canny(small, 50, 150)
        lines = cv2.HoughLinesP(edges, 1, np.pi / 180, threshold=70, minLineLength=max(40, small.shape[1] // 8), maxLineGap=20)
        angles = []
        if lines is not None:
            for x1, y1, x2, y2 in np.asarray(lines).reshape(-1, 4):
                angle = math.degrees(math.atan2(y2 - y1, x2 - x1))
                if abs(angle) <= 5:
                    angles.append(angle)
        if len(angles) >= 3:
            angle = float(np.median(angles))
            if abs(angle) >= 0.2:
                result, applied = rotated_copy(result, angle, settings)
                if applied:
                    operations.append(f'corrección de inclinación {angle:.2f} grados')
    if settings.preprocess_binarize:
        gray = np.array(result.convert('L'))
        _, binary = cv2.threshold(gray, 0, 255, cv2.THRESH_BINARY + cv2.THRESH_OTSU)
        result = Image.fromarray(binary)
        operations.append('binarización Otsu')
    if settings.preprocess_upscale and result.width < 1600:
        target = 2400 if settings.ocr_mode == 'automatico' else 1600
        factor = min(2.5 if settings.ocr_mode == 'automatico' else 2, target / result.width, math.sqrt(settings.max_image_pixels / (result.width * result.height)))
        if factor > 1.05:
            size = (int(result.width * factor), int(result.height * factor))
            result = Image.fromarray(cv2.resize(np.array(result), size, interpolation=cv2.INTER_CUBIC)) if settings.ocr_mode == 'automatico' else result.resize(size, Image.Resampling.LANCZOS)
            operations.append(f'ampliación {factor:.2f}x')
    return result, operations


def automatic_profile(image, settings):
    """Heurística de imagen, no estimación de precisión del reconocimiento."""
    sample = image.convert('L')
    sample.thumbnail((1400, 1400))
    array = np.array(sample)
    contrast = float(np.percentile(array, 99) - np.percentile(array, 1))
    median = cv2.medianBlur(array, 3)
    noise = float(np.mean(np.abs(array.astype(np.int16) - median.astype(np.int16)) > 35))
    lines = cv2.HoughLinesP(cv2.Canny(array, 50, 150), 1, np.pi / 180, 70,
                            minLineLength=max(40, sample.width // 8), maxLineGap=20)
    angles = []
    if lines is not None:
        for x1, y1, x2, y2 in np.asarray(lines).reshape(-1, 4):
            angle = math.degrees(math.atan2(y2 - y1, x2 - x1))
            if abs(angle) <= 5:
                angles.append(angle)
    skew = abs(float(np.median(angles))) if len(angles) >= 3 else 0
    reasons = []
    if contrast < 110:
        reasons.append('contraste bajo')
    if noise > .08:
        reasons.append('ruido elevado')
    if skew >= .4:
        reasons.append('inclinación leve')
    if image.width < 1400:
        reasons.append('resolución horizontal reducida')
    mode = 'preprocesado' if reasons else 'original'
    profile = settings.model_copy(update={
        'preprocess_grayscale': True, 'preprocess_contrast': contrast < 110,
        'preprocess_denoise': noise > .08, 'preprocess_deskew': skew >= .4,
        'preprocess_upscale': image.width < 1400, 'preprocess_binarize': False,
    })
    note = 'Selección automática v4: ' + mode + ' (' + (', '.join(reasons) or 'sin motivos para activar filtros adicionales') + '). No es una medida de precisión.'
    return mode, profile, note


def recognize(image, settings, temporary_parent=None):
    if image.width * image.height > settings.max_image_pixels:
        raise OcrError('pixeles_excedidos', 'La imagen supera el límite de píxeles.')
    cv2.setNumThreads(1)
    base = white_background(image)
    notes = capture_warnings(base)
    if detect_tables(base):
        notes.append('Se detectó una tabla con filas y columnas; requiere lectura visual para conservar su estructura.')
    with TemporaryDirectory(prefix='imantag-ocr-', dir=temporary_parent) as temporary:
        source = Path(temporary) / 'original.png'
        base.save(source)
        rotation_applied = 0
        variants = []
        if settings.ocr_mode == 'automatico':
            selected, settings, decision = automatic_profile(base, settings)
            notes.append(decision)
            modes = [selected]
        else:
            modes = ['original', 'preprocesado'] if settings.ocr_mode == 'comparar' else [settings.ocr_mode]
        for mode in modes:
            started = perf_counter()
            operations = []
            path = source
            if mode == 'preprocesado':
                processed, operations = preprocess(base, settings)
                path = Path(temporary) / 'preprocesado.png'
                processed.save(path)
            full_text = None
            initial_text = None
            exclusions = []
            regional_readings = []
            scope = 'pagina_completa'
            if settings.ocr_mode == 'automatico':
                raw = tesseract(path, settings, tsv=True)
                score, legible_words = orientation_score(raw)
                if settings.correct_orientation and (score < 65 or legible_words < 8 or sideways_word_geometry(raw)):
                    corrected, rotation_applied, orientation_notes = correct_page_orientation(base, source, settings)
                    if rotation_applied:
                        # Solo se repite la lectura cuando se confirma un giro.
                        variants, corrected_notes = recognize(corrected, settings.model_copy(update={'correct_orientation': False}), temporary_parent)
                        for variant in variants:
                            variant.rotacion_aplicada = rotation_applied
                        return variants, list(dict.fromkeys(notes + orientation_notes + corrected_notes))
                    notes.extend(orientation_notes)
                lines = tsv_lines(raw)
                text = render_lines(lines)
                try:
                    with Image.open(path) as prepared:
                        recovered, region_operations, region_notes = recover_missing_regions(prepared, lines, temporary, settings, tesseract)
                    if region_operations:
                        initial_text=text
                        lines=recovered
                        text=render_lines(lines)
                        operations.extend(region_operations)
                    notes.extend(region_notes)
                except OcrError:
                    notes.append('No se completó una relectura local; se conserva el texto anterior.')
                if lines:
                    with Image.open(path) as prepared:
                        body, exclusions = body_copy(prepared, base, lines, operations)
                        bounds = letter_bounds(lines, prepared.size)
                        identification, identification_box = identification_copy(prepared, lines) if body is not None else (None,None)
                        if body is None:
                            components = text_components(prepared)
                            initial_coverage = coverage(lines,prepared.size,components)
                            if incomplete_regions(lines, prepared.size, components):
                                recovery = illumination_copy(prepared)
                                recovery_path = Path(temporary) / 'iluminacion.png'
                                recovery.save(recovery_path)
                                recovered_lines = tsv_lines(tesseract(recovery_path,settings,tsv=True))
                                recovered_coverage = coverage(recovered_lines,recovery.size,components)
                                if recovered_coverage > initial_coverage + .08:
                                    initial_text = text
                                    lines = retain_missing_words(lines, recovered_lines)
                                    text = render_lines(lines)
                                    operations.append('corrección de iluminación tras detectar zonas sin lectura')
                                    notes.append('Se repitió la lectura de página completa por posibles omisiones. La cobertura de componentes no representa precisión OCR.')
                                if max(initial_coverage,recovered_coverage) < .75:
                                    notes.append('Persisten posibles zonas sin transcribir; coteja la página completa con el original.')
                            try:
                                restored, start_operations = recover_line_starts(prepared, lines, Path(temporary), settings, tesseract)
                                restored, band_operations = recover_missing_bands(prepared, restored, Path(temporary), settings, tesseract)
                                start_operations += band_operations
                            except OcrError:
                                restored, start_operations = lines, []
                                notes.append('No se completó la relectura del inicio de algunas líneas; se conserva la lectura anterior.')
                            if start_operations:
                                if initial_text is None:
                                    initial_text = text
                                lines = restored
                                text = render_lines(lines)
                                operations.extend(start_operations)
                            try:
                                colored=base
                                for operation in operations:
                                    angle=re.search(r'inclinación (-?[\d.]+) grados',operation)
                                    if angle:colored=colored.rotate(float(angle[1]),expand=True,fillcolor='white')
                                colored=colored.resize(prepared.size)
                                revised_subject=refine_subject(colored, lines, temporary, settings, tesseract)
                                revised_subject, header_operations=recover_stationery(prepared,revised_subject,temporary,settings,tesseract)
                                operations.extend(header_operations)
                            except OcrError:
                                revised_subject=lines
                                notes.append('No se completó la relectura del asunto; se conserva la lectura anterior.')
                            if render_lines(revised_subject)!=text:
                                full_text=text
                                lines=revised_subject
                                text=render_lines(lines)
                            try:
                                colored=base
                                for operation in operations:
                                    angle=re.search(r'inclinación (-?[\d.]+) grados',operation)
                                    if angle:colored=colored.rotate(float(angle[1]),expand=True,fillcolor='white')
                                colored=colored.resize(prepared.size)
                                clause_text = recover_structured_letter(colored, lines, Path(temporary), settings, tesseract)
                                if clause_text is None:
                                    clause_text = read_clause_document(prepared, lines, Path(temporary), settings, tesseract)
                            except OcrError:
                                clause_text = None
                                notes.append('No se completó la lectura regional de cláusulas; se conserva la lectura completa.')
                            if clause_text is not None:
                                full_text = text
                                text = clause_text
                                scope = 'contenido_principal'
                                operations.append('lectura regional del contenido impreso con iluminación compensada y orden geométrico de apartados y firmantes')
                                exclusions.append('Zonas auxiliares anteriores al contenido y pies institucionales identificados; conservados en el original y OCR completo.')
                            else:
                                try:
                                    continuation = recover_addressees(prepared, lines, Path(temporary), settings, tesseract) if incomplete_regions(lines,prepared.size,components) or fragmented_addressees(lines) else None
                                    if continuation is None:
                                        continuation = recover_formal_blocks(prepared,lines,Path(temporary),settings,tesseract)
                                    if continuation is None and incomplete_regions(lines,prepared.size,components):
                                        continuation = recover_continuation(prepared, lines, Path(temporary), settings, tesseract)
                                except OcrError:
                                    continuation = None
                                if continuation is not None:
                                    full_text = text
                                    text = continuation
                                    scope = 'contenido_principal'
                                    operations.append('recuperación regional de destinatarios o prosa omitida con orden geométrico')
                                    if re.search(r'https?://',text):
                                        notes.append('Se recuperó un enlace mediante OCR: cotejar sus caracteres, mayúsculas y cifras con la imagen original antes de utilizarlo.')
                                    if re.search(r'correo\s+electr[oó]nico',text,re.I) and '@' not in text:
                                        notes.append('El correo del cuerpo no quedó validado por la relectura óptica; cotejarlo con el original antes de utilizarlo.')
                    if body is not None:
                        full_text = text
                        body_path = Path(temporary) / 'contenido.png'
                        body.save(body_path)
                        body_lines = tsv_lines(tesseract(body_path, settings, tsv=True))
                        body_lines = merge_fragments(body_lines, body.width)
                        components = text_components(body)
                        if incomplete_regions(body_lines, body.size, components):
                            improved_path = Path(temporary) / 'contenido-iluminacion.png'
                            illumination_copy(body).save(improved_path)
                            improved_lines = tsv_lines(tesseract(improved_path, settings, tsv=True))
                            if coverage(improved_lines, body.size, components) > coverage(body_lines, body.size, components) + .04:
                                body_lines = retain_missing_words(body_lines, improved_lines)
                                operations.append('recuperación de iluminación por cobertura insuficiente en una región del cuerpo o pie')
                        if identification is not None:
                            identification_path = Path(temporary) / 'identificacion.png'
                            identification.save(identification_path)
                            # La binarización puede cerrar un «6» y convertirlo en «8».
                            # Preferir primero los trazos originales del recorte.
                            original_identity_path = Path(temporary) / 'identificacion-original.png'
                            with Image.open(path) as prepared:
                                prepared.crop(identification_box).save(original_identity_path)
                            original_raw = tesseract(original_identity_path, settings, tsv=True, psm=6)
                            original_identity = render_lines(tsv_lines(original_raw))
                            if (orientation_score(original_raw)[0] >= 65
                                and re.search(r'OFICIO|CIRCULAR', original_identity, re.I)
                                and re.search(r'[A-Z]{3,12}-\d{1,6}-\d{4}', original_identity)):
                                identity = original_identity
                            else:
                                identity = render_lines(tsv_lines(tesseract(identification_path, settings, tsv=True, psm=6)))
                            identity = '\n'.join(line[:1].upper() + line[1:] if re.search(r'\b(?:enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|octubre|noviembre|diciembre)\b', line, re.I) else line for line in identity.splitlines())
                            source_codes = [word['text'] for line in lines for word in line.get('words', [])
                                            if identification_box[0] <= word['x'] and word['y'] < identification_box[3]
                                            and re.fullmatch(r'[A-Z]{3,12}-\d{1,6}-\d{4}', word['text'])]
                            if len(source_codes) == 1 and source_codes[0] not in identity:
                                identity = '\n'.join(' '.join(word['text'] for word in line.get('words', [])
                                    if word['x'] >= identification_box[0]) for line in lines
                                    if identification_box[1] <= line['y'] < identification_box[3])
                                operations.append('conservación del identificador reconocido en la pasada completa ante discrepancia local')
                            if re.search(r'OFICIO|CIRCULAR',identity,re.I) and re.search(r'\d',identity) and re.search(r'enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|octubre|noviembre|diciembre|\d{1,2}/\d{1,2}',identity,re.I):
                                cutoff = identification_box[3] - bounds[1]
                                body_lines = [line for line in body_lines if line['y'] >= cutoff]
                                body_lines.insert(0,{'text':identity.strip(),'group':('identificacion','local')})
                                operations.append('lectura local de identificación y fecha con inclinación corregida')
                        try:
                            body_lines = refine_subject(body, body_lines, temporary, settings, tesseract)
                        except OcrError:
                            notes.append('No se completó la relectura del asunto; se conserva su lectura previa.')
                        candidate = render_lines(body_lines)
                        try:
                            # Mantener los canales de color: convertir antes a gris
                            # impide separar el sello azul del texto negro.
                            colored = base
                            for operation in operations:
                                angle = re.search(r'inclinación (-?[\d.]+) grados', operation)
                                if angle:
                                    colored = colored.rotate(float(angle[1]), expand=True, fillcolor='white')
                            with Image.open(path) as prepared:
                                colored = colored.resize(prepared.size).crop(bounds)
                            columns = read_signature_columns(colored, body_lines, Path(temporary), settings, tesseract, body_lines, full_text, traces=regional_readings, origin=bounds[:2], page_size=prepared.size)
                            single = None if columns is not None or any(item['discrepancia'] for item in regional_readings) else read_single_signer(colored, body_lines, Path(temporary), settings, tesseract)
                        except OcrError:
                            columns = None
                            single = None
                            notes.append('No se completó la lectura de columnas de firmas; se conserva la lectura regional para revisión.')
                        if columns is not None:
                            candidate = columns
                            operations.append('lectura separada de dos columnas de firmantes con atenuación de tinta azul')
                            operations.append('normalización acotada de abreviaturas, correo y cargos por consistencia con el propio documento')
                            if settings.refinement_tessdata_dir and (Path(settings.refinement_tessdata_dir) / 'spa.traineddata').is_file():
                                operations.append('segunda lectura de líneas impresas con modelo español de precisión configurado')
                            notes.append('Firmantes leídos por columnas. Se aplicaron reglas acotadas de formato y consistencia con el propio documento; cotejar los datos superpuestos con firmas y sellos.')
                        elif single is not None:
                            candidate = single
                            operations.append('separación geométrica de un firmante impreso, sus contactos y el pie institucional; relectura local de nombre y correo')
                            notes.append('Se apartó la rúbrica del firmante impreso y el pie institucional. Los contactos se releen desde el original, sin completarlos con referencias.')
                        if candidate.strip():
                            text = candidate
                            scope = 'contenido_principal'
                            operations.append('lectura por regiones con saltos de línea TSV')
                            notes.append('Se excluyeron zonas auxiliares del texto principal; el OCR de página completa se conserva para revisión.')
                        else:
                            exclusions = []
                            notes.append('La lectura regional quedó vacía; se conservó la lectura de página completa.')
            else:
                text = tesseract(path, settings)
                # En los modos de comparación se conserva la lectura literal habitual.
                tokens = re.findall(r'[a-záéíóúñü]+', text.lower())
                common = {'de', 'la', 'el', 'en', 'del', 'los', 'las', 'para', 'por', 'con', 'que', 'se', 'su', 'una', 'un'}
                if settings.correct_orientation and not (len(tokens) >= 12 and len(set(tokens) & common) >= 4):
                    corrected, rotation_applied, orientation_notes = correct_page_orientation(base, source, settings)
                    if rotation_applied:
                        variants, corrected_notes = recognize(corrected, settings.model_copy(update={'correct_orientation': False}), temporary_parent)
                        for variant in variants:
                            variant.rotacion_aplicada = rotation_applied
                        return variants, list(dict.fromkeys(notes + orientation_notes + corrected_notes))
                    notes.extend(orientation_notes)
            if settings.ocr_mode == 'automatico' and scope == 'pagina_completa' and lines:
                try:
                    with Image.open(path) as prepared:
                        revised, stationery_operations = recover_stationery(prepared, lines, temporary, settings, tesseract)
                    if stationery_operations:
                        if full_text is None:
                            full_text = text
                        lines = revised
                        text = render_lines(lines)
                        operations.extend(stationery_operations)
                        if any(operation.startswith('exclusión del membrete') for operation in stationery_operations):
                            exclusions.append('Membrete decorativo lateral anterior a la fecha; se conserva en el original y en el OCR completo.')
                except OcrError:
                    notes.append('No se completó la recuperación del membrete o la despedida; se conserva la lectura previa.')
                with Image.open(path) as prepared:
                    try:
                        closing_text = read_closing(base, prepared.size, lines, operations, Path(temporary), settings, tesseract)
                    except OcrError as error:
                        if error.code == 'tesseract_no_disponible':
                            raise
                        closing_text = None
                        notes.append('No se completó la lectura local de firmas; se conservó el OCR completo para revisión.')
                if closing_text is not None:
                    full_text = text
                    text = closing_text
                    scope = 'contenido_principal'
                    exclusions.append('Rúbricas, anotaciones manuscritas y zonas auxiliares posteriores al bloque impreso de firmantes; consultar original y OCR completo.')
                    operations.append('lectura local del cierre impreso con atenuación de tinta azul y selección por confianza OCR')
                    notes.append('Cierre con firmas: se separó el texto impreso de las marcas manuscritas. Revisa nombres y cargos superpuestos; la confianza de Tesseract no garantiza exactitud. No se transcribieron firmas ni anotaciones manuscritas.')
                else:
                    try:
                        with Image.open(path) as prepared:
                            prepared_size = prepared.size
                            revised, heading_changed = refine_heading(base, prepared, lines, operations, Path(temporary), settings, tesseract)
                        revised, signature_removed = omit_single_signature(base, prepared_size, revised, operations)
                    except OcrError:
                        heading_changed = signature_removed = False
                        notes.append('No se completó la lectura localizada del encabezado; se conserva el OCR previo.')
                    if heading_changed or signature_removed:
                        full_text = text
                        text = render_lines(revised)
                        if heading_changed:
                            operations.append('lectura por líneas del encabezado impreso azul con alineación local y canal rojo')
                            operations.append('relectura óptica acotada de palabras de dirección y normalización de formato de fecha y correo')
                            notes.append('Se conserva el encabezado del emisor y se vuelve a leer su fecha sin completar datos desde referencias humanas.')
                        if signature_removed:
                            scope = 'contenido_principal'
                            exclusions.append('Trazos azules entre la despedida y un único firmante impreso; OCR previo conservado.')
                            operations.append('separación de rúbrica y firmante impreso sin modificar nombres ni cargos')
            if settings.ocr_mode == 'automatico':
                if scope == 'pagina_completa' and lines:
                    try:
                        with Image.open(path) as prepared:
                            revised, region_operations, region_exclusions = recover_formal_regions(prepared, lines, temporary, settings, tesseract)
                        if region_operations:
                            if full_text is None:
                                full_text = text
                            text = render_lines(revised)
                            operations.extend(region_operations)
                            exclusions.extend(region_exclusions)
                            scope = 'contenido_principal'
                            notes.append('Se separaron zonas gráficas y se comprobaron huecos del oficio mediante lectura localizada; se conserva el OCR completo.')
                    except OcrError:
                        notes.append('No se completó la recuperación localizada del oficio; se conserva su lectura previa.')
                with Image.open(path) as prepared:
                    without_logo=exclude_graphic_letterhead(text,lines,prepared.size)
                    without_logo=exclude_graphic_footer(without_logo,lines,prepared.size)
                if without_logo!=text:
                    if full_text is None:
                        full_text=text
                    text=without_logo
                    exclusions.append('Membrete o pie gráfico de contacto; conservado en el original y OCR completo.')
                    operations.append('exclusión geométrica de membrete y pie gráfico sin retirar texto del cuerpo')
                    scope='contenido_principal'
                with Image.open(path) as prepared:
                    marked = restore_checkmarks(text, lines, prepared)
                if marked != text:
                    if full_text is None:
                        full_text = text
                    text = marked
                    operations.append('recuperación óptica de viñetas de visto confundidas con letras')
                numbered = normalize_office_number(text)
                if numbered != text:
                    if full_text is None:
                        full_text = text
                    text = numbered
                    operations.append('normalización del símbolo de número en identificadores de oficio')
                without_header = exclude_institutional_stationery(exclude_municipal_logo(exclude_conagopare_header(text)))
                if without_header != text:
                    if full_text is None:
                        full_text = text
                    text = without_header
                    scope = 'contenido_principal'
                    operations.append('exclusión del logotipo o pie institucional sin relectura adicional')
                    exclusions.append('Logotipo o banda gráfica institucional; conservados en el original y OCR completo.')
                try:
                    with Image.open(path) as prepared:
                        numbered_list = recover_numbered_list(text, prepared, lines, temporary, settings, tesseract)
                    if numbered_list != text:
                        if full_text is None:
                            full_text = text
                        text = numbered_list
                        operations.append('recuperación óptica localizada de numeración y separación de puntos de lista')
                except OcrError:
                    notes.append('No se pudo confirmar la numeración de una lista; se conserva la lectura anterior.')
                try:
                    with Image.open(path) as prepared:
                        checked, anchor_operations, anchor_notes = refine_anchors(text, prepared, lines, temporary, settings, tesseract)
                        header, header_notes = recover_missing_header(checked, prepared, lines, temporary, settings, tesseract)
                        if header != checked:
                            anchor_operations.append('recuperación conjunta de oficio y fecha omitidos con tres lecturas ópticas coincidentes de cabecera')
                            checked = header
                        anchor_notes.extend(header_notes)
                        recovered, identifier_notes = recover_missing_identifier(checked, prepared, lines, temporary, settings, tesseract)
                        if recovered != checked:
                            anchor_operations.append('recuperación de identificador omitido confirmada con tres lecturas ópticas locales')
                            checked = recovered
                        anchor_notes.extend(identifier_notes)
                        checked, retained = retain_reliable_words(checked, prepared, tsv_lines(raw), temporary, settings, tesseract)
                        subject_checked = recover_incomplete_subject(checked, prepared, lines, temporary, settings, tesseract)
                        if subject_checked != checked:
                            anchor_operations.append('recuperación del final del asunto confirmada por dos lecturas ópticas locales')
                            checked = subject_checked
                        checked, signature_notes = check_signature(checked, prepared, lines, temporary, settings, tesseract)
                        checked = exclude_decorative_prefix(checked, tsv_lines(raw), prepared.size)
                    if checked != text:
                        if full_text is None:
                            full_text = text
                        text = checked
                        operations.extend(anchor_operations)
                        if retained:
                            operations.append('conservación de palabras fiables de la primera lectura frente a deformaciones de pasadas posteriores')
                    notes.extend(anchor_notes)
                    notes.extend(signature_notes)
                except OcrError:
                    notes.append('No se completó el contraste óptico entre lecturas; se conserva el texto anterior.')
                formatted = format_ocr_letter(reflow_paragraphs(text))
                if formatted != text:
                    if full_text is None:
                        full_text = text
                    text = formatted
                    operations.append('reconstrucción de párrafos del cuerpo sin cambiar palabras, encabezados ni firmantes')
            cleaned = exclude_ocr_noise(text, lines if settings.ocr_mode == 'automatico' else ())
            if cleaned != text:
                if full_text is None:
                    full_text = text
                text = cleaned
                scope = 'contenido_principal'
                operations.append('exclusión contextual de fragmentos gráficos aislados y residuos OCR de baja confianza, sin relectura adicional')
                exclusions.append('Fragmentos de ruido gráfico; conservados en el original y en el OCR completo.')
            if len(text) + len(full_text or '') + len(initial_text or '') > settings.max_text_chars:
                raise OcrError('texto_excedido', 'El texto OCR supera el límite permitido.')
            if any(operation.startswith('exclusión del membrete') for operation in operations):
                scope = 'contenido_principal'
            if any(item['discrepancia'] for item in regional_readings):
                notes.append('Hay discrepancias entre lecturas regionales de firmas; se conserv? el texto previo para revisión humana.')
            variants.append(OcrVariant(modo=mode, texto=text, duracion_ms=round((perf_counter() - started) * 1000), operaciones=operations, rotacion_aplicada=rotation_applied,
                                       texto_pagina_completa=full_text, texto_lectura_inicial=initial_text, alcance=scope, exclusiones=exclusions, lecturas_regionales=regional_readings))
        if not any(variant.texto.strip() for variant in variants):
            notes.append('No se reconoció texto en esta imagen; requiere revisión manual.')
        return variants, notes
