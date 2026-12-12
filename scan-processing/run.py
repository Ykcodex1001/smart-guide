#!/usr/bin/env python3
"""Prepare a product scan and, optionally, reconstruct it automatically.

    python3 run.py --out <work_dir> [--reconstruct --dims L W H] <photo-or-video> [more files...]

Writes the validated images to <work_dir>/images and prints a JSON report.
With --reconstruct (experimental), also builds <work_dir>/product.glb,
calibrated to the product's dimensions in cm.
"""

import argparse
import json
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

from scanpipe.prepare import prepare  # noqa: E402


def reconstruct_product(work: Path, dims: list[float]) -> dict:
    try:
        from scanpipe.postprocess import finish
        from scanpipe.reconstruct import ReconstructionError, reconstruct
    except ImportError as exc:  # pycolmap / trimesh not installed
        return {"ran": False, "reason": "dependencies_missing", "detail": str(exc)}
    try:
        result = reconstruct(work / "images", work / "recon")
        out = finish(result["mesh"], result["floor_normal"], result["floor_offset"], tuple(dims), work / "product.glb")
    except ReconstructionError as exc:
        return {"ran": True, "ok": False, "reason": str(exc)}
    return {
        "ran": True,
        "ok": out["calibration"]["within_tolerance"],
        "reason": None if out["calibration"]["within_tolerance"] else "dimension_mismatch",
        "registered_images": result["registered_images"],
        **out,
    }


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--out", required=True, type=Path)
    parser.add_argument("--reconstruct", action="store_true", help="build a GLB automatically (experimental)")
    parser.add_argument("--dims", nargs=3, type=float, metavar=("L", "W", "H"), help="product dimensions in cm")
    parser.add_argument("inputs", nargs="+", type=Path)
    args = parser.parse_args()

    try:
        report = prepare(args.inputs, args.out)
    except ValueError as exc:
        json.dump({"ok": False, "error": str(exc)}, sys.stdout)
        return 2

    if not args.reconstruct:
        report["reconstruction"] = {"ran": False, "reason": "not_requested"}
    elif not report["ok"]:
        report["reconstruction"] = {"ran": False, "reason": "capture_insufficient"}
    elif not args.dims:
        report["reconstruction"] = {"ran": False, "reason": "dims_required"}
    else:
        report["reconstruction"] = reconstruct_product(args.out, args.dims)
    json.dump(report, sys.stdout, default=str)
    return 0


if __name__ == "__main__":
    sys.exit(main())
