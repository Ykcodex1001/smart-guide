"""Image quality checks for photogrammetry input."""

from __future__ import annotations

import cv2
import numpy as np

MIN_SHORT_SIDE = 720  # px
MIN_SHARPNESS = 60.0  # variance of the Laplacian; lower means blurry
MIN_BRIGHTNESS = 40
MAX_BRIGHTNESS = 220
MIN_IMAGES = 20  # photogrammetry needs heavy overlap between views
DUPLICATE_DIFF = 2.0  # mean abs difference (0-255) below which two frames are near-identical


def sharpness(gray: np.ndarray) -> float:
    return float(cv2.Laplacian(gray, cv2.CV_64F).var())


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
