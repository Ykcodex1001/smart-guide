import random
import unittest

from designer import generate, validate_layout
from designer.engine import Room
from designer.geometry import footprint

CATALOG = [
    # id, store, category, price, L, W, H (cm)
    (1, 1, "beds", 85000, 200, 160, 110),
    (2, 3, "beds", 42000, 190, 90, 95),
    (3, 1, "wardrobes", 98000, 150, 60, 210),
    (4, 2, "wardrobes", 60000, 100, 55, 200),
    (5, 1, "nightstands", 12000, 45, 40, 55),
    (6, 3, "dressers", 36000, 120, 45, 85),
    (7, 1, "desks", 32000, 120, 60, 75),
    (8, 3, "shelves", 15000, 80, 30, 180),
    (9, 3, "office-chairs", 14000, 60, 60, 100),
    (10, 2, "sofas", 110000, 220, 90, 85),
    (11, 2, "armchairs", 38000, 85, 80, 90),
    (12, 2, "coffee-tables", 26000, 110, 60, 42),
    (13, 2, "tv-units", 29000, 180, 45, 50),
    (14, 1, "dining-tables", 45000, 160, 90, 76),
    (15, 1, "chairs", 7000, 45, 50, 90),
    (16, 2, "buffets", 40000, 160, 45, 85),
]


def products(ids=None):
    return [
        {"id": i, "store_id": s, "category": c, "price": p, "length": l, "width": w, "height": h}
        for i, s, c, p, l, w, h in CATALOG
        if ids is None or i in ids
    ]


def bedroom(**kw):
    room = {
        "length": 420, "width": 360, "height": 270, "room_type": "bedroom",
        "openings": [
            {"opening_type": "door", "wall_id": "north", "position_x": 20, "width": 90, "height": 210},
            {"opening_type": "window", "wall_id": "east", "position_x": 120, "position_y": 100, "width": 120, "height": 120},
        ],
    }
    room.update(kw)
    return room


def as_validation_items(option, catalog):
    dims = {p["id"]: p for p in catalog}
    return [
        {
            "key": n,
            "length": dims[i["product_id"]]["length"],
            "width": dims[i["product_id"]]["width"],
            "height": dims[i["product_id"]]["height"],
            "position": i["position"],
            "rotation_y": i["rotation_y"],
        }
        for n, i in enumerate(option["items"])
    ]


