<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Design extends Model
{
    protected $fillable = ['room_id', 'name', 'budget', 'total_price', 'design_status'];

    protected function casts(): array
    {
        return [
            'budget' => 'decimal:2',
            'total_price' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /** Stores the customer allowed for this design (one or many). */
    public function stores(): BelongsToMany
    {
        return $this->belongsToMany(Store::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(DesignProduct::class);
    }
}
