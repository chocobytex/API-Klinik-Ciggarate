<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InventoryController extends Controller
{
    private const OUTLETS = ['Store Dawe', 'Store Kaligelis', 'Store Peganjaran', 'Store Sarpon'];
    private const PER_PAGE = 50;

    public function index(Request $request)
    {
        $request->validate([
            'tab' => 'nullable|in:semua,sedikit',
            'search' => 'nullable|string',
            'outlet' => 'nullable|in:' . implode(',', self::OUTLETS),
            'page' => 'nullable|integer|min:1',
        ]);

        $outlets = $request->outlet ? [$request->outlet] : self::OUTLETS;

        $semua = DB::table('products')->where('is_active', 1)->where('track_inventory', 1);

        // Stok sedikit: ada outlet dengan stok <= alert_at (kosong = 0)
        $marks = implode(',', array_fill(0, count($outlets), '?'));
        $sedikit = (clone $semua)->whereRaw(
            "(select count(*) from product_stocks s where s.product_id = products.id
              and s.outlet in ($marks) and s.quantity > coalesce(products.alert_at, 0)) < ?",
            [...$outlets, count($outlets)]
        );

        $query = clone ($request->tab === 'sedikit' ? $sedikit : $semua);

        if ($request->filled('search')) {
            $like = '%' . $request->search . '%';
            $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('code', 'like', $like));
        }

        $page = (int) $request->input('page', 1);
        $total = (clone $query)->count();
        $products = $query->orderBy('name')->orderBy('id')->forPage($page, self::PER_PAGE)
            ->get(['id', 'name', 'code', 'unit']);
        $ids = $products->pluck('id');

        $stok = DB::table('product_stocks')->whereIn('product_id', $ids)->get()
            ->groupBy('product_id')->map(fn ($rows) => $rows->pluck('quantity', 'outlet'));

        // Incoming: sisa barang dari transfer yang masih dibuka
        $incoming = [];
        $rows = DB::table('transfer_items as i')
            ->join('transfers as t', 't.id', '=', 'i.transfer_id')
            ->where('t.status', 'dibuka')
            ->whereIn('i.product_id', $ids)
            ->get(['i.product_id', 't.to_location', 'i.quantity', 'i.received']);

        foreach ($rows as $r) {
            $incoming[$r->product_id][$r->to_location] =
                ($incoming[$r->product_id][$r->to_location] ?? 0) + $r->quantity - $r->received;
        }

        return response()->json([
            'tabs' => ['semua' => $semua->count(), 'sedikit' => $sedikit->count()],
            'page' => $page,
            'per_page' => self::PER_PAGE,
            'total' => $total,
            'data' => $products->map(fn ($p) => [
                'id' => $p->id,
                'product' => $p->name,
                'sku' => $p->code,
                'unit' => $p->unit,
                'soldout_strategy' => 'Berhenti menjual',
                'outlets' => collect($outlets)->map(fn ($o) => [
                    'outlet' => $o,
                    'incoming' => $incoming[$p->id][$o] ?? null,
                    'quantity' => (float) ($stok[$p->id][$o] ?? 0),
                ]),
            ]),
        ]);
    }

    public function update(Request $request)
    {
        abort_unless($request->user()?->role === 'admin', 403, 'Khusus admin');

        $data = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|exists:products,id',
            'items.*.outlet' => 'required|in:' . implode(',', self::OUTLETS),
            'items.*.quantity' => 'required|numeric|min:0',
        ]);

        DB::transaction(function () use ($data) {
            foreach ($data['items'] as $item) {
                DB::table('product_stocks')->updateOrInsert(
                    ['product_id' => $item['id'], 'outlet' => $item['outlet']],
                    ['quantity' => $item['quantity']]
                );

                // samakan total stok produk dengan jumlah semua outlet
                $total = DB::table('product_stocks')->where('product_id', $item['id'])->sum('quantity');
                DB::table('products')->where('id', $item['id'])
                    ->update(['stock' => $total, 'updated_at' => now()]);
            }
        });

        return response()->json(['message' => 'Stok berhasil disimpan']);
    }
}
