<?php

namespace App\Support;

/**
 * Reads a GLB's scene and returns its real-world bounding box (meters),
 * applying node transforms (translation / rotation / scale / matrix).
 */
final class GlbInspector
{
    /**
     * @return array{x: float, y: float, z: float, min: array<float>, max: array<float>}|null
     *         size along each axis in meters, or null when the file has no geometry
     */
    public static function bounds(string $bytes): ?array
    {
        if (strlen($bytes) < 20 || substr($bytes, 0, 4) !== 'glTF') {
            return null;
        }
        $jsonLength = unpack('V', substr($bytes, 12, 4))[1];
        if (substr($bytes, 16, 4) !== 'JSON') {
            return null;
        }
        $gltf = json_decode(substr($bytes, 20, $jsonLength), true);
        if (! is_array($gltf)) {
            return null;
        }

        $min = [INF, INF, INF];
        $max = [-INF, -INF, -INF];
        $scene = $gltf['scenes'][$gltf['scene'] ?? 0] ?? null;
        $roots = $scene['nodes'] ?? array_keys($gltf['nodes'] ?? []);

        $visit = function (int $index, array $parent) use (&$visit, $gltf, &$min, &$max) {
            $node = $gltf['nodes'][$index] ?? [];
            $world = self::multiply($parent, self::localMatrix($node));

            if (isset($node['mesh'])) {
                foreach ($gltf['meshes'][$node['mesh']]['primitives'] ?? [] as $primitive) {
                    $acc = $gltf['accessors'][$primitive['attributes']['POSITION'] ?? -1] ?? null;
                    if (! isset($acc['min'], $acc['max'])) {
                        continue;
                    }
                    foreach ([0, 1] as $i) {
                        foreach ([0, 1] as $j) {
                            foreach ([0, 1] as $k) {
                                $p = self::apply($world, [
                                    $i ? $acc['max'][0] : $acc['min'][0],
                                    $j ? $acc['max'][1] : $acc['min'][1],
                                    $k ? $acc['max'][2] : $acc['min'][2],
                                ]);
                                for ($a = 0; $a < 3; $a++) {
                                    $min[$a] = min($min[$a], $p[$a]);
                                    $max[$a] = max($max[$a], $p[$a]);
                                }
                            }
                        }
                    }
                }
            }
            foreach ($node['children'] ?? [] as $child) {
                $visit($child, $world);
            }
        };

        foreach ($roots as $root) {
            $visit($root, self::identity());
        }

        if ($min[0] === INF) {
            return null;
        }

        return [
            'x' => $max[0] - $min[0],
            'y' => $max[1] - $min[1],
            'z' => $max[2] - $min[2],
            'min' => $min,
            'max' => $max,
        ];
    }

    /**
     * Compare a model with the product's dimensions (cm). Height is the Y
     * axis; length/width may match X/Z in either order. Returns null when it
     * matches within the tolerance, else the measured size in cm.
     *
     * @return array{length: float, width: float, height: float}|null
     */
    public static function mismatch(array $bounds, float $length, float $width, float $height, float $tolerance = 0.05): ?array
    {
        $x = $bounds['x'] * 100;
        $y = $bounds['y'] * 100;
        $z = $bounds['z'] * 100;
        $close = fn (float $measured, float $expected) => abs($measured - $expected) <= max(1.0, $expected * $tolerance);

        $heightOk = $close($y, $height);
        $footprintOk = ($close($x, $length) && $close($z, $width)) || ($close($x, $width) && $close($z, $length));

        return $heightOk && $footprintOk ? null : [
            'length' => round(max($x, $z), 1),
            'width' => round(min($x, $z), 1),
            'height' => round($y, 1),
        ];
    }

    private static function localMatrix(array $node): array
    {
        if (isset($node['matrix'])) {
            return $node['matrix']; // column-major
        }
        [$tx, $ty, $tz] = $node['translation'] ?? [0, 0, 0];
        [$qx, $qy, $qz, $qw] = $node['rotation'] ?? [0, 0, 0, 1];
        [$sx, $sy, $sz] = $node['scale'] ?? [1, 1, 1];

        return [
            (1 - 2 * ($qy * $qy + $qz * $qz)) * $sx, 2 * ($qx * $qy + $qz * $qw) * $sx, 2 * ($qx * $qz - $qy * $qw) * $sx, 0,
            2 * ($qx * $qy - $qz * $qw) * $sy, (1 - 2 * ($qx * $qx + $qz * $qz)) * $sy, 2 * ($qy * $qz + $qx * $qw) * $sy, 0,
            2 * ($qx * $qz + $qy * $qw) * $sz, 2 * ($qy * $qz - $qx * $qw) * $sz, (1 - 2 * ($qx * $qx + $qy * $qy)) * $sz, 0,
            $tx, $ty, $tz, 1,
        ];
    }

    private static function identity(): array
    {
        return [1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1];
    }

    /** Column-major 4x4 product a * b. */
    private static function multiply(array $a, array $b): array
    {
        $r = [];
        for ($c = 0; $c < 4; $c++) {
            for ($row = 0; $row < 4; $row++) {
                $sum = 0;
                for ($k = 0; $k < 4; $k++) {
                    $sum += $a[$k * 4 + $row] * $b[$c * 4 + $k];
                }
                $r[$c * 4 + $row] = $sum;
            }
        }

        return $r;
    }

    private static function apply(array $m, array $p): array
    {
        return [
            $m[0] * $p[0] + $m[4] * $p[1] + $m[8] * $p[2] + $m[12],
            $m[1] * $p[0] + $m[5] * $p[1] + $m[9] * $p[2] + $m[13],
            $m[2] * $p[0] + $m[6] * $p[1] + $m[10] * $p[2] + $m[14],
        ];
    }
}
