<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $canSeeCost = $request->user()?->isAdmin() ?? false;

        return [
            'id' => $this->id,
            'category_id' => $this->category_id,
            'category' => $this->whenLoaded('category', fn () => [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'slug' => $this->category->slug,
            ]),
            'name' => $this->name,
            'sku_prefix' => $this->sku_prefix,
            'base_unit' => $this->base_unit,
            'description' => $this->description,
            'is_active' => $this->is_active,
            'total_stock' => $this->whenLoaded('outletStocks', fn () => (int) $this->outletStocks->sum('stock_qty')),
            'variants' => $this->whenLoaded('variants', fn () => $this->variants->map(function ($v) use ($canSeeCost) {
                $variant = [
                    'id' => $v->id,
                    'name' => $v->name,
                    'sku' => $v->sku,
                    'barcode' => $v->barcode,
                    'unit_name' => $v->unit_name,
                    'qty_multiplier' => $v->qty_multiplier,
                    'base_price' => $v->base_price,
                    'is_default' => $v->is_default,
                    'is_active' => $v->is_active,
                ];

                if ($canSeeCost) {
                    $variant['cost_price'] = $v->cost_price;
                }

                return $variant;
            })),
            'outlet_stocks' => $this->whenLoaded('outletStocks', fn () => $this->outletStocks->map(fn ($s) => [
                'outlet_id' => $s->outlet_id,
                'outlet_code' => $s->relationLoaded('outlet') ? $s->outlet?->code : null,
                'outlet_name' => $s->relationLoaded('outlet') ? $s->outlet?->name : null,
                'stock_qty' => $s->stock_qty,
                'low_stock_threshold' => $s->low_stock_threshold,
                'updated_at' => $s->updated_at?->toISOString(),
            ])),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
