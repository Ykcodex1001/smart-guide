<?php

namespace App\Http\Resources;

use App\Support\Media;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductVariantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'color' => $this->color,
            'material' => $this->material,
            'price_adjustment' => (float) $this->price_adjustment,
            'model_3d_url' => Media::url($this->model_3d_url),
        ];
    }
}
