<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Accepts only binary glTF 2.0 files (.glb): checks the 12-byte header
 * ("glTF" magic, version 2, declared length equal to the file size).
 */
class GlbFile implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            $fail(__('api.glb_invalid'));

            return;
        }

        $handle = fopen($value->getRealPath(), 'rb');
        $header = $handle ? fread($handle, 12) : false;
        if ($handle) {
            fclose($handle);
        }

        if ($header === false || strlen($header) < 12) {
            $fail(__('api.glb_invalid'));

            return;
        }

        ['magic' => $magic, 'version' => $version, 'length' => $length] = unpack('a4magic/Vversion/Vlength', $header);

        if ($magic !== 'glTF' || $version !== 2 || $length !== $value->getSize()) {
            $fail(__('api.glb_invalid'));
        }
    }
}
