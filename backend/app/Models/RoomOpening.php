<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoomOpening extends Model
{
    protected $fillable = ['opening_type', 'wall_id', 'position_x', 'position_y', 'width', 'height'];

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}
