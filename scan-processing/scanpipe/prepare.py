"""Turn uploaded photos or a video into a validated image set.

Steps 4-5 of the 3D generation pipeline: extract frames from a video, then
reject blurry, dark, low-resolution and duplicate images. The kept images
go to photogrammetry (COLMAP / Meshroom). That reconstruction is run by an
operator in the MVP; it is detected and run automatically when COLMAP is
installed (see reconstruct.py).
"""

from __future__ import annotations

import shutil
from pathlib import Path

import cv2

from . import quality

IMAGE_EXT = {".jpg", ".jpeg", ".png", ".webp"}
VIDEO_EXT = {".mp4", ".mov", ".m4v", ".avi", ".webm"}
TARGET_FRAMES = 80


def extract_frames(video: Path, out_dir: Path, target: int = TARGET_FRAMES) -> list[Path]:
    """Sample frames evenly; around each sample keep the sharpest nearby frame."""
    cap = cv2.VideoCapture(str(video))
    if not cap.isOpened():
        raise ValueError("cannot_read_video")
    total = int(cap.get(cv2.CAP_PROP_FRAME_COUNT)) or 0
    frames: list[Path] = []
    if total <= 0:
        cap.release()
        raise ValueError("cannot_read_video")

    step = max(1, total // target)
    window = max(1, min(step, 5))  # look at a few frames per sample, keep the sharpest
    index = 0
    n = 0
    while index < total and n < target:
        best, best_score = None, -1.0
        for offset in range(window):
            cap.set(cv2.CAP_PROP_POS_FRAMES, index + offset)
            ok, frame = cap.read()
            if not ok:
                break
            score = quality.sharpness(cv2.cvtColor(frame, cv2.COLOR_BGR2GRAY))
            if score > best_score:
                best, best_score = frame, score
        if best is not None:
            path = out_dir / f"frame_{n:04d}.jpg"
            cv2.imwrite(str(path), best, [cv2.IMWRITE_JPEG_QUALITY, 92])
            frames.append(path)
            n += 1
        index += step
    cap.release()
    return frames


def prepare(inputs: list[Path], out_dir: Path, min_images: int | None = None) -> dict:
    """Validate the capture and write the kept images to out_dir/images."""
    images_dir = out_dir / "images"
    images_dir.mkdir(parents=True, exist_ok=True)
    work = out_dir / "extracted"
    work.mkdir(exist_ok=True)

    candidates: list[Path] = []
    method = "photos"
    for path in inputs:
        ext = path.suffix.lower()
        if ext in VIDEO_EXT:
            method = "video"
            candidates += extract_frames(path, work)
        elif ext in IMAGE_EXT:
            candidates.append(path)

    kept, rejected = [], []
    previous = None
    for path in candidates:
        image = cv2.imread(str(path))
        if image is None:
            rejected.append({"file": path.name, "reasons": ["unreadable"]})
            continue
        report = quality.assess(image)
        thumb = quality.thumbnail(image)
        if not report["reasons"] and quality.is_duplicate(thumb, previous):
            report["reasons"].append("duplicate")
        if report["reasons"]:
            rejected.append({"file": path.name, **report})
            continue
        previous = thumb
        target = images_dir / f"img_{len(kept):04d}{path.suffix.lower() if method == 'photos' else '.jpg'}"
        shutil.copyfile(path, target)
        kept.append({"file": target.name, **report})

    shutil.rmtree(work, ignore_errors=True)

    reasons_count: dict[str, int] = {}
    for r in rejected:
        for reason in r["reasons"]:
            reasons_count[reason] = reasons_count.get(reason, 0) + 1

    need = quality.MIN_IMAGES if min_images is None else min_images
    enough = len(kept) >= need
    advice = []
    if not enough:
        advice.append("capture_more_angles")
    if reasons_count.get("blurry", 0) > len(candidates) * 0.3:
        advice.append("move_slower_or_hold_steady")
    if reasons_count.get("too_dark", 0) > len(candidates) * 0.3:
        advice.append("add_light")
    if reasons_count.get("low_resolution"):
        advice.append("use_higher_resolution")

    return {
        "ok": enough,
        "method": method,
        "candidates": len(candidates),
        "kept": len(kept),
        "rejected": len(rejected),
        "min_required": need,
        "rejection_reasons": reasons_count,
        "advice": advice,
        "images": kept,
        "rejected_images": rejected[:50],
    }
