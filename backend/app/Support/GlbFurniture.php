<?php

namespace App\Support;

/**
 * Procedural furniture models for demo products (GLB, glTF 2.0).
 *
 * Each model is built from boxes (frame, mattress, doors, drawers, legs,
 * cushions...) with simple PBR materials, and fills exactly the product's
 * real dimensions: meters, Y up, front facing +Z, origin at the center of
 * the bottom face. Real products get scanned models instead.
 */
final class GlbFurniture
{
    /** @var array<string, array{0: list<float>, 1: float}> material name => [rgba, roughness] */
    private array $materials = [];

    /** @var array<string, list<array{0: list<float>, 1: list<float>}>> material => boxes [min, max] */
    private array $boxes = [];

    private function __construct(private float $L, private float $W, private float $H) {}

    /**
     * @param  string  $category  catalog category slug (beds, sofas, ...)
     * @param  array{main?: list<float>, accent?: list<float>, fabric?: list<float>}  $palette  RGB 0..1
     */
    public static function make(string $category, float $lengthM, float $widthM, float $heightM, array $palette = []): string
    {
        $f = new self($lengthM, $widthM, $heightM);
        $main = $palette['main'] ?? [0.55, 0.38, 0.24];
        $f->material('main', $main, 0.6);
        $f->material('accent', $palette['accent'] ?? [0.93, 0.91, 0.87], 0.8);
        $f->material('fabric', $palette['fabric'] ?? [0.72, 0.70, 0.66], 0.95);
        $f->material('metal', [0.16, 0.16, 0.17], 0.35);
        $f->material('dark', array_map(fn ($c) => $c * 0.55, $main), 0.6);

        match ($category) {
            'beds' => $f->bed(),
            'wardrobes', 'buffets' => $f->cabinet($category === 'wardrobes' ? 3 : 2, true),
            'dressers' => $f->drawers(3, 2),
            'nightstands' => $f->drawers(2, 1),
            'tv-units' => $f->tvUnit(),
            'desks' => $f->table(0.04, true),
            'dining-tables' => $f->table(0.045, false),
            'coffee-tables' => $f->coffeeTable(),
            'chairs', 'office-chairs' => $f->chair($category === 'office-chairs'),
            'sofas' => $f->sofa(3),
            'armchairs' => $f->sofa(1),
            'shelves' => $f->shelves(),
            default => $f->box('main', [-$lengthM / 2, 0, -$widthM / 2], [$lengthM / 2, $heightM, $widthM / 2]),
        };

        return $f->export();
    }

    // --- furniture recipes (x: -L/2..L/2, y: 0..H, z: -W/2 (back)..W/2 (front)) ---------

    private function bed(): void
    {
        [$x, $z, $H] = [$this->L / 2, $this->W / 2, $this->H];
        $base = min(0.32, $H * 0.3);
        $top = min(0.55, $H * 0.55);
        foreach ([[-1, -1], [1, -1], [-1, 1], [1, 1]] as [$sx, $sz]) {
            $this->box('dark', [$sx * $x - ($sx > 0 ? 0.06 : 0), 0, $sz * $z - ($sz > 0 ? 0.06 : 0)], [$sx * $x + ($sx < 0 ? 0.06 : 0), 0.1, $sz * $z + ($sz < 0 ? 0.06 : 0)]);
        }
        $this->box('main', [-$x, 0.1, -$z + 0.06], [$x, $base, $z]);                         // frame
        $this->box('fabric', [-$x + 0.03, $base, -$z + 0.08], [$x - 0.03, $top, $z - 0.03]);  // mattress
        $this->box('accent', [-$x + 0.06, $top - 0.03, $z - 0.55], [$x - 0.06, $top + 0.02, $z - 0.03]); // duvet fold
        $this->box('main', [-$x, 0, -$z], [$x, $H, -$z + 0.06]);                             // headboard
        $pw = ($this->L - 0.2) / 2 - 0.05;
        foreach ([-1, 1] as $s) {
            $cx = $s * ($pw / 2 + 0.05);
            $this->box('accent', [$cx - $pw / 2, $top, -$z + 0.1], [$cx + $pw / 2, $top + 0.12, -$z + 0.45]); // pillows
        }
    }

