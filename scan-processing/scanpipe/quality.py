"""Image quality checks for photogrammetry input."""

from __future__ import annotations

import cv2
import numpy as np

MIN_SHORT_SIDE = 720  # px
MIN_SHARPNESS = 50.0  # see sharpness(): sharp photos score in the hundreds, blurred ones ~10
MIN_BRIGHTNESS = 40
MAX_BRIGHTNESS = 220
MIN_IMAGES = 20  # photogrammetry needs heavy overlap between views
DUPLICATE_DIFF = 2.0  # mean abs difference (0-255) below which two frames are near-identical


def sharpness(gray: np.ndarray, grid: int = 8, percentile: float = 90) -> float:
    """Focus of the sharpest parts of the photo (where the product is).

    Measured per tile, keeping the 90th percentile: a plain wall or the sky
    behind a sharp product does not count against it, while a missed focus or
    a shaken phone blurs every tile. Second derivatives are taken along x and
    along y and the weaker one is kept, so shake in one direction (motion
    blur) is caught too.
    """
    g = gray.astype(np.float64)
    dxx = cv2.Sobel(g, cv2.CV_64F, 2, 0, ksize=3)
    dyy = cv2.Sobel(g, cv2.CV_64F, 0, 2, ksize=3)
    h, w = g.shape
    tiles = []
    for i in range(grid):
        for j in range(grid):
            ys, xs = slice(i * h // grid, (i + 1) * h // grid), slice(j * w // grid, (j + 1) * w // grid)
            tiles.append(min(dxx[ys, xs].var(), dyy[ys, xs].var()))
    return float(np.percentile(tiles, percentile))


def assess(image: np.ndarray) -> dict:
    """Quality metrics and the reasons (if any) to reject one image."""
    h, w = image.shape[:2]
    gray = cv2.cvtColor(image, cv2.COLOR_BGR2GRAY) if image.ndim == 3 else image
    metrics = {
        "width": int(w),
        "height": int(h),
        "sharpness": round(sharpness(gray), 1),
        "brightness": round(float(gray.mean()), 1),
    }
    reasons = []
    if min(w, h) < MIN_SHORT_SIDE:
        reasons.append("low_resolution")
    if metrics["sharpness"] < MIN_SHARPNESS:
        reasons.append("blurry")
    if metrics["brightness"] < MIN_BRIGHTNESS:
        reasons.append("too_dark")
    elif metrics["brightness"] > MAX_BRIGHTNESS:
        reasons.append("overexposed")
    return {**metrics, "reasons": reasons}


def thumbnail(image: np.ndarray, size: int = 64) -> np.ndarray:
    gray = cv2.cvtColor(image, cv2.COLOR_BGR2GRAY) if image.ndim == 3 else image
    return cv2.resize(gray, (size, size), interpolation=cv2.INTER_AREA).astype(np.float32)


def is_duplicate(thumb: np.ndarray, previous: np.ndarray | None) -> bool:
    return previous is not None and float(np.abs(thumb - previous).mean()) < DUPLICATE_DIFF
