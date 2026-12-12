"""Design generation: pick real products within budget and place them.

Input and output are plain dicts (JSON). All lengths are centimeters except
output positions, which are meters (Unity units). See README.md.
"""

from __future__ import annotations

import math
from dataclasses import dataclass, field

from .geometry import (
    WALL_ROTATION,
    Rect,
    against_wall,
    footprint,
    front_zone,
    opening_rect,
    wall_length,
)
from .rules import (
    DOOR_CLEARANCE,
    FREE_STEP,
    MIN_GAP,
    ROOM_TEMPLATES,
    STRATEGIES,
    WALL_STEP,
    rule_for,
)

MAX_FLOOR_COVERAGE = 0.55  # keep at least 45% of the floor free for walking
CANDIDATES_PER_CATEGORY = 8


@dataclass
class Placed:
    product: dict
    category: str
    rect: Rect
    rotation: int
    zone: Rect | None
    wall: str | None = None
    offset: float | None = None  # distance from wall start, for wall items
    anchor: "Placed | None" = None

    def to_output(self) -> dict:
        cx, cz = self.rect.center
        return {
            "product_id": self.product["id"],
            "store_id": self.product.get("store_id"),
            "category": self.category,
            "price": float(self.product["price"]),
            "position": {"x": round(cx / 100, 3), "y": 0.0, "z": round(cz / 100, 3)},
            "rotation_y": self.rotation % 360,
            "wall": self.wall,
        }


@dataclass
class Room:
    length: float
    width: float
    height: float
    room_type: str
    doors: list[Rect] = field(default_factory=list)
    windows: list[tuple[Rect, float]] = field(default_factory=list)  # (zone, sill height)

    @classmethod
    def from_dict(cls, d: dict) -> "Room":
        room = cls(float(d["length"]), float(d["width"]), float(d["height"]), d.get("room_type", "bedroom"))
        for o in d.get("openings", []):
            wall, pos, w = o["wall_id"], float(o["position_x"]), float(o["width"])
            if o["opening_type"] == "door":
                room.doors.append(opening_rect(wall, pos, w, w + DOOR_CLEARANCE, room.length, room.width))
            else:
                zone = opening_rect(wall, pos, w, 15, room.length, room.width)
                room.windows.append((zone, float(o.get("position_y") or 0)))
        return room

    @property
    def area(self) -> float:
        return self.length * self.width


