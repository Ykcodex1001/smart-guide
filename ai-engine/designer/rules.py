"""Furniture rules per category and room templates."""

from __future__ import annotations

# How an item is placed:
#   wall      back against a wall
#   beside    next to an anchor item, same wall (nightstands beside the bed)
#   front_of  in front of an anchor item (coffee table before the sofa)
#   free      anywhere on the floor (armchair, dining table)
# clearance: free space (cm) needed in front of the item to use it.
CATEGORY_RULES: dict[str, dict] = {
    "beds": {"placement": "wall", "clearance": 60},
    "wardrobes": {"placement": "wall", "clearance": 80},
    "dressers": {"placement": "wall", "clearance": 60},
    "nightstands": {"placement": "beside", "anchor": "beds", "clearance": 0},
    "desks": {"placement": "wall", "clearance": 70},
    "office-chairs": {"placement": "front_of", "anchor": "desks", "gap": 5, "clearance": 0},
    "shelves": {"placement": "wall", "clearance": 50},
    "sofas": {"placement": "wall", "clearance": 40},
    "armchairs": {"placement": "free", "clearance": 40},
    "coffee-tables": {"placement": "front_of", "anchor": "sofas", "gap": 40, "clearance": 0},
    "tv-units": {"placement": "wall", "clearance": 0, "faces": "sofas"},
    # margin: free space kept on every side (room for the chairs and to pull them out).
    "dining-tables": {"placement": "free", "clearance": 0, "margin": 75},
    "chairs": {"placement": "front_of", "anchor": "dining-tables", "clearance": 0},
    "buffets": {"placement": "wall", "clearance": 60},
}

DEFAULT_RULE = {"placement": "wall", "clearance": 60}

# Room templates: categories in priority order.
# required: the design is invalid without it. qty: how many to place.
# weight: share of the budget the category usually takes.
ROOM_TEMPLATES: dict[str, list[dict]] = {
    "bedroom": [
        {"category": "beds", "required": True, "weight": 0.40},
        {"category": "wardrobes", "weight": 0.30},
        {"category": "nightstands", "qty": 2, "weight": 0.06},
        {"category": "dressers", "weight": 0.12},
        {"category": "desks", "weight": 0.08},
        {"category": "shelves", "weight": 0.04},
    ],
    "kids-room": [
        {"category": "beds", "required": True, "weight": 0.40},
        {"category": "wardrobes", "weight": 0.25},
        {"category": "desks", "weight": 0.15},
        {"category": "office-chairs", "weight": 0.06},
        {"category": "shelves", "weight": 0.06},
        {"category": "nightstands", "qty": 1, "weight": 0.04},
    ],
    "living-room": [
        {"category": "sofas", "required": True, "weight": 0.45},
        {"category": "coffee-tables", "weight": 0.12},
        {"category": "tv-units", "weight": 0.15},
        {"category": "armchairs", "qty": 2, "weight": 0.18},
        {"category": "shelves", "weight": 0.10},
    ],
    "dining-room": [
        {"category": "dining-tables", "required": True, "weight": 0.45},
        {"category": "chairs", "qty": 4, "weight": 0.30},
        {"category": "buffets", "weight": 0.25},
    ],
    "office": [
        {"category": "desks", "required": True, "weight": 0.45},
        {"category": "office-chairs", "weight": 0.25},
        {"category": "shelves", "qty": 2, "weight": 0.30},
    ],
}

# Design strategies: how much of each category's budget share to aim for.
STRATEGIES = {
    "balanced": 1.0,
    "economy": 0.6,
    "premium": 1.5,
}

DOOR_CLEARANCE = 20  # extra depth (cm) beyond the door width kept free for the swing
WALL_STEP = 10  # cm step when sliding items along a wall
FREE_STEP = 10  # cm step for free placement
MIN_GAP = 2  # cm minimum gap between furniture


def rule_for(category: str) -> dict:
    return CATEGORY_RULES.get(category, DEFAULT_RULE)
