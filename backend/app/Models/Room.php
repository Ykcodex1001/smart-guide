<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Dimensions are in centimeters. Scan media is private to its owner. */
class Room extends Model
{
    protected $fillable = [
        'name', 'room_type', 'capture_source', 'length', 'width', 'height', 'wall_color', 'wall_colors', 'floor_color',
        'scan_media_url', 'retain_scan_media', 'room_model_url',
    ];

    protected $hidden = ['scan_media_url'];

    protected function casts(): array
    {
        return [
            'length' => 'decimal:2',
            'width' => 'decimal:2',
            'height' => 'decimal:2',
            'retain_scan_media' => 'boolean',
            'wall_colors' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function openings(): HasMany
    {
        return $this->hasMany(RoomOpening::class);
    }

    public function designs(): HasMany
    {
        return $this->hasMany(Design::class);
    }
}
