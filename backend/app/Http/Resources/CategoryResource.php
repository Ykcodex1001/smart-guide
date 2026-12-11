<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->localizedName(),
            'parent_id' => $this->parent_id,
            'image' => $this->image,
            'children' => self::collection($this->whenLoaded('children')),
        ];
    }
}
