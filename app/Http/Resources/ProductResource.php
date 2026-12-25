<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $tanggal = fn ($t) => $t?->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i');

        return [
            'id' => $this->id,
            'nama' => $this->name,
            'sku' => $this->code,
            'stok' => $this->stock,
            'satuan' => $this->unit,
            'inventaris' => "{$this->stock} {$this->unit} dalam stok",
            'stok_outlet' => $this->whenLoaded('stocks', fn () => $this->stocks->pluck('quantity', 'outlet')),
            'komponen' => $this->whenLoaded('components', fn () => $this->components->map(fn ($k) => [
                'sku' => $k->component?->code,
                'nama' => $k->component?->name,
                'jumlah' => $k->quantity,
            ])),
            'harga' => $this->price,
            'harga_beli' => $this->when($request->user()?->role === 'admin', $this->buying_price),
            'tipe' => $this->type,
            'vendor' => $this->vendor,
            'barcode' => ($this->raw['Barcode'] ?? '') ?: null,
            'tags' => ($this->raw['Tags'] ?? '') ?: null,
            'aktif' => $this->is_active,
            'tanggal_dibuat' => $tanggal($this->created_at),
            'tanggal_diperbarui' => $tanggal($this->updated_at),
        ];
    }
}
