"""2D floor geometry in centimeters.

Room floor: x along the length (0..L), z along the width (0..W).
Walls: north z=0, south z=W, west x=0, east x=L.
Rotation (degrees, clockwise seen from above, Unity convention): the
direction the furniture's front faces. 0 faces +z (item against the north
wall), 90 faces +x (west wall), 180 faces -z (south wall), 270 faces -x (east wall).
"""

from __future__ import annotations

from dataclasses import dataclass

WALL_ROTATION = {"north": 0, "west": 90, "south": 180, "east": 270}


@dataclass(frozen=True)
class Rect:
    x0: float
    z0: float
    x1: float
    z1: float

    @property
    def area(self) -> float:
        return max(0.0, self.x1 - self.x0) * max(0.0, self.z1 - self.z0)

    def intersects(self, other: "Rect", gap: float = 0.0) -> bool:
        """True if the rectangles overlap (touching edges do not count)."""
        return (
            self.x0 < other.x1 + gap - 1e-6
            and other.x0 < self.x1 + gap - 1e-6
            and self.z0 < other.z1 + gap - 1e-6
            and other.z0 < self.z1 + gap - 1e-6
        )

    def inside(self, length: float, width: float) -> bool:
        e = 1e-6
        return self.x0 >= -e and self.z0 >= -e and self.x1 <= length + e and self.z1 <= width + e

    @property
    def center(self) -> tuple[float, float]:
        return ((self.x0 + self.x1) / 2, (self.z0 + self.z1) / 2)


def footprint(cx: float, cz: float, length: float, depth: float, rotation: int) -> Rect:
    """Axis-aligned footprint of an item centered at (cx, cz)."""
    if rotation % 180 == 0:
        hx, hz = length / 2, depth / 2
    else:
        hx, hz = depth / 2, length / 2
    return Rect(cx - hx, cz - hz, cx + hx, cz + hz)


def front_zone(rect: Rect, rotation: int, clearance: float) -> Rect | None:
    """Walking/usage space in front of an item."""
    if clearance <= 0:
        return None
    r = rotation % 360
    if r == 0:
        return Rect(rect.x0, rect.z1, rect.x1, rect.z1 + clearance)
    if r == 180:
        return Rect(rect.x0, rect.z0 - clearance, rect.x1, rect.z0)
    if r == 90:
        return Rect(rect.x1, rect.z0, rect.x1 + clearance, rect.z1)
    return Rect(rect.x0 - clearance, rect.z0, rect.x0, rect.z1)


def wall_length(wall: str, length: float, width: float) -> float:
    return length if wall in ("north", "south") else width


def against_wall(wall: str, offset: float, item_length: float, depth: float, room_l: float, room_w: float) -> tuple[float, float, int]:
    """Center and rotation of an item whose back touches `wall`.

    `offset` is the distance from the wall start to the item's near edge.
    """
    rot = WALL_ROTATION[wall]
    along = offset + item_length / 2
    if wall == "north":
        return along, depth / 2, rot
    if wall == "south":
        return along, room_w - depth / 2, rot
    if wall == "west":
        return depth / 2, along, rot
    return room_l - depth / 2, along, rot


def opening_rect(wall: str, pos: float, width: float, depth: float, room_l: float, room_w: float) -> Rect:
    """Floor area in front of an opening, `depth` cm into the room."""
    if wall == "north":
        return Rect(pos, 0, pos + width, depth)
    if wall == "south":
        return Rect(pos, room_w - depth, pos + width, room_w)
    if wall == "west":
        return Rect(0, pos, depth, pos + width)
    return Rect(room_l - depth, pos, room_l, pos + width)
