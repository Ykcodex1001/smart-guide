<?php

namespace App\Http\Controllers\Api\V1\Merchant\Concerns;

use App\Models\Product;
use App\Models\Store;
use Illuminate\Http\Request;

/**
 * Resolves resources through the merchant's own store, so another
 * merchant's product id answers 404 rather than revealing it exists.
 */
trait OwnsProducts
{
    protected function ownStore(Request $request): Store
    {
        return $request->user()->store()->first() ?? abort(404, __('api.store_missing'));
    }

    protected function ownProduct(Request $request, int|string $id): Product
    {
        return $this->ownStore($request)->products()->findOrFail($id);
    }
}
