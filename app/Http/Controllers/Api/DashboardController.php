<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;

class DashboardController extends Controller
{
    public function index()
    {
        return response()->json([
            'message' => 'Data dashboard',
            'data'    => [
                'sales_today'   => 0,
                'orders_today'  => 0,
                'best_products' => [],
                'low_stock'     => [],
            ],
        ]);
    }
}
