<?php

namespace App\Services;

use App\Models\Design;
use App\Support\Media;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Photorealistic photo of a design: builds the scene (the customer's real
 * room, its colors and openings, and exactly the design's products at their
 * positions) and renders it with Blender Cycles (render/render_design.py).
 * The render never adds or replaces furniture.
 */
class DesignRenderer
{
    /** Scene for render_design.py, in meters (platform coordinates). */
    public function scene(Design $design): array
    {
        $design->loadMissing(['room.openings', 'items.product', 'items.variant']);
        $room = $design->room;
        $assets = config('services.render.assets');
        $disk = Storage::disk(Media::DISK);

        $scene = [
            'room' => [
                'length' => $room->length / 100,
                'width' => $room->width / 100,
                'height' => $room->height / 100,
                'wall_color' => $room->wall_color ?? '#efe9e1',
                'wall_colors' => (object) ($room->wall_colors ?? []),
                'floor_color' => $room->floor_color ?? '#c9a27a',
                'openings' => $room->openings->map(fn ($o) => [
                    'type' => $o->opening_type === 'window' ? 'window' : 'door',
                    'wall' => $o->wall_id,
                    'start' => $o->position_x / 100,
                    'width' => $o->width / 100,
                    'bottom' => $o->opening_type === 'window' ? $o->position_y / 100 : 0,
                    'height' => $o->height / 100,
                ])->values()->all(),
            ],
            'items' => $design->items->map(function ($item) use ($disk) {
                $model = $item->variant?->model_3d_url ?? $item->product->model_3d_url;
                if (! $model || ! $disk->exists($model)) {
                    throw new RuntimeException('missing_model');
                }

                $turned = in_array((int) $item->rotation_y % 180, [90, -90], true);

                return [
                    'model' => $disk->path($model),
                    'x' => (float) $item->position_x,
                    'z' => (float) $item->position_z,
                    'rotation_y' => (float) $item->rotation_y,
                    // Footprint on the floor (x, z) in meters: keeps the camera away from the furniture.
                    'size' => $turned
                        ? [$item->product->width / 100, $item->product->length / 100]
                        : [$item->product->length / 100, $item->product->width / 100],
                ];
            })->values()->all(),
        ];
        // Real materials: wood floor tinted with the room's floor color, plaster
        // walls in the measured paint color, daylight sky through the windows.
        if (is_dir("$assets/floor")) {
            $scene['room']['floor_texture'] = "$assets/floor";
            $scene['room']['floor_tile'] = 2.2;
        }
        if (is_dir("$assets/wall")) {
            $scene['room']['wall_texture'] = "$assets/wall";
        }
        if (is_file("$assets/sky.hdr")) {
            $scene['hdri'] = "$assets/sky.hdr";
        }

        return $scene;
    }

    /** Renders and returns the stored image path (public disk). */
    public function render(Design $design): string
    {
        $c = config('services.render');
        $dir = storage_path('app/private/renders');
        @mkdir($dir, 0775, true);
        $sceneFile = "$dir/design-{$design->id}.json";
        $out = "$dir/design-{$design->id}.png";
        @unlink($out);
        file_put_contents($sceneFile, json_encode($this->scene($design)));

        $result = Process::timeout($c['timeout'])->run([
            $c['python'], $c['script'], $sceneFile, $out,
            '--samples', (string) $c['samples'], '--width', (string) $c['width'], '--height', (string) $c['height'],
        ]);
        @unlink($sceneFile);
        if (! $result->successful() || ! is_file($out)) {
            throw new RuntimeException('render_failed: '.substr($result->errorOutput() ?: $result->output(), -300));
        }

        // JPEG for the phone (a render is ~1 MB as PNG).
        $path = "designs/{$design->id}/render-".substr(md5((string) microtime(true)), 0, 8).'.jpg';
        $img = imagecreatefrompng($out);
        ob_start();
        imagejpeg($img, null, 88);
        imagedestroy($img);
        Storage::disk(Media::DISK)->put($path, ob_get_clean());
        @unlink($out);

        return $path;
    }
}
