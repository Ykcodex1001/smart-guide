<?php

namespace App\Http\Controllers\Api\V1\Merchant;

use App\Http\Controllers\Api\V1\Merchant\Concerns\OwnsProducts;
use App\Http\Controllers\Controller;
use App\Http\Requests\ProductRequest;
use App\Http\Resources\MerchantProductResource;
use App\Models\Product;
use App\Support\Media;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    use OwnsProducts;

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'status' => ['nullable', 'in:published,draft'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $products = $this->ownStore($request)->products()
            ->with(['category', 'store'])
            ->when($request->status, fn ($q, $s) => $q->where('is_published', $s === 'published'))
            ->when($request->search, fn ($q, $s) => $q->where('name', 'like', "%{$s}%"))
            ->latest('id')
            ->paginate(20);

        return MerchantProductResource::collection($products);
    }

    public function store(ProductRequest $request): JsonResponse
    {
        $store = $this->ownStore($request);

        $product = DB::transaction(function () use ($request, $store) {
            $product = $store->products()->create($request->safe()->except('images'));
            $this->storeImages($request, $product);

            return $product;
        });

        return (new MerchantProductResource($this->loaded($product)))->response()->setStatusCode(201);
    }

    public function show(Request $request, int $product): MerchantProductResource
    {
        return new MerchantProductResource($this->loaded($this->ownProduct($request, $product)));
    }

    public function update(ProductRequest $request, int $product): MerchantProductResource
    {
        $product = $this->ownProduct($request, $product);
        $product->update($request->safe()->except('images'));
        $this->storeImages($request, $product);

        return new MerchantProductResource($this->loaded($product));
    }

    /**
     * Products referenced by saved designs or inquiries are kept so those
     * records stay valid: the merchant should unpublish them instead.
     */
    public function destroy(Request $request, int $product): JsonResponse
    {
        $product = $this->ownProduct($request, $product);

        abort_if($product->isUsedInDesigns(), 409, __('api.product_in_use'));

        $files = [
            $product->model_3d_url,
            ...$product->images()->pluck('url'),
            ...$product->variants()->pluck('model_3d_url'),
        ];
        $product->delete();
        Media::delete(...$files);

        return response()->json(null, 204);
    }

    private function storeImages(ProductRequest $request, Product $product): void
    {
        if (! $request->hasFile('images')) {
            return;
        }

        $next = (int) $product->images()->max('sort_order');
        foreach ($request->file('images') as $file) {
            $product->images()->create([
                'url' => $file->store("products/{$product->id}/images", Media::DISK),
                'sort_order' => ++$next,
            ]);
        }

        if (! $product->thumbnail_url) {
            $product->refreshThumbnail();
        }
    }

    private function loaded(Product $product): Product
    {
        return $product->fresh(['category', 'store', 'images', 'variants']);
    }
}
