"""Synthetic product photos for testing the reconstruction pipeline.

Ray-casts a textured table (a top on four legs) standing on a textured
floor, from cameras circling it like a merchant walking around the item.
The geometry is known exactly, so the reconstructed model can be checked.
"""

from __future__ import annotations

from pathlib import Path

import cv2
import numpy as np


def table_boxes(length=1.2, width=0.8, height=0.75, top=0.05, leg=0.06):
    """Axis-aligned boxes (min, max) in meters, Y up, centered on the origin."""
    hx, hz = length / 2, width / 2
    boxes = [((-hx, height - top, -hz), (hx, height, hz))]
    for sx in (-1, 1):
        for sz in (-1, 1):
            x0 = sx * hx - (leg if sx > 0 else 0)
            z0 = sz * hz - (leg if sz > 0 else 0)
            boxes.append(((x0, 0.0, z0), (x0 + leg, height - top, z0 + leg)))
    return [(np.array(a, float), np.array(b, float)) for a, b in boxes]


def _hash3(cells: np.ndarray) -> np.ndarray:
    """Pseudo-random value in [0, 1) per integer cell (well mixed, no stripes)."""
    c = cells.astype(np.float64)
    v = np.sin(c[..., 0] * 12.9898 + c[..., 1] * 78.233 + c[..., 2] * 37.719) * 43758.5453
    return v - np.floor(v)


def _texture(points: np.ndarray, base: np.ndarray) -> np.ndarray:
    """View-independent multi-scale blotch texture."""
    t = np.zeros(points.shape[:-1])
    for scale, amp in ((40, 0.5), (110, 0.35), (260, 0.15)):
        t += amp * _hash3(np.floor(points * scale).astype(np.int64))
    return base * (0.45 + 0.75 * t[..., None])


def _look_at(eye, target):
    f = target - eye
    f /= np.linalg.norm(f)
    right = np.cross(f, [0, 1, 0])
    right /= np.linalg.norm(right)
    down = np.cross(f, right)
    R = np.stack([right, down, f])  # world -> camera (x right, y down, z forward)
    return R, -R @ eye


def render(out_dir: Path, n_views=36, size=(960, 1280), focal_px=1100.0, boxes=None, rings=((2.0, 1.1), (2.2, 1.7))) -> dict:
    """Write n_views JPEGs; returns the intrinsics and the object's true size."""
    out_dir.mkdir(parents=True, exist_ok=True)
    boxes = boxes or table_boxes()
    h, w = size
    K = np.array([[focal_px, 0, w / 2], [0, focal_px, h / 2], [0, 0, 1]])
    ys, xs = np.mgrid[0:h, 0:w]
    pix = np.stack([xs + 0.5, ys + 0.5, np.ones_like(xs)], -1).reshape(-1, 3).astype(float)
    rays_cam = pix @ np.linalg.inv(K).T
    light = np.array([0.4, 1.0, 0.3])
    light /= np.linalg.norm(light)
    wood = np.array([60, 110, 170], float)  # BGR
    floor_col = np.array([150, 150, 140], float)

    per_ring = [n_views // len(rings) + (1 if i < n_views % len(rings) else 0) for i in range(len(rings))]
    k = 0
    for (radius, cam_h), count in zip(rings, per_ring):
        for i in range(count):
            a = 2 * np.pi * i / count + (0.3 if cam_h > 1.5 else 0)
            eye = np.array([radius * np.cos(a), cam_h, radius * np.sin(a)])
            R, t = _look_at(eye, np.array([0, 0.35, 0]))
            d = rays_cam @ R  # camera -> world directions (R is orthonormal)
            d /= np.linalg.norm(d, axis=1, keepdims=True)

            best_t = np.full(len(d), np.inf)
            normal = np.zeros_like(d)
            inv = 1.0 / np.where(np.abs(d) < 1e-12, 1e-12, d)
            for lo, hi in boxes:
                t0 = (lo - eye) * inv
                t1 = (hi - eye) * inv
                tmin = np.minimum(t0, t1)
                tnear = tmin.max(1)
                tfar = np.maximum(t0, t1).min(1)
                hit = (tnear < tfar) & (tnear > 0) & (tnear < best_t)
                best_t[hit] = tnear[hit]
                axis = tmin[hit].argmax(1)
                nrm = np.zeros((hit.sum(), 3))
                nrm[np.arange(hit.sum()), axis] = -np.sign(d[hit][np.arange(hit.sum()), axis])
                normal[hit] = nrm
            obj = np.isfinite(best_t)

            tf = -eye[1] / np.where(np.abs(d[:, 1]) < 1e-12, -1e-12, d[:, 1])
            floor = (~obj) & (tf > 0)
            fp = eye + d * tf[:, None]
            floor &= (np.abs(fp[:, 0]) < 1.6) & (np.abs(fp[:, 2]) < 1.6)

            img = np.tile(np.array([200, 195, 190], float), (len(d), 1))
            if obj.any():
                p = eye + d[obj] * best_t[obj, None]
                shade = 0.35 + 0.65 * np.clip(normal[obj] @ light, 0, 1)
                img[obj] = _texture(p, wood) * shade[:, None]
            if floor.any():
                img[floor] = _texture(fp[floor], floor_col) * 0.9
            img = np.clip(img, 0, 255).astype(np.uint8).reshape(h, w, 3)
            cv2.imwrite(str(out_dir / f"view_{k:03d}.jpg"), img, [cv2.IMWRITE_JPEG_QUALITY, 93])
            k += 1

    lo = np.min([b[0] for b in boxes], axis=0)
    hi = np.max([b[1] for b in boxes], axis=0)
    size_m = hi - lo
    return {"K": K, "size_m": {"length": size_m[0], "width": size_m[2], "height": size_m[1]}}