    private function cabinet(int $doors, bool $handles): void
    {
        [$x, $z, $H] = [$this->L / 2, $this->W / 2, $this->H];
        $this->box('dark', [-$x + 0.02, 0, -$z + 0.02], [$x - 0.02, 0.08, $z - 0.03]); // plinth
        $this->box('main', [-$x, 0.08, -$z], [$x, $H, $z - 0.02]);                     // body
        $gap = 0.006;
        $dw = $this->L / $doors;
        for ($i = 0; $i < $doors; $i++) {
            $x0 = -$x + $i * $dw + $gap;
            $x1 = $x0 + $dw - 2 * $gap;
            $this->box('accent', [$x0, 0.1, $z - 0.02], [$x1, $H - 0.02, $z]);          // door
            if ($handles) {
                $hx = $i % 2 === 0 ? $x1 - 0.05 : $x0 + 0.03;
                $this->box('metal', [$hx, $H * 0.45, $z - 0.001], [$hx + 0.02, $H * 0.45 + min(0.3, $H * 0.15), $z]);
            }
        }
    }

    private function drawers(int $rows, int $cols): void
    {
        [$x, $z, $H] = [$this->L / 2, $this->W / 2, $this->H];
        $legs = min(0.12, $H * 0.15);
        $this->legs($legs, 0.04, 'dark');
        $this->box('main', [-$x, $legs, -$z], [$x, $H, $z - 0.02]);
        $gap = 0.006;
        $rh = ($H - $legs - 0.03) / $rows;
        $cw = $this->L / $cols;
        for ($r = 0; $r < $rows; $r++) {
            for ($c = 0; $c < $cols; $c++) {
                $y0 = $legs + 0.015 + $r * $rh + $gap;
                $x0 = -$x + $c * $cw + $gap + 0.01;
                $this->box('accent', [$x0, $y0, $z - 0.02], [$x0 + $cw - 2 * $gap - 0.02, $y0 + $rh - 2 * $gap, $z]);
                $mx = $x0 + ($cw - 0.02) / 2;
                $this->box('metal', [$mx - 0.05, $y0 + $rh / 2 - 0.008, $z - 0.001], [$mx + 0.05, $y0 + $rh / 2 + 0.008, $z]);
            }
        }
    }

    private function tvUnit(): void
    {
        [$x, $z, $H] = [$this->L / 2, $this->W / 2, $this->H];
        $legs = min(0.1, $H * 0.2);
        $this->legs($legs, 0.035, 'metal');
        $this->box('main', [-$x, $legs, -$z], [$x, $H, $z - 0.02]);   // body, set back behind the fronts
        $third = $this->L / 3;
        $this->box('dark', [-$x + $third, $legs + 0.03, $z - 0.02], [$x - $third, $H - 0.03, $z - 0.012]); // open niche
        foreach ([-1, 1] as $s) {
            $x0 = $s < 0 ? -$x + 0.01 : $x - $third + 0.01;
            $this->box('accent', [$x0, $legs + 0.02, $z - 0.02], [$x0 + $third - 0.02, $H - 0.02, $z]);
        }
        $this->box('main', [-$x, $H - 0.02, $z - 0.02], [$x, $H, $z]); // top edge reaches the front
    }

    private function table(float $top, bool $desk): void
    {
        [$x, $z, $H] = [$this->L / 2, $this->W / 2, $this->H];
        $this->box('main', [-$x, $H - $top, -$z], [$x, $H, $z]);
        $this->legs($H - $top, 0.05, $desk ? 'metal' : 'main');
        if ($desk) {
            $this->box('accent', [$x - 0.42, $H - $top - 0.14, -$z + 0.03], [$x - 0.04, $H - $top, $z - 0.02]); // drawer box
            $this->box('metal', [$x - 0.28, $H - $top - 0.08, $z - 0.021], [$x - 0.18, $H - $top - 0.065, $z - 0.02]);
        }
    }

    private function coffeeTable(): void
    {
        [$x, $z, $H] = [$this->L / 2, $this->W / 2, $this->H];
        $this->box('accent', [-$x, $H - 0.04, -$z], [$x, $H, $z]);       // marble-like top
        $this->box('main', [-$x + 0.06, 0.08, -$z + 0.06], [$x - 0.06, 0.11, $z - 0.06]); // lower shelf
        $this->legs($H - 0.04, 0.035, 'metal');
    }

