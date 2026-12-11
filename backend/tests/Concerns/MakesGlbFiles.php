<?php

namespace Tests\Concerns;

use Illuminate\Http\UploadedFile;

trait MakesGlbFiles
{
    /** A minimal valid GLB: 12-byte header + one JSON chunk. */
    protected function fakeGlb(string $name = 'chair.glb'): UploadedFile
    {
        $json = json_encode(['asset' => ['version' => '2.0']]);
        $json .= str_repeat(' ', (4 - strlen($json) % 4) % 4);
        $chunk = pack('V', strlen($json)).'JSON'.$json;
        $bytes = 'glTF'.pack('V', 2).pack('V', 12 + strlen($chunk)).$chunk;

        $path = tempnam(sys_get_temp_dir(), 'glb');
        file_put_contents($path, $bytes);

        return new UploadedFile($path, $name, 'model/gltf-binary', null, true);
    }
}
