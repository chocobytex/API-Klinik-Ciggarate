<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\StockTransfer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'outlet_id' => 'nullable|integer|exists:outlets,id',
        ]);

        $user = $request->user();
        $activeOutlet = null;

        if ($request->filled('outlet_id')) {
            $activeOutlet = Outlet::whereKey($request->integer('outlet_id'))
                ->where('is_active', true)
                ->first(['id', 'code', 'name']);
        } else {
            $activeOutlet = $user->outlets()
                ->where('outlets.is_active', true)
                ->wherePivot('is_default', true)
                ->first(['outlets.id', 'outlets.code', 'outlets.name']);
        }

        $activeOutletId = $activeOutlet?->id;

        $lowStockCount = DB::table('outlet_stocks as os')
            ->join('products as p', 'p.id', '=', 'os.product_id')
            ->leftJoin('outlet_settings as s', 's.outlet_id', '=', 'os.outlet_id')
            ->whereNull('p.deleted_at')
            ->where('p.is_active', true)
            ->when($activeOutletId, fn ($q) => $q->where('os.outlet_id', $activeOutletId))
            ->whereRaw('os.stock_qty <= coalesce(os.low_stock_threshold, s.low_stock_threshold, 5)')
            ->count();

        $inTransitCount = StockTransfer::where('status', 'in_transit')
            ->when($activeOutletId, fn ($q) => $q->where(fn ($w) => $w
                ->where('from_outlet_id', $activeOutletId)
                ->orWhere('to_outlet_id', $activeOutletId)))
            ->count();

        $txTodayQuery = DB::table('transactions')
            ->whereNull('deleted_at')
            ->where('status', 'completed')
            ->whereDate('sold_at', today())
            ->when($activeOutletId, fn ($q) => $q->where('outlet_id', $activeOutletId));

        $salesToday = (int) (clone $txTodayQuery)->sum('grand_total');
        $ordersToday = (int) (clone $txTodayQuery)->count();

        return response()->json([
            'message' => $activeOutlet ? "Data home {$activeOutlet->name}" : 'Data dashboard',
            'data' => [
                'active_outlet' => $activeOutlet ? [
                    'id' => $activeOutlet->id,
                    'code' => $activeOutlet->code,
                    'name' => $activeOutlet->name,
                ] : null,
                'outlets_count' => Outlet::where('is_active', true)->count(),
                'categories_count' => Category::where('is_active', true)->count(),
                'products_count' => Product::where('is_active', true)->count(),
                'low_stock_count' => $lowStockCount,
                'in_transit_transfers_count' => $inTransitCount,
                'sales_today' => $salesToday,
                'orders_today' => $ordersToday,
            ],
        ]);
    }
}