    private function chair(bool $office): void
    {
        [$x, $z, $H] = [$this->L / 2, $this->W / 2, $this->H];
        $seat = min(0.47, $H * 0.48);
        if ($office) {
            $this->box('metal', [-0.02, 0, -$z], [0.02, 0.03, $z]);
            $this->box('metal', [-$x, 0, -0.02], [$x, 0.03, 0.02]);
            $this->box('metal', [-0.025, 0.03, -0.025], [0.025, $seat - 0.06, 0.025]);
        } else {
            $this->legs($seat - 0.05, 0.035, 'main');
        }
        $this->box($office ? 'fabric' : 'main', [-$x + 0.02, $seat - 0.06, -$z + 0.02], [$x - 0.02, $seat, $z]);
        $this->box($office ? 'fabric' : 'main', [-$x + 0.04, $seat, -$z], [$x - 0.04, $H, -$z + 0.06]);
    }

    private function sofa(int $seats): void
    {
        [$x, $z, $H] = [$this->L / 2, $this->W / 2, $this->H];
        $arm = min(0.18, $this->L * 0.12);
        $seatY = min(0.44, $H * 0.5);
        $this->legs(0.08, 0.04, 'dark');
        $this->box('main', [-$x, 0.08, -$z], [$x, $seatY - 0.1, $z]);                          // base
        $this->box('main', [-$x, 0.08, -$z], [$x, $H, -$z + 0.2]);                             // back
        foreach ([-1, 1] as $s) {
            $this->box('main', [$s < 0 ? -$x : $x - $arm, 0.08, -$z], [$s < 0 ? -$x + $arm : $x, min($H, $seatY + 0.22), $z]); // arms
        }
        $inner = $this->L - 2 * $arm;
        $cw = $inner / $seats;
        for ($i = 0; $i < $seats; $i++) {
            $x0 = -$x + $arm + $i * $cw + 0.008;
            $this->box('fabric', [$x0, $seatY - 0.1, -$z + 0.2], [$x0 + $cw - 0.016, $seatY, $z - 0.02]);                   // seat cushion
            $this->box('fabric', [$x0, $seatY, -$z + 0.2], [$x0 + $cw - 0.016, min($H - 0.03, $seatY + 0.42), -$z + 0.34]); // back cushion
        }
    }

    private function shelves(): void
    {
        [$x, $z, $H] = [$this->L / 2, $this->W / 2, $this->H];
        $t = 0.025;
        $this->box('main', [-$x, 0, -$z], [-$x + $t, $H, $z]);
        $this->box('main', [$x - $t, 0, -$z], [$x, $H, $z]);
        $this->box('dark', [-$x + $t, 0, -$z], [$x - $t, $H, -$z + 0.01]);
        $n = max(3, (int) round($H / 0.38));
        for ($i = 0; $i < $n; $i++) {
            $y = $i * ($H - $t) / ($n - 1);
            $this->box('main', [-$x + $t, $y, -$z + 0.01], [$x - $t, $y + $t, $z]);
        }
        // A few books for scale.
        $this->box('accent', [-$x + 0.06, $t + ($H - $t) / ($n - 1), -$z + 0.05], [-$x + 0.22, $t + ($H - $t) / ($n - 1) + 0.22, $z - 0.04]);
    }

    private function legs(float $height, float $size, string $mat): void
    {
        [$x, $z] = [$this->L / 2, $this->W / 2];
        foreach ([[-1, -1], [1, -1], [-1, 1], [1, 1]] as [$sx, $sz]) {
            $x0 = $sx < 0 ? -$x : $x - $size;
            $z0 = $sz < 0 ? -$z : $z - $size;
            $this->box($mat, [$x0, 0, $z0], [$x0 + $size, $height, $z0 + $size]);
        }
    }

    // --- GLB assembly ------------------------------------------------------------------------

    /** $rgb is in sRGB (as picked by eye); glTF base colors are linear. */
    private function material(string $name, array $rgb, float $roughness): void
    {
        $linear = array_map(fn ($c) => $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, array_slice($rgb, 0, 3));
        $this->materials[$name] = [[...$linear, 1.0], $roughness];
    }

    private function box(string $mat, array $min, array $max): void
    {
        // Clamp to the product's outer box so dimensions stay exact.
        $lo = [-$this->L / 2, 0, -$this->W / 2];
        $hi = [$this->L / 2, $this->H, $this->W / 2];
        for ($a = 0; $a < 3; $a++) {
            $min[$a] = max($lo[$a], min($hi[$a], $min[$a]));
            $max[$a] = max($lo[$a], min($hi[$a], $max[$a]));
        }
        if ($max[0] - $min[0] < 1e-4 || $max[1] - $min[1] < 1e-4 || $max[2] - $min[2] < 1e-4) {
            return;
        }
        $this->boxes[$mat][] = [$min, $max];
    }

