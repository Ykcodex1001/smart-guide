<?php

namespace App\Support;

/**
 * Builds a minimal GLB (glTF 2.0) box with exact real-world dimensions.
 * Used as a placeholder model for demo products until scanned models exist.
 *
 * Units are meters. The origin is at the center of the bottom face, Y up,
 * front facing +Z: the convention every furniture model should follow.
 */
final class GlbBox
{
    /** @param array{0: float, 1: float, 2: float, 3?: float} $rgba */
    public static function make(float $lengthM, float $widthM, float $heightM, array $rgba = [0.8, 0.8, 0.8, 1.0]): string
    {
        $x = $lengthM / 2;
        $z = $widthM / 2;
        $h = $heightM;

        // Each face: normal + 4 corners (counter-clockwise seen from outside).
        $faces = [
            [[0, 0, 1], [[-$x, 0, $z], [$x, 0, $z], [$x, $h, $z], [-$x, $h, $z]]],
            [[0, 0, -1], [[$x, 0, -$z], [-$x, 0, -$z], [-$x, $h, -$z], [$x, $h, -$z]]],
            [[1, 0, 0], [[$x, 0, $z], [$x, 0, -$z], [$x, $h, -$z], [$x, $h, $z]]],
            [[-1, 0, 0], [[-$x, 0, -$z], [-$x, 0, $z], [-$x, $h, $z], [-$x, $h, -$z]]],
            [[0, 1, 0], [[-$x, $h, $z], [$x, $h, $z], [$x, $h, -$z], [-$x, $h, -$z]]],
            [[0, -1, 0], [[-$x, 0, -$z], [$x, 0, -$z], [$x, 0, $z], [-$x, 0, $z]]],
        ];

        $positions = $normals = $indices = '';
        foreach ($faces as $f => [$normal, $corners]) {
            foreach ($corners as $c) {
                $positions .= pack('g3', ...$c);
                $normals .= pack('g3', ...$normal);
            }
            $base = $f * 4;
            $indices .= pack('v6', $base, $base + 1, $base + 2, $base, $base + 2, $base + 3);
        }

        $bin = $positions.$normals.$indices;
        $bin .= str_repeat("\0", (4 - strlen($bin) % 4) % 4);
        $posLen = strlen($positions);

        $gltf = [
            'asset' => ['version' => '2.0', 'generator' => 'smart-furniture placeholder'],
            'scene' => 0,
            'scenes' => [['nodes' => [0]]],
            'nodes' => [['mesh' => 0, 'name' => 'furniture']],
            'meshes' => [['primitives' => [[
                'attributes' => ['POSITION' => 0, 'NORMAL' => 1],
                'indices' => 2,
                'material' => 0,
            ]]]],
            'materials' => [['pbrMetallicRoughness' => [
                'baseColorFactor' => array_pad($rgba, 4, 1.0),
                'metallicFactor' => 0.0,
                'roughnessFactor' => 0.8,
            ]]],
            'buffers' => [['byteLength' => strlen($bin)]],
            'bufferViews' => [
                ['buffer' => 0, 'byteOffset' => 0, 'byteLength' => $posLen, 'target' => 34962],
                ['buffer' => 0, 'byteOffset' => $posLen, 'byteLength' => $posLen, 'target' => 34962],
                ['buffer' => 0, 'byteOffset' => 2 * $posLen, 'byteLength' => strlen($indices), 'target' => 34963],
            ],
            'accessors' => [
                ['bufferView' => 0, 'componentType' => 5126, 'count' => 24, 'type' => 'VEC3', 'min' => [-$x, 0, -$z], 'max' => [$x, $h, $z]],
                ['bufferView' => 1, 'componentType' => 5126, 'count' => 24, 'type' => 'VEC3'],
                ['bufferView' => 2, 'componentType' => 5123, 'count' => 36, 'type' => 'SCALAR'],
            ],
        ];

        $json = json_encode($gltf, JSON_UNESCAPED_SLASHES);
        $json .= str_repeat(' ', (4 - strlen($json) % 4) % 4);

        $body = pack('V', strlen($json)).'JSON'.$json.pack('V', strlen($bin))."BIN\0".$bin;

        return 'glTF'.pack('V', 2).pack('V', 12 + strlen($body)).$body;
    }
}
