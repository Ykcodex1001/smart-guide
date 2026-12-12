"""Dominant wall and floor colors from photos of a room.

In a photo taken standing in a room, the floor fills the bottom band and the
walls the middle band. Each band is clustered (k-means in Lab space), very
dark / very bright / highly saturated clusters (shadows, windows, furniture
and decorations) are down-weighted, and the largest remaining cluster wins.
Results from several photos are combined with a median.
"""

from __future__ import annotations

from pathlib import Path

import cv2
import numpy as np

BANDS = {"floor": (0.78, 0.98), "walls": (0.18, 0.55)}


def _dominant(pixels_bgr: np.ndarray, k: int = 5) -> np.ndarray:
    lab = cv2.cvtColor(pixels_bgr.reshape(-1, 1, 3), cv2.COLOR_BGR2LAB).reshape(-1, 3).astype(np.float32)
    criteria = (cv2.TERM_CRITERIA_EPS + cv2.TERM_CRITERIA_MAX_ITER, 20, 1.0)
    _, labels, centers = cv2.kmeans(lab, k, None, criteria, 3, cv2.KMEANS_PP_CENTERS)
    counts = np.bincount(labels.ravel(), minlength=k).astype(float)
    L = centers[:, 0] * 100 / 255
    chroma = np.hypot(centers[:, 1] - 128, centers[:, 2] - 128)
    weight = counts * np.where((L > 12) & (L < 97), 1.0, 0.15) * np.where(chroma < 60, 1.0, 0.4)
    best = centers[int(np.argmax(weight))]
    return cv2.cvtColor(best.reshape(1, 1, 3).astype(np.uint8), cv2.COLOR_LAB2BGR).reshape(3)


def _hex(bgr: np.ndarray) -> str:
    b, g, r = (int(v) for v in bgr)
    return f"#{r:02x}{g:02x}{b:02x}"


def photo_colors(path: Path) -> dict[str, np.ndarray] | None:
    img = cv2.imread(str(path))
    if img is None:
        return None
    h, w = img.shape[:2]
    scale = 320 / max(h, w)
    img = cv2.resize(img, (max(1, int(w * scale)), max(1, int(h * scale))), interpolation=cv2.INTER_AREA)
    h, w = img.shape[:2]
    out = {}
    for name, (y0, y1) in BANDS.items():
        band = img[int(h * y0): int(h * y1), int(w * 0.08): int(w * 0.92)]
        out[name] = _dominant(band.reshape(-1, 3))
    return out


def room_colors(photos: list[Path], walls: list[str | None] | None = None) -> dict:
    """walls[i] optionally names the wall (north/south/west/east) photo i faces."""
    walls = walls or [None] * len(photos)
    floor, all_walls, per_wall = [], [], {}
    for path, wall in zip(photos, walls):
        c = photo_colors(path)
        if c is None:
            continue
        floor.append(c["floor"])
        all_walls.append(c["walls"])
        if wall:
            per_wall.setdefault(wall, []).append(c["walls"])
    if not floor:
        return {"ok": False, "error": "no_readable_photos"}
    med = lambda xs: np.median(np.array(xs), axis=0)
    return {
        "ok": True,
        "floor_color": _hex(med(floor)),
        "wall_color": _hex(med(all_walls)),
        "wall_colors": {w: _hex(med(v)) for w, v in per_wall.items()},
        "photos_used": len(floor),
    }