class GenerateTest(unittest.TestCase):
    def assert_valid(self, room, option, catalog, budget):
        self.assertLessEqual(option["total_price"], budget)
        result = validate_layout({"room": room, "items": as_validation_items(option, catalog)})
        self.assertTrue(result["ok"], result["issues"])
        ids = {p["id"] for p in catalog}
        self.assertTrue(all(i["product_id"] in ids for i in option["items"]))

    def test_bedroom_within_budget_without_collisions(self):
        room, catalog = bedroom(), products()
        res = generate({"room": room, "budget": 250000, "products": catalog})
        self.assertTrue(res["ok"], res)
        for option in res["options"]:
            self.assert_valid(room, option, catalog, 250000)
            self.assertIn("beds", [i["category"] for i in option["items"]])

    def test_nightstands_sit_beside_the_bed_on_the_same_wall(self):
        door_south = [{"opening_type": "door", "wall_id": "south", "position_x": 300, "width": 90, "height": 210}]
        res = generate({"room": bedroom(openings=door_south), "budget": 400000, "products": products()})
        items = res["options"][0]["items"]
        bed = next(i for i in items if i["category"] == "beds")
        stands = [i for i in items if i["category"] == "nightstands"]
        self.assertEqual(2, len(stands))
        self.assertTrue(all(s["wall"] == bed["wall"] for s in stands))

    def test_door_swing_area_stays_free(self):
        room = bedroom()
        res = generate({"room": room, "budget": 400000, "products": products()})
        door = Room.from_dict(room).doors[0]
        dims = {p["id"]: p for p in products()}
        for item in res["options"][0]["items"]:
            p = dims[item["product_id"]]
            rect = footprint(item["position"]["x"] * 100, item["position"]["z"] * 100, p["length"], p["width"], item["rotation_y"])
            self.assertFalse(rect.intersects(door), item)

    def test_budget_too_low_is_explained(self):
        res = generate({"room": bedroom(), "budget": 30000, "products": products()})
        self.assertFalse(res["ok"])
        self.assertEqual("budget_too_low", res["error"]["code"])
        self.assertEqual("beds", res["error"]["category"])
        self.assertEqual(42000, res["error"]["min_price"])

    def test_room_too_small_for_any_bed(self):
        res = generate({"room": bedroom(length=150, width=150, openings=[]), "budget": 500000, "products": products()})
        self.assertFalse(res["ok"])
        self.assertEqual("does_not_fit", res["error"]["code"])

    def test_no_products_in_selected_stores(self):
        res = generate({"room": bedroom(), "budget": 500000, "products": products({10, 11})})
        self.assertEqual("no_products", res["error"]["code"])

    def test_living_room_layout(self):
        room = bedroom(room_type="living-room", length=500, width=400)
        res = generate({"room": room, "budget": 300000, "products": products()})
        self.assertTrue(res["ok"], res)
        best = res["options"][0]
        cats = [i["category"] for i in best["items"]]
        self.assertIn("sofas", cats)
        self.assertIn("coffee-tables", cats)
        sofa = next(i for i in best["items"] if i["category"] == "sofas")
        tv = next((i for i in best["items"] if i["category"] == "tv-units"), None)
        if tv:
            opposite = {"north": "south", "south": "north", "west": "east", "east": "west"}
            self.assertEqual(opposite[sofa["wall"]], tv["wall"])
        self.assert_valid(room, best, products(), 300000)

    def test_dining_room_places_chairs_around_the_table(self):
        room = bedroom(room_type="dining-room", length=450, width=380)
        res = generate({"room": room, "budget": 200000, "products": products()})
        best = res["options"][0]
        self.assertEqual(4, sum(1 for i in best["items"] if i["category"] == "chairs"))
        self.assert_valid(room, best, products(), 200000)

    def test_custom_categories(self):
        res = generate({"room": bedroom(), "budget": 200000, "products": products(), "categories": ["desks", "office-chairs"]})
        self.assertEqual({"desks", "office-chairs"}, {i["category"] for i in res["options"][0]["items"]})

    def test_options_are_distinct(self):
        res = generate({"room": bedroom(), "budget": 300000, "products": products()})
        keys = [tuple(sorted(i["product_id"] for i in o["items"])) for o in res["options"]]
        self.assertEqual(len(keys), len(set(keys)))

    def test_random_rooms_always_produce_valid_layouts(self):
        rng = random.Random(42)
        catalog = products()
        types = ["bedroom", "living-room", "dining-room", "office", "kids-room"]
        for _ in range(300):
            L, W = rng.randint(250, 700), rng.randint(250, 600)
            openings = []
            for _ in range(rng.randint(0, 3)):
                wall = rng.choice(["north", "south", "east", "west"])
                wl = L if wall in ("north", "south") else W
                kind = rng.choice(["door", "window"])
                w = rng.randint(70, 140)
                openings.append({
                    "opening_type": kind, "wall_id": wall, "position_x": rng.randint(0, max(0, wl - w)),
                    "position_y": rng.choice([0, 80, 100]) if kind == "window" else 0, "width": w, "height": 120,
                })
            room = {"length": L, "width": W, "height": 270, "room_type": rng.choice(types), "openings": openings}
            budget = rng.randint(20000, 500000)
            res = generate({"room": room, "budget": budget, "products": catalog})
            if not res["ok"]:
                self.assertIn(res["error"]["code"], {"budget_too_low", "does_not_fit", "no_products"})
                continue
            for option in res["options"]:
                self.assert_valid(room, option, catalog, budget)


class ValidateTest(unittest.TestCase):
    def test_detects_overlap_door_and_outside(self):
        room = bedroom()
        item = {"length": 200, "width": 160, "height": 110, "rotation_y": 0}
        res = validate_layout({"room": room, "items": [
            {**item, "key": "a", "position": {"x": 2.0, "z": 2.0}},
            {**item, "key": "b", "position": {"x": 2.5, "z": 2.0}},
            {**item, "key": "c", "position": {"x": 0.6, "z": 0.8}},
            {**item, "key": "d", "position": {"x": 4.0, "z": 3.5}},
        ]})
        codes = {(i["key"], i["code"]) for i in res["issues"]}
        self.assertIn(("a", "overlaps"), codes)
        self.assertIn(("c", "blocks_door"), codes)
        self.assertIn(("d", "outside_room"), codes)


if __name__ == "__main__":
    unittest.main()
