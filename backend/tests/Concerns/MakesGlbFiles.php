<?php

namespace Tests\Concerns;

use App\Support\GlbBox;
use Illuminate\Http\UploadedFile;

trait MakesGlbFiles
{
    /** A valid GLB box with the given real-world size (meters). */
    protected function fakeGlb(float $length = 2.0, float $width = 1.6, float $height = 1.1, string $name = 'model.glb'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'glb');
        file_put_contents($path, GlbBox::make($length, $width, $height));

        return new UploadedFile($path, $name, 'model/gltf-binary', null, true);
    }
}
