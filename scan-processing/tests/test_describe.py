import json
import tempfile
import unittest
from pathlib import Path
from types import SimpleNamespace

import cv2
import numpy as np

from scanpipe.describe import describe, validate


def reply(stop_reason="end_turn", data=None):
    content = [SimpleNamespace(type="thinking", thinking=""), SimpleNamespace(type="text", text=json.dumps(data or {}))]
    return SimpleNamespace(stop_reason=stop_reason, content=content, model="claude-opus-5-6",
                           usage=SimpleNamespace(input_tokens=3000, output_tokens=400))


class FakeClient:
    def __init__(self, *replies):
        self.replies = list(replies)
        self.calls = []
        self.beta = SimpleNamespace(messages=SimpleNamespace(create=self._create))

    def _create(self, **kwargs):
        self.calls.append(kwargs)
        return self.replies.pop(0)


GOOD = {"matches_category": True, "type": "sofa", "shape": "channel", "count": 7, "rows": 1,
        "main_material": "velvet", "main_color": "CDBEAA", "secondary_material": "velvet", "secondary_color": "#cdbeaa",
        "legs": "none", "handles": "none", "summary": "Lit à tête capitonnée en velours beige.", "confidence": 0.9}


class DescribeTest(unittest.TestCase):
    def setUp(self):
        self.dir = Path(tempfile.mkdtemp())
        self.photos = []
        for i in range(8):
            p = self.dir / f"p{i}.jpg"
            cv2.imwrite(str(p), np.full((2400, 1800, 3), 120 + i, np.uint8))
            self.photos.append(str(p))

    def test_description_is_validated_and_the_catalog_category_decides_the_type(self):
        client = FakeClient(reply(data=GOOD))
        out = describe(self.photos, "beds", "Lit Canal", (180, 218, 130), client=client)
        self.assertTrue(out["ok"])
        spec = out["spec"]
        self.assertEqual(spec["type"], "bed")             # not the "sofa" Claude wrote
        self.assertEqual(spec["main_color"], "#cdbeaa")    # normalized
        self.assertEqual(out["photos_used"], 6)            # at most 6 photos sent
        call = client.calls[0]
        images = [b for b in call["messages"][0]["content"] if b["type"] == "image"]
        self.assertEqual(len(images), 6)
        self.assertEqual(call["model"], "claude-opus-5-6")
        self.assertEqual(call["output_config"]["format"]["type"], "json_schema")
        self.assertIn("server-side-fallback-2026-07-01", call["betas"])
        self.assertIn("180 cm wide", call["messages"][0]["content"][-1]["text"])

    def test_schema_failure_is_asked_once_more_and_refusal_is_reported(self):
        client = FakeClient(reply("schema_enforcement_failed"), reply(data=GOOD))
        self.assertTrue(describe(self.photos, "beds", "", (180, 218, 130), client=client)["ok"])
        self.assertEqual(len(client.calls), 2)
        out = describe(self.photos, "beds", "", (180, 218, 130), client=FakeClient(reply("refusal")))
        self.assertEqual(out["error"], "claude_refused")

    def test_photos_of_something_else_and_unknown_categories(self):
        out = describe(self.photos, "beds", "", (180, 218, 130), client=FakeClient(reply(data={**GOOD, "matches_category": False})))
        self.assertEqual(out["error"], "photos_do_not_match")
        self.assertEqual(describe(self.photos, "kitchen", "", (1, 1, 1), client=FakeClient())["error"], "unsupported_category")

    def test_validate_clamps_out_of_range_values(self):
        spec = validate({**GOOD, "count": 40, "rows": 0, "legs": "chrome", "main_color": "beige", "confidence": 3}, "wardrobe")
        self.assertEqual((spec["count"], spec["rows"], spec["legs"], spec["main_color"], spec["confidence"]), (12, 1, "none", "#cfc8bc", 1.0))


if __name__ == "__main__":
    unittest.main()
