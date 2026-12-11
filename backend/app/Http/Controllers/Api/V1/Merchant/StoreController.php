<?php

namespace App\Http\Controllers\Api\V1\Merchant;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProfileRequest;
use App\Http\Resources\StoreResource;
use App\Models\Store;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** The authenticated merchant's own store (one store per merchant). */
class StoreController extends Controller
{
    public function show(Request $request): StoreResource
    {
        return new StoreResource($this->ownStore($request)->loadCount('products'));
    }

    public function store(StoreProfileRequest $request): JsonResponse
    {
        abort_if($request->user()->store()->exists(), 409, __('api.store_exists'));

        $store = $request->user()->store()->create($this->payload($request));

        return (new StoreResource($store))->response()->setStatusCode(201);
    }

    public function update(StoreProfileRequest $request): StoreResource
    {
        $store = $this->ownStore($request);
        $store->update($this->payload($request, $store));

        return new StoreResource($store);
    }

    private function ownStore(Request $request): Store
    {
        return $request->user()->store()->first() ?? abort(404, __('api.store_missing'));
    }

    /** Validated fields plus uploaded images stored on the public disk. */
    private function payload(StoreProfileRequest $request, ?Store $store = null): array
    {
        $data = $request->safe()->except(['logo', 'cover_image']);

        foreach (['logo', 'cover_image'] as $field) {
            if ($request->hasFile($field)) {
                if ($store?->{$field}) {
                    Storage::disk('public')->delete($store->{$field});
                }
                $data[$field] = $request->file($field)->store("stores/{$field}", 'public');
            }
        }

        return $data;
    }
}
