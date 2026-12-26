<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\StockTransferResource;
use App\Models\OutletStock;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockTransferController extends Controller
{
    public function index(Request $request)
    {
        $limit = min(max($request->integer('limit', 50), 1), 200);

        $paginator = StockTransfer::query()
            ->with(['fromOutlet', 'toOutlet', 'creator', 'receiver'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->filled('from_outlet_id'), fn ($q) => $q->where('from_outlet_id', $request->integer('from_outlet_id')))
            ->when($request->filled('to_outlet_id'), fn ($q) => $q->where('to_outlet_id', $request->integer('to_outlet_id')))
            ->when($request->query('search'), fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('transfer_no', 'like', "%{$s}%")
                ->orWhere('note', 'like', "%{$s}%")))
            ->orderByDesc('id')
            ->paginate($limit)
            ->withQueryString();

        return StockTransferResource::collection($paginator)
            ->additional([
                'summary' => [
                    'all' => StockTransfer::count(),
                    'draft' => StockTransfer::where('status', 'draft')->count(),
                    'in_transit' => StockTransfer::where('status', 'in_transit')->count(),
                    'completed' => StockTransfer::where('status', 'completed')->count(),
                    'cancelled' => StockTransfer::where('status', 'cancelled')->count(),
                ],
            ]);
    }

    public function show(StockTransfer $stockTransfer)
    {
        return $this->detail($stockTransfer);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'from_outlet_id' => ['required', 'integer', 'exists:outlets,id'],
            'to_outlet_id' => ['required', 'integer', 'exists:outlets,id', 'different:from_outlet_id'],
            'note' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.product_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:1000000'],
        ]);

        $transfer = DB::transaction(function () use ($data, $request) {
            $date = now()->format('Ymd');
            $prefix = "TRF-{$date}-";
            $lastNo = StockTransfer::where('transfer_no', 'like', "{$prefix}%")
                ->orderByDesc('transfer_no')
                ->value('transfer_no');
            $seq = $lastNo ? ((int) substr($lastNo, -3)) + 1 : 1;
            $transferNo = $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);

            $transfer = StockTransfer::create([
                'transfer_no' => $transferNo,
                'from_outlet_id' => $data['from_outlet_id'],
                'to_outlet_id' => $data['to_outlet_id'],
                'status' => 'draft',
                'created_by' => $request->user()->id,
                'note' => $data['note'] ?? null,
            ]);

            $variantIds = array_filter(array_column($data['items'], 'product_variant_id'));
            $variants = ProductVariant::whereIn('id', $variantIds)->get()->keyBy('id');

            foreach ($data['items'] as $item) {
                $variantId = $item['product_variant_id'] ?? null;
                $multiplier = 1;

                if ($variantId) {
                    $variant = $variants->get($variantId);
                    if (! $variant || (int) $variant->product_id !== (int) $item['product_id']) {
                        $this->fail("Varian {$variantId} tidak sesuai dengan produk {$item['product_id']}.");
                    }
                    $multiplier = max(1, (int) $variant->qty_multiplier);
                }

                $transfer->items()->create([
                    'product_id' => $item['product_id'],
                    'product_variant_id' => $variantId,
                    'qty' => $item['qty'],
                    'qty_base_units' => $item['qty'] * $multiplier,
                ]);
            }

            return $transfer;
        });

        return $this->detail($transfer)->response()->setStatusCode(201);
    }

    public function send(Request $request, StockTransfer $stockTransfer)
    {
        DB::transaction(function () use ($stockTransfer, $request) {
            $transfer = StockTransfer::lockForUpdate()->with('items.product')->findOrFail($stockTransfer->id);

            if ($transfer->status !== 'draft') {
                $this->fail("Transfer berstatus {$transfer->status} tidak dapat dikirim.");
            }

            foreach ($transfer->items as $item) {
                $stock = OutletStock::lockForUpdate()
                    ->where('outlet_id', $transfer->from_outlet_id)
                    ->where('product_id', $item->product_id)
                    ->first();

                $before = $stock?->stock_qty ?? 0;
                $after = $before - $item->qty_base_units;

                if ($after < 0) {
                    $name = $item->product?->name ?? "ID {$item->product_id}";
                    $this->fail("Stok {$name} di outlet asal tidak cukup (tersedia: {$before}, dibutuhkan: {$item->qty_base_units}).");
                }

                $stock->update(['stock_qty' => $after, 'updated_at' => now()]);

                StockMovement::create([
                    'outlet_id' => $transfer->from_outlet_id,
                    'product_id' => $item->product_id,
                    'user_id' => $request->user()->id,
                    'type' => 'transfer_out',
                    'qty_delta' => -$item->qty_base_units,
                    'stock_before' => $before,
                    'stock_after' => $after,
                    'reference_type' => StockTransfer::class,
                    'reference_id' => $transfer->id,
                    'note' => "Kirim transfer {$transfer->transfer_no}",
                    'created_at' => now(),
                ]);
            }

            $transfer->update([
                'status' => 'in_transit',
                'sent_at' => now(),
            ]);
        });

        return $this->detail($stockTransfer->refresh());
    }

    public function receive(Request $request, StockTransfer $stockTransfer)
    {
        DB::transaction(function () use ($stockTransfer, $request) {
            $transfer = StockTransfer::lockForUpdate()->with('items')->findOrFail($stockTransfer->id);

            if ($transfer->status !== 'in_transit') {
                $this->fail("Transfer berstatus {$transfer->status} tidak dapat diterima.");
            }

            foreach ($transfer->items as $item) {
                $stock = OutletStock::lockForUpdate()
                    ->where('outlet_id', $transfer->to_outlet_id)
                    ->where('product_id', $item->product_id)
                    ->first();

                $before = $stock?->stock_qty ?? 0;
                $after = $before + $item->qty_base_units;

                OutletStock::updateOrCreate(
                    ['outlet_id' => $transfer->to_outlet_id, 'product_id' => $item->product_id],
                    ['stock_qty' => $after, 'updated_at' => now()]
                );

                StockMovement::create([
                    'outlet_id' => $transfer->to_outlet_id,
                    'product_id' => $item->product_id,
                    'user_id' => $request->user()->id,
                    'type' => 'transfer_in',
                    'qty_delta' => $item->qty_base_units,
                    'stock_before' => $before,
                    'stock_after' => $after,
                    'reference_type' => StockTransfer::class,
                    'reference_id' => $transfer->id,
                    'note' => "Terima transfer {$transfer->transfer_no}",
                    'created_at' => now(),
                ]);
            }

            $transfer->update([
                'status' => 'completed',
                'received_by' => $request->user()->id,
                'received_at' => now(),
            ]);
        });

        return $this->detail($stockTransfer->refresh());
    }

    public function cancel(Request $request, StockTransfer $stockTransfer)
    {
        DB::transaction(function () use ($stockTransfer, $request) {
            $transfer = StockTransfer::lockForUpdate()->with('items')->findOrFail($stockTransfer->id);

            if (! in_array($transfer->status, ['draft', 'in_transit'], true)) {
                $this->fail("Transfer berstatus {$transfer->status} tidak dapat dibatalkan.");
            }

            if ($transfer->status === 'in_transit') {
                foreach ($transfer->items as $item) {
                    $stock = OutletStock::lockForUpdate()
                        ->where('outlet_id', $transfer->from_outlet_id)
                        ->where('product_id', $item->product_id)
                        ->first();

                    $before = $stock?->stock_qty ?? 0;
                    $after = $before + $item->qty_base_units;

                    OutletStock::updateOrCreate(
                        ['outlet_id' => $transfer->from_outlet_id, 'product_id' => $item->product_id],
                        ['stock_qty' => $after, 'updated_at' => now()]
                    );

                    StockMovement::create([
                        'outlet_id' => $transfer->from_outlet_id,
                        'product_id' => $item->product_id,
                        'user_id' => $request->user()->id,
                        'type' => 'adjustment_in',
                        'qty_delta' => $item->qty_base_units,
                        'stock_before' => $before,
                        'stock_after' => $after,
                        'reference_type' => StockTransfer::class,
                        'reference_id' => $transfer->id,
                        'note' => "Batal transfer {$transfer->transfer_no}",
                        'created_at' => now(),
                    ]);
                }
            }

            $transfer->update(['status' => 'cancelled']);
        });

        return $this->detail($stockTransfer->refresh());
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['stock_transfer' => $message]);
    }

    private function detail(StockTransfer $transfer): StockTransferResource
    {
        return new StockTransferResource(
            $transfer->load(['fromOutlet', 'toOutlet', 'creator', 'receiver', 'items.product', 'items.variant'])
        );
    }
}
