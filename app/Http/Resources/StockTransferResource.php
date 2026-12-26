<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StockTransferResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'transfer_no' => $this->transfer_no,
            'status' => $this->status,
            'from_outlet_id' => $this->from_outlet_id,
            'from_outlet' => $this->whenLoaded('fromOutlet', fn () => [
                'id' => $this->fromOutlet->id,
                'code' => $this->fromOutlet->code,
                'name' => $this->fromOutlet->name,
            ]),
            'to_outlet_id' => $this->to_outlet_id,
            'to_outlet' => $this->whenLoaded('toOutlet', fn () => [
                'id' => $this->toOutlet->id,
                'code' => $this->toOutlet->code,
                'name' => $this->toOutlet->name,
            ]),
            'created_by' => $this->whenLoaded('creator', fn () => [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ]),
            'received_by' => $this->whenLoaded('receiver', fn () => $this->receiver ? [
                'id' => $this->receiver->id,
                'name' => $this->receiver->name,
            ] : null),
            'sent_at' => $this->sent_at?->toISOString(),
            'received_at' => $this->received_at?->toISOString(),
            'note' => $this->note,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product_name' => $item->relationLoaded('product') ? $item->product?->name : null,
                'product_variant_id' => $item->product_variant_id,
                'variant_name' => $item->relationLoaded('variant') ? $item->variant?->name : null,
                'sku' => $item->relationLoaded('variant') ? $item->variant?->sku : null,
                'qty' => $item->qty,
                'qty_base_units' => $item->qty_base_units,
            ])),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
