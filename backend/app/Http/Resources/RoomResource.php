<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RoomResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'room_type' => $this->room_type,
            'dimensions' => [
                'length' => (float) $this->length,
                'width' => (float) $this->width,
                'height' => (float) $this->height,
                'unit' => 'cm',
            ],
            'capture_source' => $this->capture_source,
            'appearance' => [
                'wall_color' => $this->wall_color ?? '#efe9e1',
                'wall_colors' => (object) ($this->wall_colors ?? []),
                'floor_color' => $this->floor_color ?? '#c9a27a',
                'from_photos' => $this->wall_color !== null || $this->floor_color !== null,
            ],
            'openings' => $this->whenLoaded('openings', fn () => $this->openings->map(fn ($o) => [
                'id' => $o->id,
                'opening_type' => $o->opening_type,
                'wall_id' => $o->wall_id,
                'position_x' => (float) $o->position_x,
                'position_y' => (float) $o->position_y,
                'width' => (float) $o->width,
                'height' => (float) $o->height,
            ])),
            'has_scan_media' => $this->scan_media_url !== null,
            'retain_scan_media' => $this->retain_scan_media,
            'room_model_url' => $this->room_model_url,
            'created_at' => $this->created_at,
        ];
    }
}
