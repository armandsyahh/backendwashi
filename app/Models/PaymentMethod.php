<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentMethod extends Model
{
    public const CASH = 'tunai';

    public const QRIS = 'qris';

    public const TRANSFER = 'transfer';

    protected $fillable = ['code', 'name', 'requires_confirmation'];

    protected function casts(): array
    {
        return ['requires_confirmation' => 'boolean'];
    }
}
