<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/** The owning merchant's view: adds publishing state and private stock. */
class MerchantProductResource extends ProductResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'category_id' => $this->category_id,
            'category_slug' => $this->category?->slug,
            'builder_type' => \App\Support\FurnitureSpec::typeFor($this->category?->slug), // null: no questionnaire / AI model for this category
            'scan_status' => $this->scan_status,
            'is_published' => $this->is_published,
            'show_stock' => $this->show_stock,
            'stock_quantity' => $this->stock_quantity,
            'can_publish' => $this->publishBlockers() === [],
            'publish_blockers' => $this->publishBlockers(),
            'updated_at' => $this->updated_at,
        ];
    }
}
