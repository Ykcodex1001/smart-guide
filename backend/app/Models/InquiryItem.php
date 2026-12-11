<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InquiryItem extends Model
{
    protected $fillable = ['product_id', 'store_id', 'variant_id', 'quantity', 'price_snapshot'];

    protected function casts(): array
    {
        return ['price_snapshot' => 'decimal:2', 'quantity' => 'integer'];
    }

    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(PurchaseInquiry::class, 'inquiry_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
