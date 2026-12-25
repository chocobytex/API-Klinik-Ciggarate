<?php

use App\Http\Controllers\Api\CollectionController;
use App\Http\Middleware\EnsureAdmin;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    // Admin dan kasir
    Route::get('collections', [CollectionController::class, 'index']);
    Route::get('collections/{id}', [CollectionController::class, 'show'])->whereNumber('id');
    Route::get('katalog/koleksi', [CollectionController::class, 'index']);

    // Khusus admin
    Route::middleware(EnsureAdmin::class)->group(function () {
        Route::post('collections', [CollectionController::class, 'store']);
        Route::post('collections/reorder', [CollectionController::class, 'reorder']);
        Route::post('collections/bulk-active', [CollectionController::class, 'bulkActive']);
        Route::put('collections/{id}', [CollectionController::class, 'update'])->whereNumber('id');
        Route::patch('collections/{id}/active', [CollectionController::class, 'active'])->whereNumber('id');
        Route::delete('collections/{id}', [CollectionController::class, 'destroy'])->whereNumber('id');
    });
});
