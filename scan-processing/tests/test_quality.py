import unittest

import cv2
import numpy as np

from scanpipe.quality import assess


class SharpnessTest(unittest.TestCase):
    def photo(self):
        """A sharp, textured product on a large plain wall (common in shops)."""
        rng = np.random.default_rng(1)
        img = np.full((960, 1280, 3), 225, np.uint8)  # plain wall
        product = rng.integers(40, 200, (360, 420, 3), dtype=np.uint8)
        img[420:780, 430:850] = cv2.GaussianBlur(product, (3, 3), 0)
        return img

    def test_sharp_product_on_plain_background_is_kept(self):
        self.assertNotIn('blurry', assess(self.photo())['reasons'])

    def test_out_of_focus_and_shaken_photos_are_rejected(self):
        defocus = cv2.GaussianBlur(self.photo(), (0, 0), 3)
        shaken = cv2.filter2D(self.photo(), -1, np.ones((1, 25)) / 25)
        self.assertIn('blurry', assess(defocus)['reasons'])
        self.assertIn('blurry', assess(shaken)['reasons'])


if __name__ == '__main__':
    unittest.main()
