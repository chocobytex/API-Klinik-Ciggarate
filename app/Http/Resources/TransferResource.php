<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransferResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $total = (int) $this->items_sum_quantity;
        $diterima = (int) $this->items_sum_received;
        $angka = fn ($n) => number_format($n, 0, ',', '.');

        return [
            'id' => $this->id,
            'reference' => "#{$this->reference}",
            'tag' => $this->tag,
            'type' => ucfirst($this->type),
            'created_date' => $this->created_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
            'expected_arrival' => $this->expected_arrival->format('d/m/Y'),
            'from' => $this->from_location,
            'to' => $this->to_location,
            'status' => ucfirst($this->status),
            'received' => [
                'diterima' => $diterima,
                'total' => $total,
                'persen' => $total ? (int) floor($diterima / $total * 100) : 0,
                'teks' => "{$angka($diterima)} of {$angka($total)}",
            ],
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($i) => [
                'item_id' => $i->id,
                'product_id' => $i->product_id,
                'sku' => $i->product?->code,
                'nama' => $i->product?->name,
                'jumlah' => $i->quantity,
                'diterima' => $i->received,
            ])),
        ];
    }
}
