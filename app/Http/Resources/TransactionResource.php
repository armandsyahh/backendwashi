<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Transaction */
class TransactionResource extends JsonResource
{
    /** Relasi yang harus dimuat sebelum memakai resource ini. */
    public const RELATIONS = ['items', 'paymentMethod', 'cashier:id,name', 'customer', 'canceller:id,name', 'payment'];

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_number' => $this->invoice_number,
            'plate_number' => $this->plate_number,
            'customer' => $this->customer ? $this->customer->only(['id', 'name', 'phone']) : null,
            'cashier' => $this->cashier->only(['id', 'name']),
            'payment_method' => $this->paymentMethod->only(['code', 'name']),
            'payment_reference' => $this->payment?->reference,
            'items' => $this->items->map->only(['id', 'service_id', 'service_name', 'unit_price', 'quantity', 'subtotal']),
            'subtotal' => $this->subtotal,
            'total' => $this->total,
            'cash_received' => $this->cash_received,
            'change_amount' => $this->change_amount,
            'status' => $this->status,
            'note' => $this->note,
            'created_at' => $this->created_at->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancelled_by' => $this->canceller?->name,
            'cancel_reason' => $this->cancel_reason,
        ];
    }
}
