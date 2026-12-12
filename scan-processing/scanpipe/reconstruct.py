"""Optional automatic photogrammetry with COLMAP.

When the `colmap` binary is installed, runs its automatic reconstructor on
the validated images and produces a textured mesh. The mesh still needs
cleanup, scale calibration and GLB export (Blender), so the result goes to
operator review. Without COLMAP, the job waits for an operator.
"""

from __future__ import annotations

import shutil
import subprocess
from pathlib import Path


def available() -> bool:
    return shutil.which("colmap") is not None


def run(work_dir: Path, timeout: int = 3600) -> dict:
    if not available():
        return {"ran": False, "reason": "colmap_not_installed"}
    workspace = work_dir / "colmap"
    workspace.mkdir(exist_ok=True)
    cmd = [
        "colmap", "automatic_reconstructor",
        "--workspace_path", str(workspace),
        "--image_path", str(work_dir / "images"),
        "--quality", "medium",
    ]
    try:
        proc = subprocess.run(cmd, capture_output=True, text=True, timeout=timeout)
    except subprocess.TimeoutExpired:
        return {"ran": True, "ok": False, "reason": "timeout"}
    meshes = sorted(workspace.glob("dense/*/meshed-*.ply"))
    return {
        "ran": True,
        "ok": proc.returncode == 0 and bool(meshes),
        "mesh": str(meshes[0]) if meshes else None,
        "log_tail": proc.stderr[-2000:],
    }
