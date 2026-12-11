<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\StoreResource;
use App\Models\Store;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Public store discovery for customers. */
class StoreController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'wilaya' => ['nullable', 'string', 'max:64'],
        ]);

        $stores = Store::active()
            ->withCount(['products' => fn ($q) => $q->published()])
            ->when($request->search, fn ($q, $s) => $q->where('store_name', 'like', "%{$s}%"))
            ->when($request->wilaya, fn ($q, $w) => $q->where('wilaya', $w))
            ->orderBy('store_name')
            ->paginate(20);

        return StoreResource::collection($stores);
    }

    public function show(Store $store): StoreResource
    {
        abort_unless($store->is_active, 404);

        return new StoreResource($store->loadCount(['products' => fn ($q) => $q->published()]));
    }
}
