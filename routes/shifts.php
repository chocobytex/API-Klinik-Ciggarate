<?php

use App\Http\Controllers\Api\ShiftController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('shifts', [ShiftController::class, 'index']);
    Route::get('shifts/current', [ShiftController::class, 'current']);
    Route::post('shifts/open', [ShiftController::class, 'open']);
    Route::get('shifts/{shift}', [ShiftController::class, 'show'])->whereNumber('shift');
    Route::post('shifts/{shift}/close', [ShiftController::class, 'close'])->whereNumber('shift');
});
