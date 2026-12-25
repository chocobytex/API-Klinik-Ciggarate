<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TransferResource;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Transfer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransferController extends Controller
{
    private const BUKA = ['dibuka', 'sebagian'];

    public function index(Request $request)
    {
        $limit = min(max($request->integer('limit', 50), 1), 200);

        $query = Transfer::query()
            ->withSum('items', 'quantity')
            ->withSum('items', 'received')
            ->when($request->query('tab') === 'buka', fn ($q) => $q->whereIn('status', self::BUKA))
            ->when($request->query('tab') === 'selesai', fn ($q) => $q->where('status', 'terkirim'))
            ->when($request->query('search'), fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('reference', 'like', '%'.ltrim($s, '#').'%')
                ->orWhere('tag', 'like', "%{$s}%")))
            ->when($request->query('type'), fn ($q, $v) => $q->where('type', $v))
            ->when($request->query('from'), fn ($q, $v) => $q->where('from_location', $v))
            ->when($request->query('to'), fn ($q, $v) => $q->where('to_location', $v))
            ->orderByDesc('id');

        return TransferResource::collection($query->paginate($limit)->withQueryString())
            ->additional(['jumlah' => [
                'semua' => Transfer::count(),
                'buka' => Transfer::whereIn('status', self::BUKA)->count(),
                'selesai' => Transfer::where('status', 'terkirim')->count(),
            ]]);
    }

    public function show(Transfer $transfer)
    {
        return $this->detail($transfer);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'from' => ['required', 'string', 'max:255'],
            'to' => ['required', 'string', 'max:255', 'different:from'],
            'expected_arrival' => ['required', 'date_format:Y-m-d'],
            'tag' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sku' => ['required', 'string', 'distinct', 'exists:products,code'],
            'items.*.jumlah' => ['required', 'integer', 'min:1', 'max:1000000'],
        ]);

        $dariToko = in_array($data['from'], Transfer::stores(), true);

        if (! $dariToko && ! in_array($data['to'], Transfer::stores(), true)) {
            throw ValidationException::withMessages(['to' => 'Salah satu lokasi harus toko.']);
        }

        $transfer = DB::transaction(function () use ($data, $dariToko) {
            $transfer = Transfer::create([
                'tag' => $data['tag'] ?? null,
                'type' => $dariToko ? 'keluar' : 'masuk',
                'from_location' => $data['from'],
                'to_location' => $data['to'],
                'expected_arrival' => $data['expected_arrival'],
                'status' => 'dibuka',
            ]);
            // lanjut dari nomor terakhir di iSeller (T-018215)
            $transfer->update(['reference' => 'T-'.str_pad(18215 + $transfer->id, 6, '0', STR_PAD_LEFT)]);

            $produk = Product::whereIn('code', array_column($data['items'], 'sku'))->pluck('id', 'code');

            foreach ($data['items'] as $item) {
                $transfer->items()->create(['product_id' => $produk[$item['sku']], 'quantity' => $item['jumlah']]);
            }

            return $transfer;
        });

        return $this->detail($transfer)->response()->setStatusCode(201);
    }

    // Tanpa body = terima semua sisa. Sebagian: {"items":[{"item_id":1,"jumlah":5}]}
    public function receive(Request $request, Transfer $transfer)
    {
        $data = $request->validate([
            'items' => ['sometimes', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'integer', 'distinct'],
            'items.*.jumlah' => ['required', 'integer', 'min:1'],
        ]);

        DB::transaction(function () use ($transfer, $data) {
            // dikunci supaya dua request bersamaan tidak menerima dua kali
            $transfer = Transfer::lockForUpdate()->findOrFail($transfer->id);

            if (! in_array($transfer->status, self::BUKA, true)) {
                $this->gagal("Transfer sudah {$transfer->status}.");
            }

            $items = $transfer->items()->get()->keyBy('id');
            $terima = isset($data['items'])
                ? array_column($data['items'], 'jumlah', 'item_id')
                : $items->mapWithKeys(fn ($i) => [$i->id => $i->quantity - $i->received])->filter()->all();

            foreach ($terima as $id => $jumlah) {
                $item = $items->get($id);

                if (! $item || $jumlah > $item->quantity - $item->received) {
                    $this->gagal("Item $id tidak ada atau jumlahnya melebihi sisa.");
                }

                Product::lockForUpdate()->findOrFail($item->product_id);
                $this->ubahStok($item->product_id, $transfer->from_location, -$jumlah);
                $this->ubahStok($item->product_id, $transfer->to_location, $jumlah);
                Product::whereKey($item->product_id)->update([
                    'stock' => ProductStock::where('product_id', $item->product_id)->sum('quantity'),
                    'updated_at' => now(),
                ]);

                $item->increment('received', $jumlah);
            }

            $sisa = $transfer->items()->whereColumn('received', '<', 'quantity')->exists();
            $transfer->update(['status' => $sisa ? 'sebagian' : 'terkirim']);
        });

        return $this->detail($transfer->refresh());
    }

    public function cancel(Transfer $transfer)
    {
        DB::transaction(function () use ($transfer) {
            $transfer = Transfer::lockForUpdate()->findOrFail($transfer->id);

            if ($transfer->status !== 'dibuka') {
                $this->gagal('Hanya transfer yang belum diterima yang bisa dibatalkan.');
            }

            $transfer->update(['status' => 'dibatalkan']);
        });

        return $this->detail($transfer->refresh());
    }

    // Lokasi di luar toko (KANTOR, WAFA, dll.) tidak punya stok
    private function ubahStok(int $productId, string $lokasi, int $selisih): void
    {
        if (! in_array($lokasi, Transfer::stores(), true)) {
            return;
        }

        $stok = ProductStock::firstOrCreate(
            ['product_id' => $productId, 'outlet' => $lokasi],
            ['quantity' => 0]
        );

        if ($selisih < 0 && $stok->quantity + $selisih < 0) {
            $nama = Product::find($productId)?->name;
            $this->gagal("Stok $nama di $lokasi tidak cukup.");
        }

        $stok->increment('quantity', $selisih);
    }

    private function gagal(string $pesan): never
    {
        throw ValidationException::withMessages(['transfer' => $pesan]);
    }

    private function detail(Transfer $transfer): TransferResource
    {
        return new TransferResource($transfer
            ->loadSum('items', 'quantity')
            ->loadSum('items', 'received')
            ->load('items.product'));
    }
}
