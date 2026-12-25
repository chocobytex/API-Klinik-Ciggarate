<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\TransferController;
use App\Http\Middleware\EnsureAdmin;
use Illuminate\Support\Facades\Route;

// Publik, dibatasi 5 percobaan per menit
Route::middleware('throttle:5,1')->group(function () {
    Route::post('login/admin', [AuthController::class, 'loginAdmin']);
    Route::post('login/cashier', [AuthController::class, 'loginCashier']);
});

// Wajib login (header: Authorization: Bearer <token>)
Route::middleware('auth:sanctum')->group(function () {
    // Khusus admin. Harus di atas, supaya products/export tidak dianggap {product}
    Route::middleware(EnsureAdmin::class)->group(function () {
        Route::post('register', [AuthController::class, 'register']);
        Route::post('products/import', [ProductController::class, 'import']);
        Route::get('products/export', [ProductController::class, 'export']);
        Route::apiResource('products', ProductController::class)->only(['store', 'update', 'destroy']);

        Route::post('transfers', [TransferController::class, 'store']);
        Route::post('transfers/{transfer}/receive', [TransferController::class, 'receive']);
        Route::post('transfers/{transfer}/cancel', [TransferController::class, 'cancel']);
    });

    // Admin dan kasir
    Route::get('dashboard', [DashboardController::class, 'index']);
    Route::apiResource('products', ProductController::class)->only(['index', 'show']);
    Route::apiResource('transfers', TransferController::class)->only(['index', 'show']);

    Route::prefix('katalog')->group(function () {
        Route::get('produk', [ProductController::class, 'index']);
        Route::get('transfer', [TransferController::class, 'index']);

        // Masih kosong, menunggu dibuat
        foreach (['inventaris', 'koleksi'] as $menu) {
            Route::get($menu, fn () => response()->json([
                'message' => "Data $menu",
                'data' => [],
            ]));
        }
    });
});

require __DIR__.'/inventory.php';

require __DIR__.'/collections.php';
