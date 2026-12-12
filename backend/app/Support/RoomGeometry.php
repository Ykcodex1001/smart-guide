<?php

namespace App\Support;

/**
 * Room coordinate system (shared by the API, the AI engine and Unity).
 *
 * Floor rectangle: x along the room length (0..length), z along the width
 * (0..width), y up. Walls are named by the side they sit on:
 *   north: z = 0      runs along x, length = room length
 *   south: z = width  runs along x, length = room length
 *   west:  x = 0      runs along z, length = room width
 *   east:  x = length runs along z, length = room width
 * An opening's position_x is its offset (cm) from the wall's start
 * (the end with the smaller x or z); position_y is its height above the floor.
 */
final class RoomGeometry
{
    public const WALLS = ['north', 'south', 'west', 'east'];

    public static function wallLength(string $wall, float $length, float $width): float
    {
        return in_array($wall, ['north', 'south'], true) ? $length : $width;
    }
}
