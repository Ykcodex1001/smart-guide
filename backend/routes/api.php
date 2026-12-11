<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoryController;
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

    // Public catalog
    Route::get('stores', [StoreController::class, 'index']);
    Route::get('stores/{store}', [StoreController::class, 'show']);
    Route::get('categories', [CategoryController::class, 'index']);
    Route::get('products', [ProductController::class, 'index']);
    Route::get('products/{product}', [ProductController::class, 'show'])->whereNumber('product');

    // Merchant area
    Route::middleware(['auth:sanctum', 'role:merchant'])->prefix('merchant')->group(function () {
        Route::get('store', [MerchantStoreController::class, 'show']);
        Route::post('store', [MerchantStoreController::class, 'store']);
        Route::put('store', [MerchantStoreController::class, 'update']);

        Route::get('products', [MerchantProductController::class, 'index']);
        Route::post('products', [MerchantProductController::class, 'store']);
        Route::whereNumber(['product', 'image', 'variant'])->prefix('products/{product}')->group(function () {
            Route::get('/', [MerchantProductController::class, 'show']);
            Route::put('/', [MerchantProductController::class, 'update']);
            Route::delete('/', [MerchantProductController::class, 'destroy']);

            Route::post('model', [ProductMediaController::class, 'uploadModel']);
            Route::delete('images/{image}', [ProductMediaController::class, 'destroyImage']);
            Route::post('publish', [ProductMediaController::class, 'publish']);
            Route::post('unpublish', [ProductMediaController::class, 'unpublish']);

            Route::post('variants', [VariantController::class, 'store']);
            Route::put('variants/{variant}', [VariantController::class, 'update']);
            Route::delete('variants/{variant}', [VariantController::class, 'destroy']);
        });
    });
});
