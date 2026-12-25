<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Models\ProductComponent;
use App\Models\ProductStock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    private const SORT = [
        'nama' => 'name', 'stok' => 'stock', 'harga' => 'price', 'tipe' => 'type', 'vendor' => 'vendor',
        'tanggal_dibuat' => 'created_at', 'tanggal_diperbarui' => 'updated_at',
    ];

    public function index(Request $request)
    {
        $limit = min(max($request->integer('limit', 50), 1), 200);

        return ProductResource::collection($this->filtered($request)->paginate($limit)->withQueryString())
            ->additional(['jumlah' => [
                'semua' => Product::count(),
                'aktif' => Product::where('is_active', true)->count(),
                'nonaktif' => Product::where('is_active', false)->count(),
            ]]);
    }

    public function show(Product $product)
    {
        return new ProductResource($product->load('stocks', 'components.component'));
    }

    public function store(Request $request)
    {
        $product = DB::transaction(fn () => $this->simpan($request, new Product));

        return (new ProductResource($product))->response()->setStatusCode(201);
    }

    public function update(Request $request, Product $product)
    {
        DB::transaction(fn () => $this->simpan($request, $product));

        return new ProductResource($product);
    }

    public function destroy(Product $product)
    {
        DB::transaction(function () use ($product) {
            ProductStock::where('product_id', $product->id)->delete();
            ProductComponent::where('product_id', $product->id)
                ->orWhere('component_id', $product->id)->delete();
            $product->delete();
        });

        return response()->noContent();
    }

    // Stok diubah per toko; products.stock selalu jumlah dari semua toko
    private function simpan(Request $request, Product $product): Product
    {
        $data = $request->validate($this->rules($product->exists ? $product : null) + [
            'stok_outlet' => ['sometimes', 'array:Store Dawe,Store Kaligelis,Store Peganjaran,Store Sarpon'],
            'stok_outlet.*' => ['required', 'numeric'],
        ]);
        $outlet = $data['stok_outlet'] ?? [];
        unset($data['stok_outlet'], $data['stok']);

        $product->fill($this->kolom($data))->save();

        foreach ($outlet as $toko => $jumlah) {
            ProductStock::updateOrCreate(
                ['product_id' => $product->id, 'outlet' => $toko],
                ['quantity' => $jumlah]
            );
        }

        if ($outlet) {
            $product->update(['stock' => ProductStock::where('product_id', $product->id)->sum('quantity')]);
        }

        return $product->load('stocks', 'components.component');
    }

    // Impor CSV ekspor produk (form-data, field: file). SKU sama akan diperbarui.
    public function import(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:5120']]);
        set_time_limit(300);

        $csv = fopen($request->file('file')->getRealPath(), 'r');
        $header = fgetcsv($csv, null, ',', '"', '') ?: [];
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0] ?? '');

        if (array_diff(['SKU', 'Name', 'Price', 'CreatedAt', 'IsActive'], $header)) {
            throw ValidationException::withMessages(['file' => 'Kolom CSV tidak sesuai format ekspor produk.']);
        }

        $hasil = DB::transaction(function () use ($csv, $header) {
            $hasil = ['baru' => 0, 'diperbarui' => 0, 'tidak_berubah' => 0];
            $baris = 1;
            $stokToko = [];
            $komposisi = [];

            while (($kolom = fgetcsv($csv, null, ',', '"', '')) !== false) {
                $baris++;
                if (count($kolom) !== count($header)) {
                    throw ValidationException::withMessages(['file' => "Baris $baris: jumlah kolom tidak sesuai."]);
                }
                $row = array_combine($header, $kolom);

                $stok = 0;
                foreach ($row as $nama => $nilai) {
                    if (str_starts_with($nama, 'Inventory ')) {
                        $stok += (int) $nilai;
                    }
                }

                $data = [
                    'nama' => $row['Name'],
                    'sku' => $row['SKU'],
                    'harga' => $row['Price'],
                    'harga_beli' => ($row['BuyingPrice'] ?? '') !== '' ? $row['BuyingPrice'] : null,
                    'satuan' => ($row['UnitOfMeasurement'] ?? '') ?: 'pcs',
                    'tipe' => ($row['Type'] ?? '') ?: null,
                    'vendor' => ($row['Vendor'] ?? '') ?: null,
                    'aktif' => strcasecmp($row['IsActive'], 'True') === 0,
                    'stok' => $stok,
                ];

                // kolom code bisa berisi SKU atau Handle, cocokkan keduanya agar tidak dobel
                $product = Product::where('code', $row['SKU'])->first()
                    ?? Product::where('code', $row['Handle'] ?? '')->first()
                    ?? new Product;
                $data['sku'] = $product->code ?? $row['SKU'];
                $cek = Validator::make($data, $this->rules($product->exists ? $product : null));
                if ($cek->fails()) {
                    throw ValidationException::withMessages(['file' => "Baris $baris: ".$cek->errors()->first()]);
                }

                $product->fill($this->kolom($data) + [
                    'raw' => $row,
                    'track_inventory' => strcasecmp($row['TrackInventory'] ?? 'True', 'True') === 0,
                    'alert_at' => ($row['AlertAtStock'] ?? '') !== '' ? $row['AlertAtStock'] : null,
                    'collections' => ($row['Collections'] ?? '') ?: null,
                ]);
                if (! $product->exists) {
                    $dibuat = Carbon::parse($row['CreatedAt'])->setTimezone(config('app.timezone'));
                    $product->created_at = $dibuat;
                    $product->updated_at = $dibuat;
                    $hasil['baru']++;
                } else {
                    $hasil[$product->isDirty() ? 'diperbarui' : 'tidak_berubah']++;
                }
                $product->save();

                foreach ($row as $nama => $nilai) {
                    if (str_starts_with($nama, 'Inventory ')) {
                        $stokToko[$product->id][substr($nama, strlen('Inventory '))] = (float) $nilai;
                    }
                }
                $komposisi[$product->id] = $row['CompositeProducts'] ?? '';
            }

            $this->simpanRelasi($stokToko, $komposisi);

            return $hasil;
        });

        fclose($csv);

        return response()->json($hasil);
    }

    public function export(Request $request)
    {
        $query = $this->filtered($request);

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            $kolom = ['nama', 'sku', 'stok', 'satuan', 'harga', 'tipe', 'vendor', 'aktif', 'tanggal_dibuat', 'tanggal_diperbarui'];
            fputcsv($out, $kolom, ',', '"', '');

            foreach ($query->lazy() as $product) {
                $data = (new ProductResource($product))->resolve();
                fputcsv($out, array_map(function ($k) use ($data) {
                    $nilai = (string) $data[$k];
                    // cegah formula injection di Excel
                    return preg_match('/^[=+\-@]/', $nilai) ? "'".$nilai : $nilai;
                }, $kolom), ',', '"', '');
            }
            fclose($out);
        }, 'produk.csv', ['Content-Type' => 'text/csv']);
    }

    private function filtered(Request $request): Builder
    {
        $sort = self::SORT[$request->string('sort')->value()] ?? 'id';
        $order = $request->query('order') === 'desc' ? 'desc' : 'asc';

        return Product::query()
            ->when($request->query('status') === 'aktif', fn ($q) => $q->where('is_active', true))
            ->when($request->query('status') === 'nonaktif', fn ($q) => $q->where('is_active', false))
            ->when($request->query('search'), fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$s}%")
                ->orWhere('code', 'like', "%{$s}%")
                ->orWhere('raw->Tags', 'like', "%{$s}%")))
            ->when($request->query('tipe'), fn ($q, $v) => $q->where('type', $v))
            ->when($request->query('vendor'), fn ($q, $v) => $q->where('vendor', $v))
            ->orderBy($sort, $order);
    }

    private function rules(?Product $product = null): array
    {
        $wajib = $product ? ['sometimes', 'required'] : ['required'];

        return [
            'nama' => [...$wajib, 'string', 'max:255'],
            'sku' => [...$wajib, 'string', 'max:50', Rule::unique('products', 'code')->ignore($product)],
            'harga' => [...$wajib, 'integer', 'min:0'],
            'stok' => ['sometimes', 'integer'],
            'harga_beli' => ['nullable', 'integer', 'min:0'],
            'satuan' => ['sometimes', 'required', 'string', 'max:20'],
            'tipe' => ['nullable', 'string', 'max:255'],
            'vendor' => ['nullable', 'string', 'max:255'],
            'aktif' => ['sometimes', 'boolean'],
        ];
    }

    // Dijalankan setelah semua produk tersimpan, karena komponen bisa muncul di baris bawah
    private function simpanRelasi(array $stokToko, array $komposisi): void
    {
        $stok = [];
        foreach ($stokToko as $id => $toko) {
            foreach ($toko as $nama => $jumlah) {
                $stok[] = ['product_id' => $id, 'outlet' => $nama, 'quantity' => $jumlah];
            }
        }

        $idProduk = Product::pluck('id', 'code');
        $komponen = [];
        foreach ($komposisi as $id => $isi) {
            if ($isi === '') {
                continue;
            }

            [$sku, $jumlah] = array_pad(explode('|', $isi), 2, '');

            if (! isset($idProduk[$sku]) || $jumlah === '') {
                throw ValidationException::withMessages(['file' => "Komposisi tidak valid: $isi"]);
            }

            // di CSV, titik pada komposisi adalah pemisah ribuan: 1.000 = seribu
            $komponen[] = [
                'product_id' => $id,
                'component_id' => $idProduk[$sku],
                'quantity' => (float) str_replace('.', '', $jumlah),
            ];
        }

        foreach (array_chunk(array_keys($komposisi), 500) as $ids) {
            ProductStock::whereIn('product_id', $ids)->delete();
            ProductComponent::whereIn('product_id', $ids)->delete();
        }
        foreach (array_chunk($stok, 500) as $bagian) {
            ProductStock::insert($bagian);
        }
        foreach (array_chunk($komponen, 500) as $bagian) {
            ProductComponent::insert($bagian);
        }
    }

    // Nama field API -> nama kolom tabel
    private function kolom(array $data): array
    {
        $peta = [
            'nama' => 'name', 'sku' => 'code', 'stok' => 'stock', 'satuan' => 'unit', 'harga' => 'price',
            'harga_beli' => 'buying_price', 'tipe' => 'type', 'vendor' => 'vendor', 'aktif' => 'is_active',
        ];
        $hasil = [];
        foreach ($data as $field => $nilai) {
            $hasil[$peta[$field]] = $nilai;
        }

        return $hasil;
    }
}