    private function export(): string
    {
        $bin = '';
        $views = $accessors = $primitives = $materials = [];
        $matIndex = 0;
        foreach ($this->boxes as $mat => $boxes) {
            [$rgba, $rough] = $this->materials[$mat];
            $materials[] = ['name' => $mat, 'pbrMetallicRoughness' => [
                'baseColorFactor' => $rgba, 'metallicFactor' => $mat === 'metal' ? 0.6 : 0.0, 'roughnessFactor' => $rough,
            ]];
            $pos = $nor = $idx = '';
            $count = 0;
            $bmin = [INF, INF, INF];
            $bmax = [-INF, -INF, -INF];
            foreach ($boxes as [$a, $b]) {
                foreach (self::faces($a, $b) as [$n, $corners]) {
                    foreach ($corners as $c) {
                        $pos .= pack('g3', ...$c);
                        $nor .= pack('g3', ...$n);
                        for ($k = 0; $k < 3; $k++) {
                            $bmin[$k] = min($bmin[$k], $c[$k]);
                            $bmax[$k] = max($bmax[$k], $c[$k]);
                        }
                    }
                    $idx .= pack('V6', $count, $count + 1, $count + 2, $count, $count + 2, $count + 3);
                    $count += 4;
                }
            }
            foreach ([[$pos, 34962, ['count' => $count, 'type' => 'VEC3', 'componentType' => 5126, 'min' => $bmin, 'max' => $bmax]],
                [$nor, 34962, ['count' => $count, 'type' => 'VEC3', 'componentType' => 5126]],
                [$idx, 34963, ['count' => strlen($idx) / 4, 'type' => 'SCALAR', 'componentType' => 5125]]] as [$data, $target, $acc]) {
                $views[] = ['buffer' => 0, 'byteOffset' => strlen($bin), 'byteLength' => strlen($data), 'target' => $target];
                $accessors[] = ['bufferView' => count($views) - 1, ...$acc];
                $bin .= $data;
            }
            $n = count($accessors);
            $primitives[] = ['attributes' => ['POSITION' => $n - 3, 'NORMAL' => $n - 2], 'indices' => $n - 1, 'material' => $matIndex++];
        }

        $gltf = [
            'asset' => ['version' => '2.0', 'generator' => 'smart-furniture demo models'],
            'scene' => 0,
            'scenes' => [['nodes' => [0]]],
            'nodes' => [['mesh' => 0, 'name' => 'furniture']],
            'meshes' => [['primitives' => $primitives]],
            'materials' => $materials,
            'buffers' => [['byteLength' => strlen($bin)]],
            'bufferViews' => $views,
            'accessors' => $accessors,
        ];
        $json = json_encode($gltf, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        $json .= str_repeat(' ', (4 - strlen($json) % 4) % 4);
        $body = pack('V', strlen($json)).'JSON'.$json.pack('V', strlen($bin))."BIN\0".$bin;

        return 'glTF'.pack('V', 2).pack('V', 12 + strlen($body)).$body;
    }

    /** Six faces (normal + 4 counter-clockwise corners) of an axis-aligned box. */
    private static function faces(array $a, array $b): array
    {
        [$x0, $y0, $z0] = $a;
        [$x1, $y1, $z1] = $b;

        return [
            [[0, 0, 1], [[$x0, $y0, $z1], [$x1, $y0, $z1], [$x1, $y1, $z1], [$x0, $y1, $z1]]],
            [[0, 0, -1], [[$x1, $y0, $z0], [$x0, $y0, $z0], [$x0, $y1, $z0], [$x1, $y1, $z0]]],
            [[1, 0, 0], [[$x1, $y0, $z1], [$x1, $y0, $z0], [$x1, $y1, $z0], [$x1, $y1, $z1]]],
            [[-1, 0, 0], [[$x0, $y0, $z0], [$x0, $y0, $z1], [$x0, $y1, $z1], [$x0, $y1, $z0]]],
            [[0, 1, 0], [[$x0, $y1, $z1], [$x1, $y1, $z1], [$x1, $y1, $z0], [$x0, $y1, $z0]]],
            [[0, -1, 0], [[$x0, $y0, $z0], [$x1, $y0, $z0], [$x1, $y0, $z1], [$x0, $y0, $z1]]],
        ];
    }
}
