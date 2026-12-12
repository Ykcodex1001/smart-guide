"""Mesh cleanup, orientation, scale calibration and GLB export.

Steps 8-10 of the 3D generation pipeline. The output follows the platform's
model convention: meters, Y up, origin at the center of the bottom face,
longest horizontal side along X, front facing +Z.
"""

from __future__ import annotations

from pathlib import Path

import fast_simplification
import numpy as np
import trimesh
from scipy.spatial import cKDTree

MAX_FACES = 60_000  # mobile-friendly
DIMENSION_TOLERANCE = 0.05  # 5%, the same rule as for uploaded models


def _rotation_to(a: np.ndarray, b: np.ndarray) -> np.ndarray:
    """Rotation matrix taking unit vector a onto unit vector b."""
    a = a / np.linalg.norm(a)
    b = b / np.linalg.norm(b)
    v = np.cross(a, b)
    c = float(a @ b)
    if np.linalg.norm(v) < 1e-12:
        return np.eye(3) if c > 0 else np.diag([1.0, -1.0, -1.0])
    vx = np.array([[0, -v[2], v[1]], [v[2], 0, -v[0]], [-v[1], v[0], 0]])
    return np.eye(3) + vx + vx @ vx * (1 / (1 + c))


def load_mesh(path: Path) -> trimesh.Trimesh:
    mesh = trimesh.load(path, process=False, force="mesh")
    if not isinstance(mesh, trimesh.Trimesh) or len(mesh.faces) == 0:
        raise ValueError("empty_mesh")
    return mesh


def align_to_floor(mesh: trimesh.Trimesh, floor_normal: np.ndarray, floor_offset: float) -> trimesh.Trimesh:
    """Floor plane becomes y = 0 with +Y up; drop anything below it."""
    R = _rotation_to(floor_normal, np.array([0.0, 1.0, 0.0]))
    v = mesh.vertices @ R.T
    v[:, 1] += floor_offset  # n·x + d = 0 maps to y = 0
    mesh = trimesh.Trimesh(v, mesh.faces, vertex_colors=mesh.visual.vertex_colors, process=False)
    keep = (v[mesh.faces][:, :, 1] > -1e-6).all(axis=1)
    mesh.update_faces(keep)
    mesh.remove_unreferenced_vertices()
    return mesh


def keep_main_parts(mesh: trimesh.Trimesh, min_share: float = 0.02) -> trimesh.Trimesh:
    parts = mesh.split(only_watertight=False)
    if not parts:
        return mesh
    total = sum(len(p.faces) for p in parts)
    kept = [p for p in parts if len(p.faces) >= min_share * total]
    return trimesh.util.concatenate(kept) if len(kept) > 1 else kept[0]


def orient(mesh: trimesh.Trimesh) -> trimesh.Trimesh:
    """Longest horizontal side along X; footprint centered; resting on y = 0."""
    xz = mesh.vertices[:, [0, 2]]
    center = xz.mean(0)
    cov = np.cov((xz - center).T)
    evals, evecs = np.linalg.eigh(cov)
    major = evecs[:, np.argmax(evals)]
    # Refine with the minimum-area bounding rectangle near the PCA angle.
    base = np.arctan2(major[1], major[0])
    best_angle, best_area = base, np.inf
    for delta in np.radians(np.arange(-45, 45.5, 0.5)):
        a = base + delta
        rot = np.array([[np.cos(a), np.sin(a)], [-np.sin(a), np.cos(a)]])
        p = xz @ rot.T
        ext = p.max(0) - p.min(0)
        area = ext[0] * ext[1]
        if area < best_area:
            best_area, best_angle = area, a
            best_ext = ext
    a = best_angle
    if best_ext[1] > best_ext[0]:
        a += np.pi / 2
    c, s = np.cos(a), np.sin(a)
    # Rotation about Y taking the major direction onto +X.
    Ry = np.array([[c, 0, s], [0, 1, 0], [-s, 0, c]])
    v = mesh.vertices @ Ry.T
    lo, hi = v.min(0), v.max(0)
    v[:, 0] -= (lo[0] + hi[0]) / 2
    v[:, 2] -= (lo[2] + hi[2]) / 2
    v[:, 1] -= lo[1]
    return trimesh.Trimesh(v, mesh.faces, vertex_colors=mesh.visual.vertex_colors, process=False)


def calibrate(mesh: trimesh.Trimesh, length_cm: float, width_cm: float, height_cm: float) -> tuple[trimesh.Trimesh, dict]:
    """Uniform scale to the product's real dimensions (least squares on log
    ratios); reports the remaining deviation per dimension."""
    ext = mesh.extents  # x (length), y (height), z (width), arbitrary units
    measured = np.array([ext[0], ext[2], ext[1]])
    target = np.array([length_cm, width_cm, height_cm]) / 100.0
    scale = float(np.exp(np.mean(np.log(target / measured))))
    mesh = mesh.copy()
    mesh.vertices *= scale
    final = measured * scale
    deviation = (final - target) / target
    report = {
        "scale_factor": scale,
        "measured_cm": {k: round(float(v) * 100, 1) for k, v in zip(("length", "width", "height"), final)},
        "deviation_pct": {k: round(float(v) * 100, 1) for k, v in zip(("length", "width", "height"), deviation)},
        "within_tolerance": bool(np.all(np.abs(deviation) <= DIMENSION_TOLERANCE)),
    }
    return mesh, report


def simplify(mesh: trimesh.Trimesh, max_faces: int = MAX_FACES) -> trimesh.Trimesh:
    if len(mesh.faces) <= max_faces:
        return mesh
    ratio = 1 - max_faces / len(mesh.faces)
    v, f = fast_simplification.simplify(mesh.vertices.astype(np.float32), mesh.faces.astype(np.int32), target_reduction=ratio)
    # Carry colors over from the nearest original vertex.
    _, idx = cKDTree(mesh.vertices).query(v)
    colors = mesh.visual.vertex_colors[idx]
    return trimesh.Trimesh(v, f, vertex_colors=colors, process=False)


def export_glb(mesh: trimesh.Trimesh, path: Path) -> None:
    mesh.fix_normals()
    path.parent.mkdir(parents=True, exist_ok=True)
    material = trimesh.visual.material.PBRMaterial(metallicFactor=0.0, roughnessFactor=0.8, doubleSided=True)
    mesh.visual = trimesh.visual.ColorVisuals(mesh, vertex_colors=mesh.visual.vertex_colors)
    scene = trimesh.Scene()
    scene.add_geometry(mesh, node_name="furniture", geom_name="furniture")
    glb = trimesh.exchange.gltf.export_glb(scene, include_normals=True)
    path.write_bytes(glb)
    del material


def finish(mesh_path: Path, floor_normal: np.ndarray, floor_offset: float, dims_cm: tuple[float, float, float], out_glb: Path) -> dict:
    mesh = load_mesh(mesh_path)
    mesh = align_to_floor(mesh, floor_normal, floor_offset)
    mesh = keep_main_parts(mesh)
    mesh = orient(mesh)
    mesh, calibration = calibrate(mesh, *dims_cm)
    mesh = simplify(mesh)
    export_glb(mesh, out_glb)
    return {
        "glb": str(out_glb),
        "faces": int(len(mesh.faces)),
        "vertices": int(len(mesh.vertices)),
        "bytes": out_glb.stat().st_size,
        "calibration": calibration,
    }
