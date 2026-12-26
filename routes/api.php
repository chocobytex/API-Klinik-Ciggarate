<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\OutletController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\StockTransferController;
use App\Http\Middleware\EnsureAdmin;
use Illuminate\Support\Facades\Route;

// Publik, dibatasi 5 percobaan per menit
Route::middleware('throttle:5,1')->group(function () {
    Route::post('login', [AuthController::class, 'login']);
    Route::post('login/admin', [AuthController::class, 'loginAdmin']);
    Route::post('login/cashier', [AuthController::class, 'loginCashier']);
});

// Wajib login (header: Authorization: Bearer <token>)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('me', [AuthController::class, 'me']);
    Route::post('select-outlet', [AuthController::class, 'selectOutlet']);
    Route::post('me/switch-outlet', [AuthController::class, 'switchOutlet']);
    Route::post('logout', [AuthController::class, 'logout']);
    Route::get('home', [DashboardController::class, 'index']);
    Route::get('dashboard', [DashboardController::class, 'index']);

    // Khusus owner / admin. Route statis di atas route parameter.
    Route::middleware(EnsureAdmin::class)->group(function () {
        Route::post('register', [AuthController::class, 'register']);

        Route::apiResource('outlets', OutletController::class)->only(['store', 'update', 'destroy']);

        Route::get('products/export', [ProductController::class, 'export']);
        Route::apiResource('products', ProductController::class)->only(['store', 'update', 'destroy']);

        Route::post('stock-transfers', [StockTransferController::class, 'store']);
        Route::post('stock-transfers/{stockTransfer}/send', [StockTransferController::class, 'send']);
        Route::post('stock-transfers/{stockTransfer}/receive', [StockTransferController::class, 'receive']);
        Route::post('stock-transfers/{stockTransfer}/cancel', [StockTransferController::class, 'cancel']);
    });

    // Semua role yang login
    Route::apiResource('outlets', OutletController::class)->only(['index', 'show']);
    Route::apiResource('products', ProductController::class)->only(['index', 'show']);
    Route::apiResource('stock-transfers', StockTransferController::class)->only(['index', 'show']);
    Route::get('transfers', [StockTransferController::class, 'index']);

    Route::prefix('katalog')->group(function () {
        Route::get('produk', [ProductController::class, 'index']);
        Route::get('transfer', [StockTransferController::class, 'index']);
    });
});

require __DIR__.'/inventory.php';
require __DIR__.'/categories.php';
require __DIR__.'/shifts.php';
