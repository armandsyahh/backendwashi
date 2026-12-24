<?php

namespace App\Models;

use App\Support\PlateNumber;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'phone', 'plate_number'];

    protected function plateNumber(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => PlateNumber::normalize($value));
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function paidTransactions(): HasMany
    {
        return $this->transactions()->where('status', Transaction::STATUS_PAID);
    }
}