class Layout:
    def __init__(self, room: Room):
        self.room = room
        self.items: list[Placed] = []

    @property
    def covered(self) -> float:
        return sum(p.rect.area for p in self.items)

    def is_companion(self, item_anchor: Placed | None, other: Placed) -> bool:
        """An item may sit in the usage zone of the item it belongs to."""
        a = item_anchor
        while a is not None:
            if a is other:
                return True
            a = a.anchor
        return False

    def fits(self, rect: Rect, zone: Rect | None, height: float, anchor: Placed | None = None) -> bool:
        room = self.room
        if not rect.inside(room.length, room.width):
            return False
        if zone is not None and not zone.inside(room.length, room.width):
            return False
        if any(rect.intersects(d) for d in room.doors):
            return False
        if zone is not None and any(zone.intersects(d) for d in room.doors):
            return False
        if any(rect.intersects(w) and height > sill for w, sill in room.windows):
            return False
        for p in self.items:
            if rect.intersects(p.rect, MIN_GAP):
                return False
            related = self.is_companion(anchor, p) or (p.anchor is not None and self.is_companion(anchor, p.anchor))
            # Nothing may stand in another item's usage zone, except the items
            # that belong to it (a chair at its desk, a coffee table at its sofa).
            if p.zone is not None and rect.intersects(p.zone) and not related:
                return False
            if zone is not None and zone.intersects(p.rect) and not related:
                return False
        return self.covered + rect.area <= MAX_FLOOR_COVERAGE * room.area

    def find(self, category: str) -> Placed | None:
        return next((p for p in self.items if p.category == category), None)

    def place(self, product: dict, category: str) -> Placed | None:
        rule = rule_for(category)
        kind = rule["placement"]
        if kind == "beside":
            return self._place_beside(product, category, rule)
        if kind == "front_of":
            anchor = self.find(rule["anchor"])
            if anchor is None:
                return None
            if category == "chairs":
                return self._place_around(product, category, anchor)
            return self._place_front_of(product, category, rule, anchor)
        if kind == "free":
            return self._place_free(product, category, rule)
        return self._place_wall(product, category, rule)

    # --- strategies -------------------------------------------------------

    def _place_wall(self, product: dict, category: str, rule: dict) -> Placed | None:
        room = self.room
        L, D, H = float(product["length"]), float(product["width"]), float(product["height"])
        best: tuple[float, Placed] | None = None
        for wall in WALL_ROTATION:
            wl = wall_length(wall, room.length, room.width)
            if L > wl:
                continue
            steps = int((wl - L) // WALL_STEP)
            offsets = {round(i * WALL_STEP, 2) for i in range(steps + 1)} | {round(wl - L, 2), round((wl - L) / 2, 2)}
            for off in sorted(offsets):
                cx, cz, rot = against_wall(wall, off, L, D, room.length, room.width)
                rect = footprint(cx, cz, L, D, rot)
                zone = front_zone(rect, rot, rule["clearance"])
                if not self.fits(rect, zone, H):
                    continue
                score = self._wall_score(category, rule, wall, off, L, wl)
                if best is None or score < best[0]:
                    best = (score, Placed(product, category, rect, rot, zone, wall, off))
        return self._commit(best[1]) if best else None

    def _wall_score(self, category: str, rule: dict, wall: str, off: float, L: float, wl: float) -> float:
        """Lower is better."""
        center_dist = abs(off + L / 2 - wl / 2)
        corner_dist = min(off, wl - L - off)
        if category in ("beds", "sofas"):
            # Centered on a long wall.
            return center_dist - wl * 0.5
        if rule.get("faces"):
            target = self.find(rule["faces"])
            if target is not None and target.wall is not None:
                opposite = {"north": "south", "south": "north", "west": "east", "east": "west"}[target.wall]
                return center_dist + (0 if wall == opposite else 10_000)
            return center_dist
        # Storage and desks go to corners, out of the way.
        return corner_dist

    def _place_beside(self, product: dict, category: str, rule: dict) -> Placed | None:
        anchor = self.find(rule["anchor"])
        if anchor is None or anchor.wall is None:
            return None
        room = self.room
        L, D, H = float(product["length"]), float(product["width"]), float(product["height"])
        anchor_len = float(anchor.product["length"])
        for off in (anchor.offset - L - MIN_GAP, anchor.offset + anchor_len + MIN_GAP):
            if off < 0:
                continue
            cx, cz, rot = against_wall(anchor.wall, off, L, D, room.length, room.width)
            rect = footprint(cx, cz, L, D, rot)
            if self.fits(rect, None, H, anchor):
                return self._commit(Placed(product, category, rect, rot, None, anchor.wall, off, anchor))
        return None

    def _place_front_of(self, product: dict, category: str, rule: dict, anchor: Placed) -> Placed | None:
        L, D, H = float(product["length"]), float(product["width"]), float(product["height"])
        gap = rule.get("gap", 40)
        rot = anchor.rotation
        acx, acz = anchor.rect.center
        a = anchor.rect
        dist = gap + D / 2
        if rot == 0:
            cx, cz = acx, a.z1 + dist
        elif rot == 180:
            cx, cz = acx, a.z0 - dist
        elif rot == 90:
            cx, cz = a.x1 + dist, acz
        else:
            cx, cz = a.x0 - dist, acz
        # Chairs at a desk face the desk; tables share the anchor's orientation.
        item_rot = (rot + 180) % 360 if category == "office-chairs" else rot
        rect = footprint(cx, cz, L, D, item_rot)
        zone = front_zone(rect, item_rot, rule["clearance"])
        if self.fits(rect, zone, H, anchor):
            return self._commit(Placed(product, category, rect, item_rot, zone, None, None, anchor))
        return None

    def _place_around(self, product: dict, category: str, table: Placed) -> Placed | None:
        """Next free seat around a dining table, chair facing the table."""
        L, D, H = float(product["length"]), float(product["width"]), float(product["height"])
        t = table.rect
        tcx, tcz = t.center
        tuck = -(MIN_GAP + 1)  # chairs stand just outside the table edge
        seats = []
        long_x = (t.x1 - t.x0) >= (t.z1 - t.z0)
        span = (t.x1 - t.x0) if long_x else (t.z1 - t.z0)
        per_side = max(1, int(span // (L + 10)))
        for i in range(per_side):
            along = -span / 2 + span * (i + 0.5) / per_side
            if long_x:
                seats.append((tcx + along, t.z0 - D / 2 + tuck, 0))  # north side, faces +z
                seats.append((tcx + along, t.z1 + D / 2 - tuck, 180))
            else:
                seats.append((t.x0 - D / 2 + tuck, tcz + along, 90))
                seats.append((t.x1 + D / 2 - tuck, tcz + along, 270))
        if long_x:
            seats += [(t.x0 - D / 2 + tuck, tcz, 90), (t.x1 + D / 2 - tuck, tcz, 270)]
        else:
            seats += [(tcx, t.z0 - D / 2 + tuck, 0), (tcx, t.z1 + D / 2 - tuck, 180)]
        for cx, cz, rot in seats:
            rect = footprint(cx, cz, L, D, rot)
            if self._overlaps_table_ok(rect, table) and self.fits(rect, None, H, table):
                return self._commit(Placed(product, category, rect, rot, None, None, None, table))
        return None

    def _overlaps_table_ok(self, rect: Rect, table: Placed) -> bool:
        # Chairs may slide under the table edge but not into another chair.
        return not any(rect.intersects(p.rect, MIN_GAP) for p in self.items if p.anchor is table)

    def _place_free(self, product: dict, category: str, rule: dict) -> Placed | None:
        room = self.room
        L, D, H = float(product["length"]), float(product["width"]), float(product["height"])
        target = self._free_target(category)
        best: tuple[float, Placed] | None = None
        x = 0.0
        while x <= room.length:
            z = 0.0
            while z <= room.width:
                for rot in (0, 90, 180, 270):
                    rect = footprint(x, z, L, D, rot)
                    if not rect.inside(room.length, room.width):
                        continue
                    zone = front_zone(rect, rot, rule["clearance"])
                    if not self.fits(rect, zone, H) or not self._margin_free(rect, rule.get("margin", 0)):
                        continue
                    score = self._free_score(rect, rot, target)
                    if best is None or score < best[0]:
                        best = (score, Placed(product, category, rect, rot, zone))
                z += FREE_STEP
            x += FREE_STEP
        return self._commit(best[1]) if best else None

    def _margin_free(self, rect: Rect, margin: float) -> bool:
        if margin <= 0:
            return True
        grown = Rect(rect.x0 - margin, rect.z0 - margin, rect.x1 + margin, rect.z1 + margin)
        if not grown.inside(self.room.length, self.room.width):
            return False
        return not any(grown.intersects(p.rect) for p in self.items)

    def _free_target(self, category: str) -> tuple[float, float]:
        if category == "armchairs":
            focus = self.find("coffee-tables") or self.find("sofas")
            if focus is not None:
                return focus.rect.center
        return (self.room.length / 2, self.room.width / 2)

    @staticmethod
    def _free_score(rect: Rect, rot: int, target: tuple[float, float]) -> float:
        cx, cz = rect.center
        dist = math.hypot(cx - target[0], cz - target[1])
        # Prefer facing the target.
        facing = {0: (0, 1), 90: (1, 0), 180: (0, -1), 270: (-1, 0)}[rot]
        if dist > 1:
            dot = (facing[0] * (target[0] - cx) + facing[1] * (target[1] - cz)) / dist
        else:
            dot = 1
        return dist - 30 * dot

    def _commit(self, placed: Placed) -> Placed:
        self.items.append(placed)
        return placed


# --- selection --------------------------------------------------------------


def _template(room: Room, categories: list[str] | None) -> list[dict]:
    if categories:
        base = {t["category"]: t for t in ROOM_TEMPLATES.get(room.room_type, [])}
        tpl = []
        for i, c in enumerate(categories):
            t = dict(base.get(c, {"category": c, "weight": 0.2}))
            t["required"] = i == 0
            tpl.append(t)
        return tpl
    return [dict(t) for t in ROOM_TEMPLATES.get(room.room_type, ROOM_TEMPLATES["bedroom"])]


def _design(room: Room, template: list[dict], by_cat: dict[str, list[dict]], budget: float, factor: float) -> dict:
    layout = Layout(room)
    remaining = budget
    skipped = []
    total_weight = sum(t.get("weight", 0.1) for t in template if by_cat.get(t["category"])) or 1

    for idx, t in enumerate(template):
        cat, qty = t["category"], t.get("qty", 1)
        products = by_cat.get(cat, [])
        if not products:
            skipped.append({"category": cat, "reason": "no_products"})
            if t.get("required"):
                return {"ok": False, "failed": {"category": cat, "reason": "no_products"}}
            continue

        # Money still needed for later required categories.
        reserve = sum(
            min(p["price"] for p in by_cat[n["category"]]) * n.get("qty", 1)
            for n in template[idx + 1 :]
            if n.get("required") and by_cat.get(n["category"])
        )
        target = budget * t.get("weight", 0.1) / total_weight * factor / qty
        candidates = sorted(products, key=lambda p: (abs(p["price"] - target), p["price"]))

        placed_any = False
        reason = "budget"
        for product in candidates[:CANDIDATES_PER_CATEGORY]:
            if product["price"] > remaining - reserve:
                continue
            reason = "space"
            count = 0
            for _ in range(qty):
                if product["price"] > remaining - reserve:
                    break
                if layout.place(product, cat) is None:
                    break
                remaining -= product["price"]
                count += 1
            if count:
                placed_any = True
                if count < qty:
                    skipped.append({"category": cat, "reason": "partial", "placed": count, "wanted": qty})
                break

        if not placed_any:
            if t.get("required"):
                failed = {"category": cat, "reason": reason, "min_price": min(p["price"] for p in products)}
                return {"ok": False, "failed": failed}
            skipped.append({"category": cat, "reason": reason})

    items = [p.to_output() for p in layout.items]
    return {
        "ok": True,
        "items": items,
        "total_price": round(sum(i["price"] for i in items), 2),
        "remaining_budget": round(budget - sum(i["price"] for i in items), 2),
        "floor_coverage": round(layout.covered / room.area, 3),
        "skipped": skipped,
    }


def _failure_message(failed: dict, budget: float) -> dict:
    cat, reason = failed["category"], failed["reason"]
    if reason == "no_products":
        return {
            "code": "no_products",
            "category": cat,
            "message": f"The selected stores have no published products in '{cat}'.",
            "suggestion": "Select more stores or choose other furniture categories.",
        }
    if reason == "budget":
        return {
            "code": "budget_too_low",
            "category": cat,
            "min_price": failed.get("min_price"),
            "message": f"The cheapest '{cat}' costs {failed.get('min_price')} DZD, which the budget of {budget} DZD cannot cover.",
            "suggestion": "Increase the budget, select more stores, or remove some furniture categories.",
        }
    return {
        "code": "does_not_fit",
        "category": cat,
        "message": f"No '{cat}' from the selected stores fits in this room with the required clearances.",
        "suggestion": "Check the room dimensions and door/window positions, or select more stores.",
    }


def generate(request: dict) -> dict:
    """Return up to `max_options` valid designs, best first."""
    room = Room.from_dict(request["room"])
    budget = float(request["budget"])
    max_options = int(request.get("max_options", 3))
    template = _template(room, request.get("categories"))
    wanted = {t["category"] for t in template}

    by_cat: dict[str, list[dict]] = {}
    for p in request.get("products", []):
        if p["category"] in wanted and float(p["price"]) >= 0:
            by_cat.setdefault(p["category"], []).append({**p, "price": float(p["price"])})

    options, failures, seen = [], [], set()
    for name, factor in STRATEGIES.items():
        result = _design(room, template, by_cat, budget, factor)
        if not result["ok"]:
            failures.append(result["failed"])
            continue
        key = tuple(sorted(i["product_id"] for i in result["items"]))
        if key in seen:
            continue
        seen.add(key)
        options.append({"strategy": name, **{k: v for k, v in result.items() if k != "ok"}})

    if not options:
        return {"ok": False, "error": _failure_message(failures[0], budget)}

    # Most complete first, then best use of the budget.
    options.sort(key=lambda o: (-len(o["items"]), -o["total_price"]))
    return {"ok": True, "options": options[:max_options]}


def validate_layout(request: dict) -> dict:
    """Check a placed layout (e.g. after the customer edits it).

    items: [{key, length, width, height, position: {x, z} meters, rotation_y}]
    Returns the issues found per item key.
    """
    room = Room.from_dict(request["room"])
    rects = []
    for it in request.get("items", []):
        rot = int(round(float(it.get("rotation_y", 0)) / 90.0)) * 90 % 360
        cx, cz = float(it["position"]["x"]) * 100, float(it["position"]["z"]) * 100
        rects.append((it["key"], footprint(cx, cz, float(it["length"]), float(it["width"]), rot), float(it["height"])))

    issues = []
    for i, (key, rect, h) in enumerate(rects):
        if not rect.inside(room.length, room.width):
            issues.append({"key": key, "code": "outside_room"})
        if any(rect.intersects(d) for d in room.doors):
            issues.append({"key": key, "code": "blocks_door"})
        if any(rect.intersects(w) and h > sill for w, sill in room.windows):
            issues.append({"key": key, "code": "blocks_window"})
        for other_key, other, _ in rects[i + 1 :]:
            if rect.intersects(other):
                issues.append({"key": key, "code": "overlaps", "with": other_key})
    return {"ok": not issues, "issues": issues}
