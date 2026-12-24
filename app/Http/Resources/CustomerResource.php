<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/** @mixin \App\Models\Customer */
class CustomerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $loaded = array_key_exists('total_transactions', $this->resource->getAttributes());

        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'plate_number' => $this->plate_number,
            'total_transactions' => $loaded ? (int) $this->total_transactions : 0,
            'total_spent' => $loaded ? (int) $this->total_spent : 0,
            'last_visit_at' => $loaded && $this->last_visit_at ? Carbon::parse($this->last_visit_at)->toIso8601String() : null,
        ];
    }
}
