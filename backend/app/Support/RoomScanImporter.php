<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Turns a scanned room into the platform's rectangular room model.
 *
 * Accepted inputs (meters, Y up, floor plane = XZ):
 *  - "captured_room": Apple RoomPlan's CapturedRoom JSON (iOS LiDAR scan):
 *    walls / doors / windows / openings, each with "dimensions" [w, h, d]
 *    and a 4x4 column-major "transform" (16 numbers or 4 columns of 4).
 *  - "floor_plan": walls as segments plus openings, from an AR measurement
 *    or a drawn plan:
 *      walls:    [{start: [x, z], end: [x, z], height}]
 *      openings: [{type: door|window|opening, center: [x, z], width, height, bottom}]
 *
 * The room is aligned on its longest wall; its bounding rectangle gives the
 * length (x) and width (z). Each wall is mapped to north (z=0), south (z=W),
 * west (x=0) or east (x=L), and each opening to the closest wall with its
 * offset from that wall's start. Output is in centimeters.
 */
final class RoomScanImporter
{
    /** @return array{length: float, width: float, height: float, openings: list<array>, warnings: list<string>} */
    public static function import(array $input): array
    {
        [$walls, $openings] = isset($input['captured_room'])
            ? self::fromRoomPlan($input['captured_room'])
            : self::fromFloorPlan($input['floor_plan'] ?? throw new InvalidArgumentException('missing_scan'));

        if (count($walls) < 3) {
            throw new InvalidArgumentException('too_few_walls');
        }

        // Align on the longest wall.
        usort($walls, fn ($a, $b) => self::len($b) <=> self::len($a));
        $angle = atan2($walls[0]['end'][1] - $walls[0]['start'][1], $walls[0]['end'][0] - $walls[0]['start'][0]);
        $rot = fn (array $p) => [
            $p[0] * cos(-$angle) - $p[1] * sin(-$angle),
            $p[0] * sin(-$angle) + $p[1] * cos(-$angle),
        ];
        foreach ($walls as &$w) {
            $w['start'] = $rot($w['start']);
            $w['end'] = $rot($w['end']);
        }
        unset($w);

        $xs = array_merge(...array_map(fn ($w) => [$w['start'][0], $w['end'][0]], $walls));
        $zs = array_merge(...array_map(fn ($w) => [$w['start'][1], $w['end'][1]], $walls));
        [$x0, $x1, $z0, $z1] = [min($xs), max($xs), min($zs), max($zs)];
        $length = $x1 - $x0;
        $width = $z1 - $z0;
        $heights = array_column($walls, 'height');
        sort($heights);
        $height = $heights[intdiv(count($heights), 2)];

        $warnings = [];
        foreach ($walls as $w) {
            $horizontal = abs($w['end'][0] - $w['start'][0]) >= abs($w['end'][1] - $w['start'][1]);
            $c = $horizontal ? ($w['start'][1] + $w['end'][1]) / 2 : ($w['start'][0] + $w['end'][0]) / 2;
            $edges = $horizontal ? [$z0, $z1] : [$x0, $x1];
            if (min(abs($c - $edges[0]), abs($c - $edges[1])) > 0.15 && self::len($w) > 0.3) {
                $warnings[] = 'not_rectangular';
                break;
            }
        }

        $out = [];
        foreach ($openings as $o) {
            [$x, $z] = $rot($o['center']);
            $x -= $x0;
            $z -= $z0;
            $dist = ['north' => abs($z), 'south' => abs($width - $z), 'west' => abs($x), 'east' => abs($length - $x)];
            asort($dist);
            $wall = array_key_first($dist);
            if ($dist[$wall] > 0.4) {
                $warnings[] = 'opening_not_on_wall';

                continue;
            }
            $along = in_array($wall, ['north', 'south'], true) ? $x : $z;
            $wallLen = in_array($wall, ['north', 'south'], true) ? $length : $width;
            $ow = min($o['width'], $wallLen);
            $start = max(0, min($wallLen - $ow, $along - $ow / 2));
            $isDoor = $o['type'] !== 'window';
            $bottom = $isDoor ? 0 : max(0, $o['bottom']);
            $out[] = [
                'opening_type' => $isDoor ? 'door' : 'window',
                'wall_id' => $wall,
                'position_x' => round($start * 100, 1),
                'position_y' => round($bottom * 100, 1),
                'width' => round($ow * 100, 1),
                'height' => round(min($o['height'], $height - $bottom) * 100, 1),
            ];
        }

        return [
            'length' => round($length * 100, 1),
            'width' => round($width * 100, 1),
            'height' => round($height * 100, 1),
            'openings' => $out,
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    private static function len(array $w): float
    {
        return hypot($w['end'][0] - $w['start'][0], $w['end'][1] - $w['start'][1]);
    }

    private static function fromFloorPlan(array $plan): array
    {
        $walls = array_map(fn ($w) => [
            'start' => array_map('floatval', $w['start']),
            'end' => array_map('floatval', $w['end']),
            'height' => (float) $w['height'],
        ], $plan['walls'] ?? []);
        $openings = array_map(fn ($o) => [
            'type' => $o['type'],
            'center' => array_map('floatval', $o['center']),
            'width' => (float) $o['width'],
            'height' => (float) $o['height'],
            'bottom' => (float) ($o['bottom'] ?? 0),
        ], $plan['openings'] ?? []);

        return [$walls, $openings];
    }

    private static function fromRoomPlan(array $room): array
    {
        $floorY = INF;
        $surface = function (array $s) use (&$floorY) {
            $m = self::matrix($s['transform'] ?? throw new InvalidArgumentException('missing_transform'));
            $d = $s['dimensions'] ?? throw new InvalidArgumentException('missing_dimensions');
            $center = [$m[12], $m[13], $m[14]];
            $axis = [$m[0], $m[2]]; // local X axis on the floor plane
            $n = hypot($axis[0], $axis[1]) ?: 1;
            $axis = [$axis[0] / $n, $axis[1] / $n];
            $half = $d[0] / 2;
            $floorY = min($floorY, $center[1] - $d[1] / 2);

            return [
                'center3' => $center, 'width' => (float) $d[0], 'height' => (float) $d[1],
                'start' => [$center[0] - $axis[0] * $half, $center[2] - $axis[1] * $half],
                'end' => [$center[0] + $axis[0] * $half, $center[2] + $axis[1] * $half],
            ];
        };

        $walls = array_map($surface, $room['walls'] ?? []);
        $openings = [];
        foreach (['doors' => 'door', 'openings' => 'opening', 'windows' => 'window'] as $key => $type) {
            foreach ($room[$key] ?? [] as $o) {
                $s = $surface($o);
                $openings[] = ['type' => $type, 'center' => [$s['center3'][0], $s['center3'][2]], 'width' => $s['width'], 'height' => $s['height'], 'cy' => $s['center3'][1]];
            }
        }
        $wallFloor = $walls ? min(array_map(fn ($w) => $w['center3'][1] - $w['height'] / 2, $walls)) : 0;
        $openings = array_map(fn ($o) => [...$o, 'bottom' => $o['cy'] - $o['height'] / 2 - $wallFloor], $openings);

        return [array_map(fn ($w) => ['start' => $w['start'], 'end' => $w['end'], 'height' => $w['height']], $walls), $openings];
    }

    /** RoomPlan encodes simd_float4x4 as 16 numbers or as 4 columns of 4 (column-major either way). */
    private static function matrix(array $t): array
    {
        $flat = is_array($t[0] ?? null) ? array_merge(...$t) : $t;
        if (count($flat) !== 16) {
            throw new InvalidArgumentException('bad_transform');
        }

        return array_map('floatval', $flat);
    }
}
