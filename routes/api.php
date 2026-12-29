<?php

use App\Http\Controllers\Api\V1\ShopController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', fn () => response()->json([
        'data' => ['status' => 'ok'],
    ]))->name('api.v1.health');

    Route::middleware(['auth:sanctum', 'tenant'])->group(function (): void {
        Route::get('/shops', [ShopController::class, 'index'])->name('api.v1.shops.index');
        Route::post('/shops', [ShopController::class, 'store'])->name('api.v1.shops.store');
        Route::get('/shops/{shop}', [ShopController::class, 'show'])
            ->middleware('shop')
            ->name('api.v1.shops.show');
    });
});
