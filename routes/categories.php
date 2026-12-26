<?php

use App\Http\Controllers\Api\CategoryController;
use App\Http\Middleware\EnsureAdmin;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('categories', [CategoryController::class, 'index']);
    Route::get('categories/{category}', [CategoryController::class, 'show'])->whereNumber('category');
    Route::get('katalog/kategori', [CategoryController::class, 'index']);

    Route::middleware(EnsureAdmin::class)->group(function () {
        Route::post('categories/reorder', [CategoryController::class, 'reorder']);
        Route::post('categories/bulk-active', [CategoryController::class, 'bulkActive']);
        Route::post('categories', [CategoryController::class, 'store']);
        Route::put('categories/{category}', [CategoryController::class, 'update'])->whereNumber('category');
        Route::patch('categories/{category}', [CategoryController::class, 'update'])->whereNumber('category');
        Route::patch('categories/{category}/active', [CategoryController::class, 'active'])->whereNumber('category');
        Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->whereNumber('category');
    });
});
