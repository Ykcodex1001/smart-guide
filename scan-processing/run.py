#!/usr/bin/env python3
"""Product scan tools (JSON report on stdout).

  prepare   validate photos / extract video frames into <out>/images
            run.py prepare --out <work_dir> <photo-or-video> [...]
  finish    orient + calibrate a reconstructed GLB to the product's size
            run.py finish --src in.glb --dst out.glb --dims L W H [--correct flip turn ...]
  local     experimental CPU photogrammetry from <work_dir>/images
            run.py local --out <work_dir> --dims L W H
"""

import argparse
import json
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))


def cmd_prepare(args) -> dict:
    from scanpipe.prepare import prepare

    return prepare(args.inputs, args.out)


def cmd_finish(args) -> dict:
    from scanpipe.finish_glb import finish

    return {"ok": True, **finish(args.src, args.dst, tuple(args.dims), args.correct)}


def cmd_local(args) -> dict:
    from scanpipe.postprocess import finish
    from scanpipe.reconstruct import ReconstructionError, reconstruct

    try:
        result = reconstruct(args.out / "images", args.out / "recon")
        out = finish(result["mesh"], result["floor_normal"], result["floor_offset"], tuple(args.dims), args.out / "product.glb")
    except ReconstructionError as exc:
        return {"ok": False, "error": str(exc)}
    return {"ok": out["calibration"]["within_tolerance"], **out}


def main() -> int:
    parser = argparse.ArgumentParser()
    sub = parser.add_subparsers(dest="command", required=True)

    p = sub.add_parser("prepare")
    p.add_argument("--out", required=True, type=Path)
    p.add_argument("inputs", nargs="+", type=Path)
    p.set_defaults(func=cmd_prepare)

    f = sub.add_parser("finish")
    f.add_argument("--src", required=True, type=Path)
    f.add_argument("--dst", required=True, type=Path)
    f.add_argument("--dims", required=True, nargs=3, type=float, metavar=("L", "W", "H"))
    f.add_argument("--correct", nargs="*", default=[])
    f.set_defaults(func=cmd_finish)

    lo = sub.add_parser("local")
    lo.add_argument("--out", required=True, type=Path)
    lo.add_argument("--dims", required=True, nargs=3, type=float, metavar=("L", "W", "H"))
    lo.set_defaults(func=cmd_local)

    args = parser.parse_args()
    try:
        result = args.func(args)
    except (ValueError, OSError) as exc:
        result = {"ok": False, "error": str(exc)}
    json.dump(result, sys.stdout, default=str)
    return 0 if result.get("ok", True) else 1


if __name__ == "__main__":
    sys.exit(main())
