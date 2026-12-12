<?php

namespace App\Rules;

use App\Models\Product;
use App\Support\GlbInspector;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * A 3D model must have the product's real dimensions (±5%), otherwise room
 * fitting would be wrong. Run after GlbFile.
 */
class ModelMatchesProduct implements ValidationRule
{
    public function __construct(private Product $product) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            return;
        }
        $bounds = GlbInspector::bounds(file_get_contents($value->getRealPath()));
        if ($bounds === null) {
            $fail(__('api.glb_no_geometry'));

            return;
        }

        $measured = GlbInspector::mismatch($bounds, (float) $this->product->length, (float) $this->product->width, (float) $this->product->height);
        if ($measured !== null) {
            $fail(__('api.glb_wrong_size', [
                'measured' => "{$measured['length']} × {$measured['width']} × {$measured['height']}",
                'expected' => (float) $this->product->length.' × '.(float) $this->product->width.' × '.(float) $this->product->height,
            ]));
        }
    }
}
