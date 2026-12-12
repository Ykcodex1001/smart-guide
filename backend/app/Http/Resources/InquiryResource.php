<?php

namespace App\Http\Resources;

use App\Support\Media;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InquiryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'design_id' => $this->design_id,
            'status' => $this->status,
            'total_price' => (float) $this->total_price,
            'currency' => 'DZD',
            'message' => $this->message,
            'store' => $this->whenLoaded('store', fn () => [
                'id' => $this->store->id,
                'store_name' => $this->store->store_name,
                'phone' => $this->store->phone,
            ]),
            // The merchant needs the customer's contact to confirm availability.
            'customer' => $this->whenLoaded('customer', fn () => [
                'id' => $this->customer->id,
                'full_name' => $this->customer->full_name,
                'phone' => $this->customer->phone,
                'email' => $this->customer->email,
            ]),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($i) => [
                'product_id' => $i->product_id,
                'variant_id' => $i->variant_id,
                'name' => $i->product->name,
                'thumbnail_url' => Media::url($i->product->thumbnail_url),
                'quantity' => $i->quantity,
                'unit_price' => (float) $i->price_snapshot,
                'subtotal' => round($i->price_snapshot * $i->quantity, 2),
            ])),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
