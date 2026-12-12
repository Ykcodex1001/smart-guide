# AI design engine (Python)

Selects **real catalog products** and arranges them in a room. It only uses the products passed in the request: it never creates, invents or substitutes a product.

Pure Python 3.10+ standard library, no dependencies. The Laravel backend calls it through `run.py` (JSON on stdin, JSON on stdout); see `backend/app/Services/DesignEngine.php`.

## How it works

1. **Template per room type** (`designer/rules.py`): which categories go in a bedroom, living room, dining room, office or kids' room, in priority order, how many of each, and their usual share of the budget. The first category is required (a bedroom needs a bed).
2. **Three strategies:** balanced, economy and premium aim at different price points for each category. Identical results are merged, so a request can return fewer than three options.
3. **Hard budget:** a product is chosen only if the budget can still cover the cheapest option of every remaining required category.
4. **Placement rules per category:**
   - against a wall: beds and sofas centered, storage in corners, TV unit facing the sofa;
   - beside an anchor: nightstands next to the bed;
   - in front of an anchor: coffee table before the sofa, office chair at the desk;
   - around a table: dining chairs;
   - free-standing: armchairs, the dining table (with space kept on every side).
5. **Constraints checked on every placement:**
   - inside the room;
   - no overlap with other furniture;
   - door swing areas kept free;
   - nothing taller than a window's sill in front of it;
   - usage space in front of beds, wardrobes and desks;
   - at least 45% of the floor left free for walking.
6. **When nothing fits,** it returns `no_products`, `budget_too_low` (with the cheapest price) or `does_not_fit`, plus a suggestion.

## Coordinates

All input lengths are in cm. Output positions are in meters (Unity units).

- Floor: x along the room length, z along the width, y up. The origin is the corner where the north and west walls meet.
- Walls: north z=0, south z=width, west x=0, east x=length. An opening's `position_x` is its offset from the wall's start (the end with the smaller x or z).
- `rotation_y`: 0, 90, 180 or 270 degrees, clockwise seen from above (the Unity convention). It is the direction the furniture's front faces: 0 faces +z (against the north wall), 90 faces +x.
- Models are expected in meters, Y up, front facing +Z, with the origin at the center of the bottom face. The item's `position` is that origin.

## Usage

```bash
echo '{"action":"generate","budget":250000,
  "room":{"length":420,"width":360,"height":270,"room_type":"bedroom",
          "openings":[{"opening_type":"door","wall_id":"south","position_x":300,"width":90,"height":210}]},
  "products":[{"id":1,"store_id":1,"category":"beds","price":85000,"length":200,"width":160,"height":110}]}' \
  | python3 run.py
```

Actions:
- `generate` returns `{ok, options:[{strategy, items, total_price, remaining_budget, floor_coverage, skipped}]}`, or `{ok:false, error}`.
- `validate` checks an edited layout and returns `{ok, issues:[{key, code}]}`, where `code` is one of `outside_room`, `overlaps`, `blocks_door`, `blocks_window`.

## Tests

```bash
python3 -m unittest discover -s tests -t .
```

Includes a randomized test of 300 rooms that checks every generated design stays within budget and has no collisions.

## Limits (MVP)

- Furniture is placed only at quarter turns (0/90/180/270°).
- Rooms are rectangles.
- Product variants are not used during generation; they can be switched in the editor.
- Walking paths are approximated by usage zones and the floor-coverage cap, not by a path search.
