"""Orient and calibrate a reconstructed GLB (e.g. from KIRI Engine).

Photogrammetry output has an arbitrary scale and rotation. Using the
product's real dimensions (entered by the merchant), this:
  1. finds the object's main axes (oriented bounding box),
  2. matches them to length / width / height (vertical = the axis whose
     size best fits the height),
  3. keeps the original up direction when it agrees (phone captures are
     usually exported Y-up), otherwise picks one; the merchant can flip it,
  4. applies optional quarter-turn corrections chosen by the merchant,
  5. scales uniformly to the real size and puts the bottom center at the origin.

Textures and materials are kept. Output convention: meters, Y up, longest
horizontal side along X, origin at the center of the bottom face.
"""

from __future__ import annotations

import itertools
from pathlib import Path

import numpy as np
import trimesh

TOLERANCE = 0.05

# Merchant corrections, applied in order after the automatic orientation.
CORRECTIONS = {
    "flip": trimesh.transformations.rotation_matrix(np.pi, [1, 0, 0]),         # upside down
    "turn": trimesh.transformations.rotation_matrix(np.pi / 2, [0, 1, 0]),     # quarter turn on the floor
    "tip_forward": trimesh.transformations.rotation_matrix(np.pi / 2, [1, 0, 0]),
    "tip_side": trimesh.transformations.rotation_matrix(np.pi / 2, [0, 0, 1]),
    "front_back": trimesh.transformations.rotation_matrix(np.pi, [0, 1, 0]),   # front faces the other way
}


def _points(scene: trimesh.Scene) -> np.ndarray:
    pts = []
    for name in scene.graph.nodes_geometry:
        transform, geom_name = scene.graph[name]
        geom = scene.geometry[geom_name]
        if hasattr(geom, "vertices") and len(geom.vertices):
            pts.append(trimesh.transform_points(geom.vertices, transform))
    if not pts:
        raise ValueError("no_geometry")
    return np.vstack(pts)


def _axes_rotation(points: np.ndarray, dims: np.ndarray) -> tuple[np.ndarray, np.ndarray]:
    """Rotation (3x3) mapping the object's box axes to X (length), Y (height), Z (width)."""
    to_origin, extents = trimesh.bounds.oriented_bounds(points)
    axes = to_origin[:3, :3]  # rows: box axes expressed in the original frame
    target = np.array([dims[0], dims[2], dims[1]])  # x=length, y=height, z=width
    best, best_err = None, np.inf
    for perm in itertools.permutations(range(3)):
        e = extents[list(perm)]
        s = np.exp(np.mean(np.log(target / e)))
        err = np.sum(np.abs(np.log(e * s / target)))
        if err < best_err:
            best, best_err = perm, err
    R = axes[list(best)].copy()  # new x, y, z axes as rows

    # Keep the original "up" if the chosen vertical axis is close to it.
    if R[1] @ np.array([0, 1.0, 0]) < 0:
        R[1] *= -1
    if np.linalg.det(R) < 0:
        R[2] *= -1  # proper rotation, never a mirror
    return R, extents[list(best)]


def finish(src: Path, dst: Path, dims_cm: tuple[float, float, float], corrections: list[str] | None = None) -> dict:
    dims = np.array(dims_cm, float) / 100.0  # length, width, height in meters
    scene = trimesh.load(src, force="scene")
    pts = _points(scene)

    R, _ = _axes_rotation(pts, dims)
    M = np.eye(4)
    M[:3, :3] = R
    M[:3, 3] = -R @ pts.mean(0)
    for name in corrections or []:
        if name not in CORRECTIONS:
            raise ValueError(f"unknown_correction:{name}")
        M = CORRECTIONS[name] @ M
    scene.apply_transform(M)

    pts = _points(scene)
    ext = pts.max(0) - pts.min(0)  # x, y, z
    measured = np.array([ext[0], ext[2], ext[1]])  # length, width, height
    scale = float(np.exp(np.mean(np.log(dims / measured))))
    S = np.eye(4)
    S[:3, :3] *= scale
    scene.apply_transform(S)

    pts = _points(scene)
    lo, hi = pts.min(0), pts.max(0)
    T = np.eye(4)
    T[:3, 3] = [-(lo[0] + hi[0]) / 2, -lo[1], -(lo[2] + hi[2]) / 2]
    scene.apply_transform(T)

    final = measured * scale
    deviation = (final - dims) / dims
    dst.parent.mkdir(parents=True, exist_ok=True)
    dst.write_bytes(scene.export(file_type="glb"))

    faces = sum(len(g.faces) for g in scene.geometry.values() if hasattr(g, "faces"))
    textured = any(
        getattr(getattr(g, "visual", None), "kind", None) == "texture" for g in scene.geometry.values()
    )
    return {
        "glb": str(dst),
        "bytes": dst.stat().st_size,
        "faces": int(faces),
        "textured": bool(textured),
        "corrections": corrections or [],
        "calibration": {
            "scale_factor": scale,
            "measured_cm": dict(zip(("length", "width", "height"), (round(float(v) * 100, 1) for v in final))),
            "deviation_pct": dict(zip(("length", "width", "height"), (round(float(v) * 100, 1) for v in deviation))),
            "within_tolerance": bool(np.all(np.abs(deviation) <= TOLERANCE)),
        },
    }
