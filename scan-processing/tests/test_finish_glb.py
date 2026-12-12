import tempfile
import unittest
from pathlib import Path

import numpy as np

try:
    import scipy  # noqa: F401  (needed by trimesh.bounds)
    import trimesh
    from PIL import Image

    from scanpipe.finish_glb import finish
except ImportError:  # optional dependencies
    trimesh = None


def textured_box(path: Path, size, transform):
    box = trimesh.creation.box(extents=size)
    uv = np.random.default_rng(0).random((len(box.vertices), 2))
    tex = Image.fromarray((np.random.default_rng(1).random((64, 64, 3)) * 255).astype(np.uint8))
    box.visual = trimesh.visual.TextureVisuals(uv=uv, image=tex)
    box.apply_transform(transform)
    trimesh.Scene(box).export(path)


@unittest.skipIf(trimesh is None, "trimesh not installed")
class FinishGlbTest(unittest.TestCase):
    def run_case(self, size, transform, dims, corrections=None):
        with tempfile.TemporaryDirectory() as tmp:
            src, dst = Path(tmp) / "in.glb", Path(tmp) / "out.glb"
            textured_box(src, size, transform)
            report = finish(src, dst, dims, corrections)
            out = trimesh.load(dst, force="scene")
            return report, out.bounds

    def test_rotated_scaled_model_is_calibrated(self):
        # Reconstruction at 0.37x scale, tilted arbitrarily, height on the Z axis.
        T = trimesh.transformations.concatenate_matrices(
            trimesh.transformations.translation_matrix([3, -2, 5]),
            trimesh.transformations.rotation_matrix(0.7, [0.3, 1, 0.2]),
            trimesh.transformations.scale_matrix(0.37),
        )
        report, bounds = self.run_case((1.2, 0.8, 0.75), T, (120, 80, 75))
        size = bounds[1] - bounds[0]
        np.testing.assert_allclose(size, [1.2, 0.75, 0.8], atol=0.002)  # x=length, y=height, z=width
        np.testing.assert_allclose(bounds[0][1], 0, atol=1e-6)  # resting on the floor
        np.testing.assert_allclose((bounds[0][[0, 2]] + bounds[1][[0, 2]]) / 2, 0, atol=1e-6)
        self.assertTrue(report["calibration"]["within_tolerance"])
        self.assertTrue(report["textured"])

    def test_wrong_proportions_are_reported(self):
        report, _ = self.run_case((1.2, 0.8, 0.3), np.eye(4), (120, 80, 75))
        self.assertFalse(report["calibration"]["within_tolerance"])

    def test_merchant_corrections(self):
        report, bounds = self.run_case((2.0, 1.6, 1.1), np.eye(4), (200, 160, 110), ["flip", "front_back"])
        np.testing.assert_allclose(bounds[1] - bounds[0], [2.0, 1.1, 1.6], atol=0.002)
        self.assertEqual(["flip", "front_back"], report["corrections"])


if __name__ == "__main__":
    unittest.main()
