<?php

namespace App\Http\Resources;

use App\Support\ImageStorage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\User */
class EmployeeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'avatar_url' => ImageStorage::url($this->avatar_path),
            'role' => ['name' => $this->role->name, 'label' => $this->role->label],
            'phone' => $this->employee?->phone,
            'position' => $this->employee?->position,
            'joined_at' => $this->employee?->joined_at?->toDateString(),
            'is_active' => $this->is_active,
            'last_login_at' => $this->last_login_at?->toIso8601String(),
        ];
    }
}
