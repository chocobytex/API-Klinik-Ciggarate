<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShiftResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'outlet_id' => $this->outlet_id,
            'outlet' => $this->whenLoaded('outlet', fn () => [
                'id' => $this->outlet->id,
                'code' => $this->outlet->code,
                'name' => $this->outlet->name,
            ]),
            'register_id' => $this->register_id,
            'register' => $this->whenLoaded('register', fn () => [
                'id' => $this->register->id,
                'code' => $this->register->code,
                'name' => $this->register->name,
            ]),
            'user_id' => $this->user_id,
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'role' => $this->user->role,
            ]),
            'status' => $this->status,
            'opened_at' => $this->opened_at?->toISOString(),
            'closed_at' => $this->closed_at?->toISOString(),
            'opening_cash' => $this->opening_cash,
            'expected_cash' => $this->expected_cash,
            'actual_cash' => $this->actual_cash,
            'cash_difference' => $this->cash_difference,
            'total_sales_cash' => $this->total_sales_cash,
            'total_sales_qris' => $this->total_sales_qris,
            'total_sales_card' => $this->total_sales_card,
            'total_sales_transfer' => $this->total_sales_transfer,
            'total_refund_cash' => $this->total_refund_cash,
            'transaction_count' => $this->transaction_count,
            'closing_note' => $this->closing_note,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
