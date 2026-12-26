<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Outlet;
use App\Models\OutletStock;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InventoryController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'tab' => 'nullable|in:all,low_stock,semua,sedikit',
            'search' => 'nullable|string',
            'outlet_id' => 'nullable|integer|exists:outlets,id',
            'category_id' => 'nullable|integer|exists:categories,id',
            'page' => 'nullable|integer|min:1',
            'limit' => 'nullable|integer|min:1|max:200',
        ]);

        $limit = $request->integer('limit', 50);
        $page = $request->integer('page', 1);
        $isLowTab = in_array($request->query('tab'), ['low_stock', 'sedikit'], true);

        $outlets = Outlet::query()
            ->with('setting')
            ->where('is_active', true)
            ->when($request->filled('outlet_id'), fn ($q) => $q->where('id', $request->integer('outlet_id')))
            ->orderBy('id')
            ->get();

        $baseQuery = Product::query()
            ->where('is_active', true)
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->integer('category_id')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $s = $request->query('search');
                $q->where(fn ($w) => $w
                    ->where('name', 'like', "%{$s}%")
                    ->orWhere('sku_prefix', 'like', "%{$s}%")
                    ->orWhereHas('variants', fn ($v) => $v
                        ->where('sku', 'like', "%{$s}%")
                        ->orWhere('barcode', 'like', "%{$s}%")));
            });

        $outletIds = $outlets->pluck('id')->all();

        $lowStockQuery = (clone $baseQuery)->where(function ($q) use ($outletIds) {
            if (! $outletIds) {
                $q->whereRaw('1 = 0');

                return;
            }

            $q->whereHas('outletStocks', function ($sq) use ($outletIds) {
                $sq->whereIn('outlet_id', $outletIds)
                    ->whereRaw('outlet_stocks.stock_qty <= coalesce(outlet_stocks.low_stock_threshold, (select low_stock_threshold from outlet_settings where outlet_settings.outlet_id = outlet_stocks.outlet_id), 5)');
            });
        });

        $activeQuery = $isLowTab ? $lowStockQuery : $baseQuery;
        $total = (clone $activeQuery)->count();

        $products = $activeQuery
            ->with(['category', 'defaultVariant', 'outletStocks'])
            ->orderBy('name')
            ->orderBy('id')
            ->forPage($page, $limit)
            ->get();

        $productIds = $products->pluck('id');

        $incomingRows = DB::table('stock_transfer_items as sti')
            ->join('stock_transfers as st', 'st.id', '=', 'sti.stock_transfer_id')
            ->where('st.status', 'in_transit')
            ->whereIn('sti.product_id', $productIds)
            ->whereIn('st.to_outlet_id', $outletIds)
            ->select('sti.product_id', 'st.to_outlet_id', DB::raw('sum(sti.qty_base_units) as incoming_qty'))
            ->groupBy('sti.product_id', 'st.to_outlet_id')
            ->get();

        $incoming = [];
        foreach ($incomingRows as $row) {
            $incoming[$row->product_id][$row->to_outlet_id] = (int) $row->incoming_qty;
        }

        $data = $products->map(function (Product $product) use ($outlets, $incoming) {
            $stocksByOutlet = $product->outletStocks->keyBy('outlet_id');

            return [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'category' => $product->category?->name,
                'default_sku' => $product->defaultVariant?->sku,
                'base_unit' => $product->base_unit,
                'outlets' => $outlets->map(function (Outlet $outlet) use ($stocksByOutlet, $product, $incoming) {
                    $stock = $stocksByOutlet->get($outlet->id);
                    $qty = (int) ($stock?->stock_qty ?? 0);
                    $threshold = (int) ($stock?->low_stock_threshold ?? $outlet->setting?->low_stock_threshold ?? 5);

                    return [
                        'outlet_id' => $outlet->id,
                        'outlet_code' => $outlet->code,
                        'outlet_name' => $outlet->name,
                        'stock_qty' => $qty,
                        'incoming_qty' => $incoming[$product->id][$outlet->id] ?? 0,
                        'low_stock_threshold' => $threshold,
                        'is_low_stock' => $qty <= $threshold,
                    ];
                })->values(),
            ];
        });

        return response()->json([
            'tabs' => [
                'all' => (clone $baseQuery)->count(),
                'low_stock' => (clone $lowStockQuery)->count(),
            ],
            'page' => $page,
            'per_page' => $limit,
            'total' => $total,
            'data' => $data,
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.outlet_id' => 'required|integer|exists:outlets,id',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.stock_qty' => 'required|integer|min:0',
            'items.*.low_stock_threshold' => 'nullable|integer|min:0',
            'items.*.note' => 'nullable|string|max:255',
        ]);

        $movements = DB::transaction(function () use ($data, $request) {
            $created = [];

            foreach ($data['items'] as $item) {
                $stock = OutletStock::lockForUpdate()
                    ->where('outlet_id', $item['outlet_id'])
                    ->where('product_id', $item['product_id'])
                    ->first();

                $before = $stock?->stock_qty ?? 0;
                $after = (int) $item['stock_qty'];

                OutletStock::updateOrCreate(
                    [
                        'outlet_id' => $item['outlet_id'],
                        'product_id' => $item['product_id'],
                    ],
                    [
                        'stock_qty' => $after,
                        'low_stock_threshold' => array_key_exists('low_stock_threshold', $item)
                            ? $item['low_stock_threshold']
                            : $stock?->low_stock_threshold,
                        'updated_at' => now(),
                    ]
                );

                if ($before !== $after) {
                    $created[] = StockMovement::create([
                        'outlet_id' => $item['outlet_id'],
                        'product_id' => $item['product_id'],
                        'user_id' => $request->user()->id,
                        'type' => 'opname',
                        'qty_delta' => $after - $before,
                        'stock_before' => $before,
                        'stock_after' => $after,
                        'reference_type' => OutletStock::class,
                        'reference_id' => $item['product_id'],
                        'note' => $item['note'] ?? 'Stok opname',
                        'created_at' => now(),
                    ]);
                }
            }

            return $created;
        });

        return response()->json([
            'message' => 'Stok berhasil disimpan',
            'movements_recorded' => count($movements),
        ]);
    }

    public function movements(Request $request)
    {
        $request->validate([
            'outlet_id' => 'nullable|integer|exists:outlets,id',
            'product_id' => 'nullable|integer|exists:products,id',
            'type' => 'nullable|string|max:25',
            'limit' => 'nullable|integer|min:1|max:200',
        ]);

        $limit = $request->integer('limit', 50);

        $paginator = StockMovement::query()
            ->with(['outlet:id,code,name', 'product:id,name,base_unit', 'user:id,name,role'])
            ->when($request->filled('outlet_id'), fn ($q) => $q->where('outlet_id', $request->integer('outlet_id')))
            ->when($request->filled('product_id'), fn ($q) => $q->where('product_id', $request->integer('product_id')))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->query('type')))
            ->orderByDesc('id')
            ->paginate($limit)
            ->withQueryString();

        return response()->json($paginator);
    }
}
