<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Dimensions (length, width, height) are in centimeters. */
class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'category_id', 'name', 'description', 'price', 'length', 'width', 'height',
        'model_3d_url', 'thumbnail_url', 'scan_status', 'is_published', 'show_stock', 'stock_quantity',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'length' => 'decimal:2',
            'width' => 'decimal:2',
            'height' => 'decimal:2',
            'is_published' => 'boolean',
            'show_stock' => 'boolean',
            'stock_quantity' => 'integer',
        ];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    /**
     * Reasons the product cannot be published yet (empty when it can).
     * A product needs an approved 3D model, at least one image and an active store.
     *
     * @return list<string>
     */
    public function publishBlockers(): array
    {
        $blockers = [];

        if (! $this->model_3d_url || $this->scan_status !== 'approved') {
            $blockers[] = 'model_3d';
        }
        if (! $this->images()->exists()) {
            $blockers[] = 'images';
        }
        if (! $this->store->is_active) {
            $blockers[] = 'store_inactive';
        }

        return $blockers;
    }

    public function isUsedInDesigns(): bool
    {
        return DesignProduct::where('product_id', $this->id)->exists()
            || InquiryItem::where('product_id', $this->id)->exists();
    }

    /** Use the first image as thumbnail (or clear it when there are none). */
    public function refreshThumbnail(): void
    {
        $this->update(['thumbnail_url' => $this->images()->value('url')]);
    }

    /** Visible to customers: published, from an active store. */
    public function scopeAvailable(Builder $query): Builder
    {
        return $query->published()->whereHas('store', fn ($q) => $q->active());
    }

    /** Price of the product with an optional variant. */
    public function priceWith(?ProductVariant $variant): float
    {
        return round((float) $this->price + (float) ($variant?->price_adjustment ?? 0), 2);
    }

    /**
     * Mirror the latest scan on the product. A product that already has an
     * approved model keeps it (and stays publishable) while a new scan runs.
     */
    public function syncScanStatus(): void
    {
        $latest = $this->scanJobs()->latest('id')->first();
        if ($this->model_3d_url && $this->scan_status === 'approved' && $latest?->status !== 'approved') {
            return;
        }
        $map = [
            'uploaded' => 'uploaded', 'validating' => 'processing', 'reconstructing' => 'processing',
            'finishing' => 'processing', 'review' => 'review', 'approved' => 'approved',
            'capture_rejected' => 'failed', 'failed' => 'failed', 'rejected' => 'none',
        ];
        $this->update(['scan_status' => $latest ? $map[$latest->status] : 'none']);
    }

    public function scanJobs(): HasMany
    {
        return $this->hasMany(ScanJob::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }
}
