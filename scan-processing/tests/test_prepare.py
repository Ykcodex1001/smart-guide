import tempfile
import unittest
from pathlib import Path

import cv2
import numpy as np

from scanpipe import quality
from scanpipe.prepare import prepare


def textured(seed: int, size=(1080, 1440), blur=0, brightness=1.0) -> np.ndarray:
    rng = np.random.default_rng(seed)
    img = (rng.random((size[0] // 8, size[1] // 8, 3)) * 255).astype(np.uint8)
    img = cv2.resize(img, (size[1], size[0]), interpolation=cv2.INTER_NEAREST)
    if blur:
        img = cv2.GaussianBlur(img, (0, 0), blur)
    return np.clip(img * brightness, 0, 255).astype(np.uint8)


class QualityTest(unittest.TestCase):
    def test_detects_problems(self):
        self.assertEqual([], quality.assess(textured(1))["reasons"])
        self.assertIn("blurry", quality.assess(textured(1, blur=12))["reasons"])
        self.assertIn("too_dark", quality.assess(textured(1, brightness=0.1))["reasons"])
        self.assertIn("low_resolution", quality.assess(textured(1, size=(480, 640)))["reasons"])


class PrepareTest(unittest.TestCase):
    def test_photos_are_filtered(self):
        with tempfile.TemporaryDirectory() as tmp:
            tmp = Path(tmp)
            inputs = []
            for i in range(24):
                p = tmp / f"p{i}.jpg"
                cv2.imwrite(str(p), textured(i, blur=12 if i % 6 == 0 else 0))
                inputs.append(p)
            dup = tmp / "dup.jpg"
            cv2.imwrite(str(dup), textured(23))
            inputs.append(dup)

            report = prepare(inputs, tmp / "out")

            self.assertEqual("photos", report["method"])
            self.assertEqual(4, report["rejection_reasons"]["blurry"])
            self.assertEqual(1, report["rejection_reasons"]["duplicate"])
            self.assertEqual(20, report["kept"])
            self.assertTrue(report["ok"])
            self.assertEqual(20, len(list((tmp / "out" / "images").iterdir())))

    def test_too_few_good_photos(self):
        with tempfile.TemporaryDirectory() as tmp:
            tmp = Path(tmp)
            inputs = []
            for i in range(8):
                p = tmp / f"p{i}.jpg"
                cv2.imwrite(str(p), textured(i, blur=12))
                inputs.append(p)
            report = prepare(inputs, tmp / "out")
            self.assertFalse(report["ok"])
            self.assertIn("capture_more_angles", report["advice"])
            self.assertIn("move_slower_or_hold_steady", report["advice"])

    def test_video_frames_are_extracted(self):
        with tempfile.TemporaryDirectory() as tmp:
            tmp = Path(tmp)
            video = tmp / "walk.mp4"
            writer = cv2.VideoWriter(str(video), cv2.VideoWriter_fourcc(*"mp4v"), 10, (1280, 720))
            for i in range(120):
                writer.write(textured(i, size=(720, 1280)))
            writer.release()

            report = prepare([video], tmp / "out")

            self.assertEqual("video", report["method"])
            self.assertGreaterEqual(report["kept"], 20)
            self.assertTrue(report["ok"])


if __name__ == "__main__":
    unittest.main()
