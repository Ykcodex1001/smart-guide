<?php

namespace App\Http\Resources;

use App\Support\Media;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public view of a product. Dimensions are in centimeters, price in DZD.
 * Stock is shown only when the merchant chose to display it.
 */
class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'price' => (float) $this->price,
            'currency' => 'DZD',
            'dimensions' => [
                'length' => (float) $this->length,
                'width' => (float) $this->width,
                'height' => (float) $this->height,
                'unit' => 'cm',
            ],
            'model_3d_url' => Media::url($this->model_3d_url),
            'thumbnail_url' => Media::url($this->thumbnail_url),
            'stock_quantity' => $this->when($this->showsStock(), $this->stock_quantity),
            'category' => new CategoryResource($this->whenLoaded('category')),
            'store' => $this->whenLoaded('store', fn () => [
                'id' => $this->store->id,
                'store_name' => $this->store->store_name,
                'logo' => Media::url($this->store->logo),
                'wilaya' => $this->store->wilaya,
            ]),
            'images' => $this->whenLoaded('images', fn () => $this->images->map(fn ($i) => [
                'id' => $i->id,
                'url' => Media::url($i->url),
            ])),
            'variants' => ProductVariantResource::collection($this->whenLoaded('variants')),
            'created_at' => $this->created_at,
        ];
    }

    protected function showsStock(): bool
    {
        return $this->show_stock && $this->stock_quantity !== null;
    }
}
