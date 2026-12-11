<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A real product placed in a design. Positions are in meters (Unity units). */
class DesignProduct extends Model
{
    protected $fillable = [
        'product_id', 'variant_id', 'position_x', 'position_y', 'position_z',
        'rotation_y', 'quantity', 'unit_price_snapshot',
    ];

    protected function casts(): array
    {
        return ['unit_price_snapshot' => 'decimal:2', 'quantity' => 'integer'];
    }

    public function design(): BelongsTo
    {
        return $this->belongsTo(Design::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }
}
