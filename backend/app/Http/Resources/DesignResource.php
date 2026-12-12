<?php

namespace App\Http\Resources;

use App\Support\Media;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A design with its placed products, live totals and per-merchant grouping. */
class DesignResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $items = $this->whenLoaded('items');
        $total = (float) $this->total_price;
        $budget = (float) $this->budget;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'room_id' => $this->room_id,
            'design_status' => $this->design_status,
            'budget' => $budget,
            'total_price' => $total,
            'remaining_budget' => round($budget - $total, 2),
            'over_budget' => $total > $budget,
            'currency' => 'DZD',
            'products_count' => $this->whenLoaded('items', fn () => $this->items->count()),
            'store_ids' => $this->whenLoaded('stores', fn () => $this->stores->pluck('id')),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($i) => [
                'id' => $i->id,
                'product_id' => $i->product_id,
                'variant_id' => $i->variant_id,
                'name' => $i->product->name,
                'category' => $i->product->category?->slug,
                'thumbnail_url' => Media::url($i->product->thumbnail_url),
                'model_3d_url' => Media::url($i->variant?->model_3d_url ?? $i->product->model_3d_url),
                'dimensions' => [
                    'length' => (float) $i->product->length,
                    'width' => (float) $i->product->width,
                    'height' => (float) $i->product->height,
                    'unit' => 'cm',
                ],
                'store' => ['id' => $i->product->store->id, 'store_name' => $i->product->store->store_name],
                'position' => ['x' => (float) $i->position_x, 'y' => (float) $i->position_y, 'z' => (float) $i->position_z, 'unit' => 'm'],
                'rotation_y' => (float) $i->rotation_y,
                'quantity' => $i->quantity,
                'unit_price' => (float) $i->unit_price_snapshot,
            ])),
            'by_store' => $this->whenLoaded('items', fn () => $this->items
                ->groupBy(fn ($i) => $i->product->store_id)
                ->map(fn ($group) => [
                    'store_id' => $group->first()->product->store->id,
                    'store_name' => $group->first()->product->store->store_name,
                    'products_count' => $group->sum('quantity'),
                    'subtotal' => round($group->sum(fn ($i) => $i->unit_price_snapshot * $i->quantity), 2),
                ])->values()),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
