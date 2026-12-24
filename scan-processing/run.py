#!/usr/bin/env python3
"""Product scan tools (JSON report on stdout).

  prepare   validate photos / extract video frames into <out>/images
            run.py prepare --out <work_dir> <photo-or-video> [...]
  finish    orient + calibrate a reconstructed GLB to the product's size
            run.py finish --src in.glb --dst out.glb --dims L W H [--correct flip turn ...]
  local     experimental CPU photogrammetry from <work_dir>/images
            run.py local --out <work_dir> --dims L W H
  describe  furniture description from a few photos, with Claude (needs ANTHROPIC_API_KEY)
            run.py describe --category beds --name "Lit" --dims L W H --out spec.json photo1.jpg [...]
  colors    wall and floor colors from room photos
            run.py colors photo1.jpg [photo2.jpg ...] [--walls north south ...]
"""

import argparse
import json
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))


def cmd_prepare(args) -> dict:
    from scanpipe.prepare import prepare

    return prepare(args.inputs, args.out, min_images=args.min_images)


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


def cmd_describe(args) -> dict:
    from scanpipe.describe import describe

    result = describe([str(p) for p in args.photos], args.category, args.name, tuple(args.dims))
    if result.get("ok"):
        args.out.write_text(json.dumps(result["spec"]))
    return result


def cmd_colors(args) -> dict:
    from scanpipe.room_colors import room_colors

    walls = args.walls if args.walls else None
    if walls and len(walls) != len(args.photos):
        return {"ok": False, "error": "walls_count_mismatch"}
    return room_colors(args.photos, [w if w != "-" else None for w in walls] if walls else None)


def main() -> int:
    parser = argparse.ArgumentParser()
    sub = parser.add_subparsers(dest="command", required=True)

    p = sub.add_parser("prepare")
    p.add_argument("--out", required=True, type=Path)
    p.add_argument("--min-images", type=int, default=None)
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

    d = sub.add_parser("describe")
    d.add_argument("--category", required=True)
    d.add_argument("--name", default="")
    d.add_argument("--dims", required=True, nargs=3, type=float, metavar=("L", "W", "H"))
    d.add_argument("--out", required=True, type=Path)
    d.add_argument("photos", nargs="+", type=Path)
    d.set_defaults(func=cmd_describe)

    c = sub.add_parser("colors")
    c.add_argument("photos", nargs="+", type=Path)
    c.add_argument("--walls", nargs="*", default=None, help="wall each photo faces, '-' when unknown")
    c.set_defaults(func=cmd_colors)

    args = parser.parse_args()
    try:
        result = args.func(args)
    except (ValueError, OSError) as exc:
        result = {"ok": False, "error": str(exc)}
    json.dump(result, sys.stdout, default=str)
    return 0 if result.get("ok", True) else 1


if __name__ == "__main__":
    sys.exit(main())
