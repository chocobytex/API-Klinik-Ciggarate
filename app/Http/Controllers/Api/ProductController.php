<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\OutletStock;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    private const SORT = [
        'name' => 'name',
        'created_at' => 'created_at',
        'updated_at' => 'updated_at',
    ];

    public function index(Request $request)
    {
        $limit = min(max($request->integer('limit', 50), 1), 200);

        $paginator = $this->filtered($request)
            ->with(['category', 'variants', 'outletStocks.outlet'])
            ->paginate($limit)
            ->withQueryString();

        return ProductResource::collection($paginator)
            ->additional([
                'summary' => [
                    'all' => Product::count(),
                    'active' => Product::where('is_active', true)->count(),
                    'inactive' => Product::where('is_active', false)->count(),
                ],
            ]);
    }

    public function show(Product $product)
    {
        return new ProductResource($product->load(['category', 'variants', 'outletStocks.outlet']));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:180'],
            'sku_prefix' => ['nullable', 'string', 'max:50'],
            'base_unit' => ['sometimes', 'required', 'string', 'max:20'],
            'description' => ['nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
            'variants' => ['required', 'array', 'min:1'],
            'variants.*.name' => ['required', 'string', 'max:100'],
            'variants.*.sku' => ['required', 'string', 'max:80', 'distinct', 'unique:product_variants,sku'],
            'variants.*.barcode' => ['nullable', 'string', 'max:80', 'distinct', 'unique:product_variants,barcode'],
            'variants.*.unit_name' => ['sometimes', 'required', 'string', 'max:20'],
            'variants.*.qty_multiplier' => ['sometimes', 'required', 'integer', 'min:1'],
            'variants.*.cost_price' => ['sometimes', 'integer', 'min:0'],
            'variants.*.base_price' => ['required', 'integer', 'min:0'],
            'variants.*.is_default' => ['sometimes', 'boolean'],
            'variants.*.is_active' => ['sometimes', 'boolean'],
            'outlet_stocks' => ['sometimes', 'array'],
            'outlet_stocks.*.outlet_id' => ['required', 'integer', 'distinct', 'exists:outlets,id'],
            'outlet_stocks.*.stock_qty' => ['required', 'integer', 'min:0'],
            'outlet_stocks.*.low_stock_threshold' => ['nullable', 'integer', 'min:0'],
        ]);

        $product = DB::transaction(function () use ($data, $request) {
            $product = Product::create([
                'category_id' => $data['category_id'],
                'name' => $data['name'],
                'sku_prefix' => $data['sku_prefix'] ?? null,
                'base_unit' => $data['base_unit'] ?? 'bks',
                'description' => $data['description'] ?? null,
                'is_active' => $data['is_active'] ?? true,
            ]);

            $hasDefault = collect($data['variants'])->contains(fn ($v) => ! empty($v['is_default']));

            foreach ($data['variants'] as $index => $variantData) {
                $product->variants()->create([
                    'name' => $variantData['name'],
                    'sku' => $variantData['sku'],
                    'barcode' => $variantData['barcode'] ?? null,
                    'unit_name' => $variantData['unit_name'] ?? $product->base_unit,
                    'qty_multiplier' => $variantData['qty_multiplier'] ?? 1,
                    'cost_price' => $variantData['cost_price'] ?? 0,
                    'base_price' => $variantData['base_price'],
                    'is_default' => $hasDefault ? (bool) ($variantData['is_default'] ?? false) : $index === 0,
                    'is_active' => $variantData['is_active'] ?? true,
                ]);
            }

            foreach ($data['outlet_stocks'] ?? [] as $stockData) {
                OutletStock::create([
                    'outlet_id' => $stockData['outlet_id'],
                    'product_id' => $product->id,
                    'stock_qty' => $stockData['stock_qty'],
                    'low_stock_threshold' => $stockData['low_stock_threshold'] ?? null,
                    'updated_at' => now(),
                ]);

                if ($stockData['stock_qty'] > 0) {
                    StockMovement::create([
                        'outlet_id' => $stockData['outlet_id'],
                        'product_id' => $product->id,
                        'user_id' => $request->user()->id,
                        'type' => 'import',
                        'qty_delta' => $stockData['stock_qty'],
                        'stock_before' => 0,
                        'stock_after' => $stockData['stock_qty'],
                        'reference_type' => Product::class,
                        'reference_id' => $product->id,
                        'note' => 'Stok awal produk',
                        'created_at' => now(),
                    ]);
                }
            }

            return $product;
        });

        return (new ProductResource($product->load(['category', 'variants', 'outletStocks.outlet'])))
            ->response()
            ->setStatusCode(201);
    }

    public function update(Request $request, Product $product)
    {
        $data = $request->validate([
            'category_id' => ['sometimes', 'required', 'integer', 'exists:categories,id'],
            'name' => ['sometimes', 'required', 'string', 'max:180'],
            'sku_prefix' => ['nullable', 'string', 'max:50'],
            'base_unit' => ['sometimes', 'required', 'string', 'max:20'],
            'description' => ['nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
            'variants' => ['sometimes', 'array', 'min:1'],
            'variants.*.id' => ['sometimes', 'integer', Rule::exists('product_variants', 'id')->where('product_id', $product->id)],
            'variants.*.name' => ['required', 'string', 'max:100'],
            'variants.*.sku' => ['required', 'string', 'max:80', 'distinct'],
            'variants.*.barcode' => ['nullable', 'string', 'max:80', 'distinct'],
            'variants.*.unit_name' => ['sometimes', 'required', 'string', 'max:20'],
            'variants.*.qty_multiplier' => ['sometimes', 'required', 'integer', 'min:1'],
            'variants.*.cost_price' => ['sometimes', 'integer', 'min:0'],
            'variants.*.base_price' => ['required', 'integer', 'min:0'],
            'variants.*.is_default' => ['sometimes', 'boolean'],
            'variants.*.is_active' => ['sometimes', 'boolean'],
            'outlet_stocks' => ['sometimes', 'array'],
            'outlet_stocks.*.outlet_id' => ['required', 'integer', 'distinct', 'exists:outlets,id'],
            'outlet_stocks.*.stock_qty' => ['required', 'integer', 'min:0'],
            'outlet_stocks.*.low_stock_threshold' => ['nullable', 'integer', 'min:0'],
        ]);

        if (! empty($data['variants'])) {
            foreach ($data['variants'] as $index => $variantData) {
                $variantId = $variantData['id'] ?? null;
                $skuRules = ['required', 'string', 'max:80', Rule::unique('product_variants', 'sku')->ignore($variantId)];
                $barcodeRules = ['nullable', 'string', 'max:80', Rule::unique('product_variants', 'barcode')->ignore($variantId)];

                validator($variantData, [
                    'sku' => $skuRules,
                    'barcode' => $barcodeRules,
                ])->validate();
            }
        }

        DB::transaction(function () use ($data, $product, $request) {
            $productFields = collect($data)->only([
                'category_id',
                'name',
                'sku_prefix',
                'base_unit',
                'description',
                'is_active',
            ])->all();

            if ($productFields) {
                $product->update($productFields);
            }

            if (! empty($data['variants'])) {
                foreach ($data['variants'] as $variantData) {
                    $variantId = $variantData['id'] ?? null;
                    $payload = [
                        'name' => $variantData['name'],
                        'sku' => $variantData['sku'],
                        'barcode' => $variantData['barcode'] ?? null,
                        'unit_name' => $variantData['unit_name'] ?? $product->base_unit,
                        'qty_multiplier' => $variantData['qty_multiplier'] ?? 1,
                        'cost_price' => $variantData['cost_price'] ?? 0,
                        'base_price' => $variantData['base_price'],
                        'is_default' => (bool) ($variantData['is_default'] ?? false),
                        'is_active' => $variantData['is_active'] ?? true,
                    ];

                    if ($variantId) {
                        $product->variants()->whereKey($variantId)->update($payload);
                    } else {
                        $product->variants()->create($payload);
                    }
                }
            }

            foreach ($data['outlet_stocks'] ?? [] as $stockData) {
                $stock = OutletStock::lockForUpdate()
                    ->where('outlet_id', $stockData['outlet_id'])
                    ->where('product_id', $product->id)
                    ->first();

                $before = $stock?->stock_qty ?? 0;
                $after = (int) $stockData['stock_qty'];

                OutletStock::updateOrCreate(
                    ['outlet_id' => $stockData['outlet_id'], 'product_id' => $product->id],
                    [
                        'stock_qty' => $after,
                        'low_stock_threshold' => $stockData['low_stock_threshold'] ?? $stock?->low_stock_threshold,
                        'updated_at' => now(),
                    ]
                );

                if ($before !== $after) {
                    StockMovement::create([
                        'outlet_id' => $stockData['outlet_id'],
                        'product_id' => $product->id,
                        'user_id' => $request->user()->id,
                        'type' => 'opname',
                        'qty_delta' => $after - $before,
                        'stock_before' => $before,
                        'stock_after' => $after,
                        'reference_type' => Product::class,
                        'reference_id' => $product->id,
                        'note' => 'Pembaruan stok via edit produk',
                        'created_at' => now(),
                    ]);
                }
            }
        });

        return new ProductResource($product->refresh()->load(['category', 'variants', 'outletStocks.outlet']));
    }

    public function destroy(Product $product)
    {
        DB::transaction(function () use ($product) {
            $product->variants()->delete();
            $product->delete();
        });

        return response()->noContent();
    }

    public function export(Request $request)
    {
        $query = $this->filtered($request)->with(['category', 'variants', 'outletStocks']);

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            $columns = [
                'name', 'category', 'sku_prefix', 'base_unit', 'variant_name', 'sku', 'barcode',
                'unit_name', 'qty_multiplier', 'base_price', 'total_stock', 'is_active',
            ];
            fputcsv($out, $columns, ',', '"', '');

            $safe = fn ($val) => preg_match('/^[=+\-@]/', (string) $val) ? "'".$val : (string) $val;

            foreach ($query->lazy() as $product) {
                $totalStock = (int) $product->outletStocks->sum('stock_qty');

                foreach ($product->variants as $variant) {
                    fputcsv($out, array_map($safe, [
                        $product->name,
                        $product->category?->name ?? '',
                        $product->sku_prefix ?? '',
                        $product->base_unit,
                        $variant->name,
                        $variant->sku,
                        $variant->barcode ?? '',
                        $variant->unit_name,
                        $variant->qty_multiplier,
                        $variant->base_price,
                        $totalStock,
                        $product->is_active ? 'true' : 'false',
                    ]), ',', '"', '');
                }
            }

            fclose($out);
        }, 'products.csv', ['Content-Type' => 'text/csv']);
    }

    private function filtered(Request $request): Builder
    {
        $sort = self::SORT[$request->string('sort')->value()] ?? 'id';
        $order = $request->query('order') === 'desc' ? 'desc' : 'asc';

        return Product::query()
            ->when($request->has('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->when($request->query('status') === 'aktif', fn ($q) => $q->where('is_active', true))
            ->when($request->query('status') === 'nonaktif', fn ($q) => $q->where('is_active', false))
            ->when($request->query('category_id'), fn ($q, $id) => $q->where('category_id', $id))
            ->when($request->query('search'), fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$s}%")
                ->orWhere('sku_prefix', 'like', "%{$s}%")
                ->orWhereHas('variants', fn ($v) => $v
                    ->where('sku', 'like', "%{$s}%")
                    ->orWhere('barcode', 'like', "%{$s}%"))))
            ->orderBy($sort, $order);
    }
}
