<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\PurchaseOrder */
class PurchaseOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'po_number' => $this->po_number,
            'supplier' => $this->supplier->only(['id', 'name', 'phone']),
            'order_date' => $this->order_date->toDateString(),
            'due_date' => $this->due_date->toDateString(),
            'days_left' => $this->daysLeft(),
            'status' => $this->status(),
            'description' => $this->description,
            'items' => $this->items->map->only(['id', 'name', 'quantity', 'unit_price', 'subtotal']),
            'total' => $this->total,
            'note' => $this->note,
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }
}
