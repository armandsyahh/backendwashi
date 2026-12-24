<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    protected $fillable = ['role_id', 'name', 'email', 'password', 'avatar_path', 'is_active', 'last_login_at'];

    protected $hidden = ['password', 'token_version'];

    protected $attributes = ['token_version' => 1, 'is_active' => true];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'token_version' => 'integer',
            'last_login_at' => 'datetime',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'cashier_id');
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function isAdmin(): bool
    {
        return $this->role->name === Role::ADMIN;
    }

    /** @return list<string> */
    public function permissionNames(): array
    {
        $this->loadMissing('role.permissions');

        return $this->role->permissions->pluck('name')->values()->all();
    }

    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissionNames(), true);
    }

    /** Pengguna aktif yang memiliki izin tertentu. */
    public function scopeWithPermission(Builder $query, string $permission): Builder
    {
        return $query->where('is_active', true)
            ->whereHas('role.permissions', fn (Builder $q) => $q->where('name', $permission));
    }
}
