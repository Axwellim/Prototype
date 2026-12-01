"""Advertencias heurísticas de captura; no estima exactitud ni modifica imágenes."""
from dataclasses import dataclass

import cv2
import numpy as np


@dataclass(frozen=True)
class CaptureThresholds:
    max_side: int = 1200
    dark_background: float = 80
    uneven_background: float = 65
    blur_variance: float = 50
    document_min_area: float = .30
    perspective_angle: float = 12
    perspective_side_ratio: float = 1.25


def document_outline(gray, thresholds):
    """Contorno candidato en la copia reducida; None ante ausencia o ambigüedad."""
    height, width = gray.shape
    if min(height, width) < 40:
        return None
    smooth = cv2.GaussianBlur(gray, (5, 5), 0)
    edges = cv2.Canny(smooth, 40, 120)
    contours, _ = cv2.findContours(edges, cv2.RETR_LIST, cv2.CHAIN_APPROX_SIMPLE)
    candidates = []
    # El área mínima permite descartar ruido antes de ordenar y analizar contornos.
    large = [contour for contour in contours
             if cv2.contourArea(contour) >= width * height * thresholds.document_min_area]
    for contour in sorted(large, key=cv2.contourArea, reverse=True)[:20]:
        polygon = cv2.approxPolyDP(contour, .02 * cv2.arcLength(contour, True), True)
        if len(polygon) != 4 or not cv2.isContourConvex(polygon):
            continue
        points = polygon.reshape(4, 2)
        if (np.any(points[:, 0] <= width * .015) or np.any(points[:, 0] >= width * .985)
                or np.any(points[:, 1] <= height * .015) or np.any(points[:, 1] >= height * .985)):
            continue
        mask = np.zeros_like(gray)
        cv2.fillConvexPoly(mask, points, 255)
        # Un marco impreso sobre papel claro no delimita necesariamente el documento.
        inside, outside = gray[mask != 0], gray[mask == 0]
        if not outside.size or float(np.percentile(inside, 70)) - float(np.median(outside)) < 25:
            continue
        shape = points.astype(np.float32)
        area = cv2.contourArea(shape)
        duplicate = False
        for previous, previous_area in candidates:
            intersection, _ = cv2.intersectConvexConvex(shape, previous)
            if intersection / max(1, area + previous_area - intersection) > .85:
                duplicate = True
                break
        if not duplicate:
            candidates.append((shape, area))
    if not candidates:
        return None
    candidates.sort(key=lambda candidate: candidate[1], reverse=True)
    if len(candidates) > 1 and candidates[1][1] >= candidates[0][1] * .6:
        return None
    return candidates[0][0]


def perspective_warning(gray, thresholds):
    points = document_outline(gray, thresholds)
    if points is None:
        return False
    sides = np.roll(points, -1, axis=0) - points
    lengths = np.linalg.norm(sides, axis=1)
    if np.any(lengths < 1):
        return False
    incoming = -np.roll(sides, 1, axis=0)
    cosine = np.sum(incoming * sides, axis=1) / (np.roll(lengths, 1) * lengths)
    angles = np.degrees(np.arccos(np.clip(cosine, -1, 1)))
    ratios = [max(lengths[i], lengths[i + 2]) / min(lengths[i], lengths[i + 2]) for i in (0, 1)]
    return bool(np.max(np.abs(angles - 90)) >= thresholds.perspective_angle
                or max(ratios) >= thresholds.perspective_side_ratio)


def capture_warnings(image, thresholds=None):
    thresholds = thresholds or CaptureThresholds()
    # Convertir y reducir una copia; nunca ampliar ni filtrar el original.
    sample = image.convert('L')
    sample.thumbnail((thresholds.max_side, thresholds.max_side))
    gray = np.asarray(sample)
    if min(gray.shape) < 12:
        return []
    warnings = []
    background = float(np.percentile(gray, 90))
    if background < thresholds.dark_background:
        warnings.append('Captura posiblemente demasiado oscura. Revisa el original y considera repetir la fotografía con más luz.')
    # Percentiles por bloques reducen la influencia de letras oscuras sobre papel claro.
    tiles = [float(np.percentile(tile, 85))
             for strip in np.array_split(gray, 6, axis=0)
             for tile in np.array_split(strip, 6, axis=1)]
    spread = float(np.percentile(tiles, 90) - np.percentile(tiles, 10))
    if spread > thresholds.uneven_background:
        warnings.append('Posible iluminación desigual o sombras. Revisa las zonas oscuras y considera repetir la fotografía con iluminación uniforme.')
    contrast = float(np.percentile(gray, 99) - np.percentile(gray, 1))
    gx = cv2.Sobel(gray, cv2.CV_32F, 1, 0)
    gy = cv2.Sobel(gray, cv2.CV_32F, 0, 1)
    edge_fraction = float(np.mean(cv2.magnitude(gx, gy) > 8))
    sharpness = float(cv2.Laplacian(gray, cv2.CV_64F).var())
    # Una página uniforme o un gradiente sin trazos no demuestra desenfoque.
    if contrast >= 25 and .005 <= edge_fraction <= .35 and sharpness < thresholds.blur_variance:
        warnings.append('Posible desenfoque o pérdida de detalle. Comprueba que las letras se distingan y considera repetir la fotografía con la cámara estable.')
    if perspective_warning(gray, thresholds):
        warnings.append('Posible perspectiva marcada en el contorno del documento. Revisa la imagen y considera repetir la captura con la cámara paralela al papel; se conserva la imagen completa.')
    return warnings
