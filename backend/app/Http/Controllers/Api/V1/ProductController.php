<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Public catalog: only published products of active stores. */
class ProductController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $f = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'store_ids' => ['nullable', 'array', 'max:50'],
            'store_ids.*' => ['integer'],
            'category_id' => ['nullable', 'integer'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0'],
            // "Fits within": maximum footprint and height in cm.
            'max_length' => ['nullable', 'numeric', 'gt:0'],
            'max_width' => ['nullable', 'numeric', 'gt:0'],
            'max_height' => ['nullable', 'numeric', 'gt:0'],
            'sort' => ['nullable', 'in:newest,price_asc,price_desc'],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
        ]);

        $query = $this->visible()
            ->with(['category', 'store'])
            ->when($f['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$s}%")
                ->orWhere('description', 'like', "%{$s}%")))
            ->when($f['store_ids'] ?? null, fn ($q, $ids) => $q->whereIn('store_id', $ids))
            ->when($f['category_id'] ?? null, fn ($q, $id) => $q->whereIn('category_id', $this->categoryWithChildren($id)))
            ->when(isset($f['min_price']), fn ($q) => $q->where('price', '>=', $f['min_price']))
            ->when(isset($f['max_price']), fn ($q) => $q->where('price', '<=', $f['max_price']))
            ->when(isset($f['max_height']), fn ($q) => $q->where('height', '<=', $f['max_height']));

        // Footprint fits if it fits in either orientation (rotated 90°).
        if (isset($f['max_length']) || isset($f['max_width'])) {
            $l = $f['max_length'] ?? PHP_INT_MAX;
            $w = $f['max_width'] ?? PHP_INT_MAX;
            $query->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('length', '<=', $l)->where('width', '<=', $w))
                ->orWhere(fn ($q) => $q->where('length', '<=', $w)->where('width', '<=', $l)));
        }

        match ($f['sort'] ?? 'newest') {
            'price_asc' => $query->orderBy('price'),
            'price_desc' => $query->orderByDesc('price'),
            default => $query->latest('id'),
        };

        return ProductResource::collection($query->paginate($f['per_page'] ?? 20)->withQueryString());
    }

    public function show(int $product): ProductResource
    {
        return new ProductResource(
            $this->visible()->with(['category', 'store', 'images', 'variants'])->findOrFail($product)
        );
    }

    private function visible(): Builder
    {
        return Product::published()->whereHas('store', fn ($q) => $q->active());
    }

    /** @return list<int> */
    private function categoryWithChildren(int $id): array
    {
        return [$id, ...Category::where('parent_id', $id)->pluck('id')];
    }
}
