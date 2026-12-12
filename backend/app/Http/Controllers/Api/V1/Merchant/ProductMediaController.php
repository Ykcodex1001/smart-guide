<?php

namespace App\Http\Controllers\Api\V1\Merchant;

use App\Http\Controllers\Api\V1\Merchant\Concerns\OwnsProducts;
use App\Http\Controllers\Controller;
use App\Http\Resources\MerchantProductResource;
use App\Rules\GlbFile;
use App\Rules\ModelMatchesProduct;
use App\Support\Media;
use Illuminate\Http\Request;

/** 3D model upload, image removal, and publishing. */
class ProductMediaController extends Controller
{
    use OwnsProducts;

    /**
     * Upload a ready GLB model (manually prepared or from the assisted
     * pipeline). A merchant-uploaded model counts as approved.
     */
    public function uploadModel(Request $request, int $product): MerchantProductResource
    {
        $product = $this->ownProduct($request, $product);
        $request->validate(['model' => ['bail', 'required', 'file', 'max:51200', new GlbFile, new ModelMatchesProduct($product)]]);

        $old = $product->model_3d_url;
        $path = $request->file('model')->storeAs(
            "products/{$product->id}/models",
            uniqid('model_').'.glb',
            Media::DISK
        );
        $product->update(['model_3d_url' => $path, 'scan_status' => 'approved']);
        Media::delete($old);

        return new MerchantProductResource($product->fresh(['category', 'store', 'images', 'variants']));
    }

    public function destroyImage(Request $request, int $product, int $image): MerchantProductResource
    {
        $product = $this->ownProduct($request, $product);
        $image = $product->images()->findOrFail($image);

        abort_if($product->is_published && $product->images()->count() === 1, 422, __('api.last_image'));

        $image->delete();
        Media::delete($image->url);
        if ($product->thumbnail_url === $image->url) {
            $product->refreshThumbnail();
        }

        return new MerchantProductResource($product->fresh(['category', 'store', 'images', 'variants']));
    }

    public function publish(Request $request, int $product): MerchantProductResource
    {
        $product = $this->ownProduct($request, $product);
        $blockers = $product->publishBlockers();

        abort_if($blockers !== [], response()->json([
            'message' => __('api.cannot_publish'),
            'publish_blockers' => $blockers,
        ], 422));

        $product->update(['is_published' => true]);

        return new MerchantProductResource($product->fresh(['category', 'store', 'images', 'variants']));
    }

    public function unpublish(Request $request, int $product): MerchantProductResource
    {
        $product = $this->ownProduct($request, $product);
        $product->update(['is_published' => false]);

        return new MerchantProductResource($product->fresh(['category', 'store', 'images', 'variants']));
    }
}
