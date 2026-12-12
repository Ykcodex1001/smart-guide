<?php

namespace Tests\Unit;

use App\Support\GlbBox;
use App\Support\GlbInspector;
use PHPUnit\Framework\TestCase;

class GlbInspectorTest extends TestCase
{
    public function test_measures_box(): void
    {
        $b = GlbInspector::bounds(GlbBox::make(2.0, 1.6, 1.1));

        $this->assertEqualsWithDelta(2.0, $b['x'], 1e-6);
        $this->assertEqualsWithDelta(1.1, $b['y'], 1e-6);
        $this->assertEqualsWithDelta(1.6, $b['z'], 1e-6);
        $this->assertNull(GlbInspector::mismatch($b, 200, 160, 110));
        $this->assertSame(['length' => 200.0, 'width' => 160.0, 'height' => 110.0], GlbInspector::mismatch($b, 100, 80, 50));
    }

    public function test_applies_node_scale_and_rotation(): void
    {
        // Same 1 x 1 x 1 m box, scaled 2x on X and rotated 90° around Y.
        $glb = GlbBox::make(1.0, 1.0, 1.0);
        $jsonLength = unpack('V', substr($glb, 12, 4))[1];
        $gltf = json_decode(substr($glb, 20, $jsonLength), true);
        $gltf['nodes'][0]['scale'] = [2, 1, 1];
        $gltf['nodes'][0]['rotation'] = [0, sin(M_PI / 4), 0, cos(M_PI / 4)];
        $json = json_encode($gltf);
        $json .= str_repeat(' ', (4 - strlen($json) % 4) % 4);
        $rest = substr($glb, 20 + $jsonLength);
        $body = pack('V', strlen($json)).'JSON'.$json.$rest;
        $patched = 'glTF'.pack('V', 2).pack('V', 12 + strlen($body)).$body;

        $b = GlbInspector::bounds($patched);
        $this->assertEqualsWithDelta(1.0, $b['x'], 1e-6);
        $this->assertEqualsWithDelta(2.0, $b['z'], 1e-6);
    }

    public function test_no_geometry(): void
    {
        $json = json_encode(['asset' => ['version' => '2.0']]);
        $json .= str_repeat(' ', (4 - strlen($json) % 4) % 4);
        $body = pack('V', strlen($json)).'JSON'.$json;

        $this->assertNull(GlbInspector::bounds('glTF'.pack('V', 2).pack('V', 12 + strlen($body)).$body));
    }
}
