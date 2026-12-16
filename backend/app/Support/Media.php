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

        if (str_starts_with($path, 'http')) {
            return $path;
        }
        // In a request, link to the host the app used to reach us (a phone on
        // the shop's Wi-Fi calls http://192.168.x.x:8000, not APP_URL).
        if (! app()->runningInConsole() && request()->getHost() !== '') {
            return url('storage/'.ltrim($path, '/'));
        }

        return Storage::disk(self::DISK)->url($path);
    }

    public static function delete(?string ...$paths): void
    {
        $local = array_filter($paths, fn ($p) => $p && ! str_starts_with($p, 'http'));

        if ($local) {
            Storage::disk(self::DISK)->delete($local);
        }
    }
}
