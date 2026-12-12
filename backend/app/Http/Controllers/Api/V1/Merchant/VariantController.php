<?php

namespace App\Http\Controllers\Api\V1\Merchant;

use App\Http\Controllers\Api\V1\Merchant\Concerns\OwnsProducts;
use App\Http\Controllers\Controller;
use App\Http\Resources\ProductVariantResource;
use App\Models\Product;
use App\Rules\GlbFile;
use App\Rules\ModelMatchesProduct;
use App\Support\Media;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Color / material variants. A variant may have its own GLB model. */
class VariantController extends Controller
{
    use OwnsProducts;

    public function store(Request $request, int $product): JsonResponse
    {
        $product = $this->ownProduct($request, $product);
        $variant = $product->variants()->create($this->payload($request, $product, true));

        return (new ProductVariantResource($variant))->response()->setStatusCode(201);
    }

    public function update(Request $request, int $product, int $variant): ProductVariantResource
    {
        $product = $this->ownProduct($request, $product);
        $variant = $product->variants()->findOrFail($variant);
        $old = $variant->model_3d_url;

        $data = $this->payload($request, $product, false);
        $variant->update($data);
        if (isset($data['model_3d_url'])) {
            Media::delete($old);
        }

        return new ProductVariantResource($variant);
    }

    public function destroy(Request $request, int $product, int $variant): JsonResponse
    {
        $variant = $this->ownProduct($request, $product)->variants()->findOrFail($variant);
        $variant->delete();
        Media::delete($variant->model_3d_url);

        return response()->json(null, 204);
    }

    private function payload(Request $request, Product $product, bool $creating): array
    {
        $data = $request->validate([
            'color' => [$creating ? 'required_without:material' : 'sometimes', 'nullable', 'string', 'max:60'],
            'material' => [$creating ? 'required_without:color' : 'sometimes', 'nullable', 'string', 'max:60'],
            // The variant price (base + adjustment) must not go below zero.
            'price_adjustment' => ['sometimes', 'numeric', 'min:'.(-1 * (float) $product->price), 'max:99999999'],
            'model' => ['bail', 'sometimes', 'file', 'max:51200', new GlbFile, new ModelMatchesProduct($product)],
        ]);

        if ($request->hasFile('model')) {
            $data['model_3d_url'] = $request->file('model')->storeAs(
                "products/{$product->id}/variants",
                uniqid('variant_').'.glb',
                Media::DISK
            );
        }
        unset($data['model']);

        return $data;
    }
}
