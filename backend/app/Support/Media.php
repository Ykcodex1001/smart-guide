<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/** Stored files are kept as disk paths in the database and exposed as URLs. */
final class Media
{
    public const DISK = 'public';

    public static function url(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        return str_starts_with($path, 'http') ? $path : Storage::disk(self::DISK)->url($path);
    }

    public static function delete(?string ...$paths): void
    {
        $local = array_filter($paths, fn ($p) => $p && ! str_starts_with($p, 'http'));

        if ($local) {
            Storage::disk(self::DISK)->delete($local);
        }
    }
}
