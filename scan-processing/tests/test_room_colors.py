import tempfile
import unittest
from pathlib import Path

import cv2
import numpy as np

from scanpipe.room_colors import room_colors


def room_photo(wall_bgr, floor_bgr, seed=0):
    """A synthetic room photo: wall, a dark sofa and a bright window, floor below."""
    rng = np.random.default_rng(seed)
    img = np.zeros((720, 960, 3), np.uint8)
    img[:500] = wall_bgr
    img[500:] = floor_bgr
    img[150:330, 600:800] = (250, 250, 250)   # window
    img[360:560, 100:420] = (40, 60, 150)     # red sofa
    noise = rng.normal(0, 6, img.shape)
    return np.clip(img + noise, 0, 255).astype(np.uint8)


def close(hex_color, bgr, tol=18):
    r, g, b = int(hex_color[1:3], 16), int(hex_color[3:5], 16), int(hex_color[5:7], 16)
    return max(abs(r - bgr[2]), abs(g - bgr[1]), abs(b - bgr[0])) <= tol


class RoomColorsTest(unittest.TestCase):
    def test_finds_wall_and_floor_colors(self):
        green_wall, oak_floor = (170, 200, 160), (90, 140, 190)
        with tempfile.TemporaryDirectory() as tmp:
            paths = []
            for i in range(3):
                p = Path(tmp) / f"r{i}.jpg"
                cv2.imwrite(str(p), room_photo(green_wall, oak_floor, i))
                paths.append(p)
            res = room_colors(paths)
        self.assertTrue(res["ok"])
        self.assertTrue(close(res["wall_color"], green_wall), res)
        self.assertTrue(close(res["floor_color"], oak_floor), res)

    def test_per_wall_colors(self):
        with tempfile.TemporaryDirectory() as tmp:
            a, b = Path(tmp) / "a.jpg", Path(tmp) / "b.jpg"
            cv2.imwrite(str(a), room_photo((220, 220, 225), (80, 80, 80)))
            cv2.imwrite(str(b), room_photo((60, 120, 200), (80, 80, 80)))
            res = room_colors([a, b], ["north", "east"])
        self.assertTrue(close(res["wall_colors"]["north"], (220, 220, 225)))
        self.assertTrue(close(res["wall_colors"]["east"], (60, 120, 200)))


if __name__ == "__main__":
    unittest.main()
