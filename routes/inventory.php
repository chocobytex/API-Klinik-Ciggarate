<?php

use App\Http\Controllers\Api\InventoryController;
use App\Http\Middleware\EnsureAdmin;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('inventory', [InventoryController::class, 'index']);
    Route::get('inventory/movements', [InventoryController::class, 'movements']);
    Route::get('katalog/inventaris', [InventoryController::class, 'index']);

    Route::middleware(EnsureAdmin::class)->group(function () {
        Route::patch('inventory', [InventoryController::class, 'update']);
    });
});
