<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\DesignController;
use App\Http\Controllers\Api\V1\DesignItemController;
use App\Http\Controllers\Api\V1\DesignRenderController;
use App\Http\Controllers\Api\V1\InquiryController;
use App\Http\Controllers\Api\V1\KiriWebhookController;
use App\Http\Controllers\Api\V1\Merchant\ScanController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\RoomController;
use App\Http\Controllers\Api\V1\Merchant\ProductController as MerchantProductController;
use App\Http\Controllers\Api\V1\Merchant\ProductMediaController;
use App\Http\Controllers\Api\V1\Merchant\StoreController as MerchantStoreController;
use App\Http\Controllers\Api\V1\Merchant\VariantController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\StoreController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Authentication
    Route::prefix('auth')->group(function () {
        Route::middleware('throttle:auth')->group(function () {
            Route::post('register', [AuthController::class, 'register']);
            Route::post('login', [AuthController::class, 'login']);
        });
        Route::middleware('auth:sanctum')->group(function () {
            Route::post('logout', [AuthController::class, 'logout']);
            Route::get('me', [AuthController::class, 'me']);
        });
    });

    // KIRI Engine status callbacks (hint only, see the controller).
    Route::post('webhooks/kiri', KiriWebhookController::class)->middleware('throttle:60,1');

    // Public catalog
    Route::get('stores', [StoreController::class, 'index']);
    Route::get('stores/{store}', [StoreController::class, 'show']);
    Route::get('categories', [CategoryController::class, 'index']);
    Route::get('products', [ProductController::class, 'index']);
    Route::get('products/{product}', [ProductController::class, 'show'])->whereNumber('product');

    // Customer area: rooms, designs, purchase inquiries
    Route::middleware(['auth:sanctum', 'role:customer,admin'])->group(function () {
        Route::post('rooms/import', [RoomController::class, 'import']);
        Route::post('rooms/{room}/photos', [RoomController::class, 'photos']);
        Route::apiResource('rooms', RoomController::class);
        Route::post('rooms/{room}/scan', [RoomController::class, 'uploadScan']);
        Route::get('rooms/{room}/scan', [RoomController::class, 'downloadScan']);
        Route::delete('rooms/{room}/scan', [RoomController::class, 'destroyScan']);

        Route::post('designs/generate', [DesignController::class, 'generate']);
        Route::apiResource('designs', DesignController::class)->except('store');
        Route::prefix('designs/{design}')->group(function () {
            Route::post('products', [DesignItemController::class, 'store']);
            Route::put('products/{item}', [DesignItemController::class, 'replace']);
            Route::put('products/{item}/position', [DesignItemController::class, 'move']);
            Route::delete('products/{item}', [DesignItemController::class, 'destroy']);
            Route::post('validate-budget', [DesignItemController::class, 'validateBudget']);
            Route::post('recalculate', [DesignItemController::class, 'recalculate']);
            Route::post('render', [DesignRenderController::class, 'store']);
            Route::get('render', [DesignRenderController::class, 'show']);
        });

        Route::post('inquiries', [InquiryController::class, 'store']);
    });

    // Inquiries: customers see what they sent, merchants what their store received.
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('inquiries', [InquiryController::class, 'index']);
        Route::get('inquiries/{inquiry}', [InquiryController::class, 'show'])->whereNumber('inquiry');
        Route::put('inquiries/{inquiry}', [InquiryController::class, 'update'])->whereNumber('inquiry');
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::post('notifications/read', [NotificationController::class, 'markAllRead']);
    });

    // Merchant area
    Route::middleware(['auth:sanctum', 'role:merchant'])->prefix('merchant')->group(function () {
        Route::get('store', [MerchantStoreController::class, 'show']);
        Route::post('store', [MerchantStoreController::class, 'store']);
        Route::put('store', [MerchantStoreController::class, 'update']);

        Route::get('products', [MerchantProductController::class, 'index']);
        Route::post('products', [MerchantProductController::class, 'store']);

        Route::whereNumber('scan')->prefix('scans/{scan}')->group(function () {
            Route::get('status', [ScanController::class, 'show']);
            Route::post('adjust', [ScanController::class, 'adjust']);
            Route::post('spec', [ScanController::class, 'describe']);
            Route::post('approve', [ScanController::class, 'approve']);
            Route::post('reject', [ScanController::class, 'reject']);
        });
        Route::whereNumber(['product', 'image', 'variant'])->prefix('products/{product}')->group(function () {
            Route::get('/', [MerchantProductController::class, 'show']);
            Route::put('/', [MerchantProductController::class, 'update']);
            Route::delete('/', [MerchantProductController::class, 'destroy']);

            Route::post('model', [ProductMediaController::class, 'uploadModel']);
            Route::delete('images/{image}', [ProductMediaController::class, 'destroyImage']);
            Route::post('publish', [ProductMediaController::class, 'publish']);
            Route::post('unpublish', [ProductMediaController::class, 'unpublish']);

            Route::post('scan', [ScanController::class, 'store']);
            Route::get('scans', [ScanController::class, 'index']);

            Route::post('variants', [VariantController::class, 'store']);
            Route::put('variants/{variant}', [VariantController::class, 'update']);
            Route::delete('variants/{variant}', [VariantController::class, 'destroy']);
        });
    });
});
