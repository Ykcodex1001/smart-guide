#!/usr/bin/env python3
"""Prepare a product scan.

    python3 run.py --out <work_dir> <photo-or-video> [more files...]

Writes the validated images to <work_dir>/images and prints a JSON report.
"""

import argparse
import json
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

from scanpipe import reconstruct  # noqa: E402
from scanpipe.prepare import prepare  # noqa: E402


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--out", required=True, type=Path)
    parser.add_argument("--reconstruct", action="store_true", help="run COLMAP when installed")
    parser.add_argument("inputs", nargs="+", type=Path)
    args = parser.parse_args()

    try:
        report = prepare(args.inputs, args.out)
    except ValueError as exc:
        json.dump({"ok": False, "error": str(exc)}, sys.stdout)
        return 2

    report["reconstruction"] = (
        reconstruct.run(args.out) if args.reconstruct and report["ok"] else {"ran": False, "reason": "not_requested" if report["ok"] else "capture_insufficient"}
    )
    report["reconstruction"].setdefault("available", reconstruct.available())
    json.dump(report, sys.stdout)
    return 0


if __name__ == "__main__":
    sys.exit(main())
