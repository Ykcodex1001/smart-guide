<?php

namespace Tests\Unit;

use App\Support\GlbBox;
use PHPUnit\Framework\TestCase;

class GlbBoxTest extends TestCase
{
    public function test_builds_a_valid_glb_with_exact_bounds(): void
    {
        $glb = GlbBox::make(2.0, 1.6, 1.1);

        $header = unpack('a4magic/Vversion/Vlength', substr($glb, 0, 12));
        $this->assertSame('glTF', $header['magic']);
        $this->assertSame(2, $header['version']);
        $this->assertSame(strlen($glb), $header['length']);

        $jsonLength = unpack('V', substr($glb, 12, 4))[1];
        $this->assertSame('JSON', substr($glb, 16, 4));
        $gltf = json_decode(substr($glb, 20, $jsonLength), true);

        $position = $gltf['accessors'][0];
        $this->assertEqualsWithDelta([-1.0, 0.0, -0.8], $position['min'], 1e-6);
        $this->assertEqualsWithDelta([1.0, 1.1, 0.8], $position['max'], 1e-6);

        $binHeader = unpack('Vlength/a4type', substr($glb, 20 + $jsonLength, 8));
        $this->assertSame("BIN\0", $binHeader['type']);
        $this->assertSame($gltf['buffers'][0]['byteLength'], $binHeader['length']);
    }
}
