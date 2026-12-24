<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PurchaseOrder extends Model
{
    use SoftDeletes;

    public const WARNING_DAYS = 7;

    protected $fillable = ['po_number', 'supplier_id', 'order_date', 'due_date', 'description', 'total', 'note', 'completed_at', 'created_by'];

    protected function casts(): array
    {
        return [
            'order_date' => 'date:Y-m-d',
            'due_date' => 'date:Y-m-d',
            'total' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    /** Sisa hari menuju jatuh tempo; negatif berarti sudah lewat. */
    public function daysLeft(): int
    {
        return (int) today()->diffInDays($this->due_date, false);
    }

    public function status(): string
    {
        if ($this->completed_at) {
            return 'completed';
        }

        $days = $this->daysLeft();

        return match (true) {
            $days < 0 => 'overdue',
            $days <= self::WARNING_DAYS => 'warning',
            default => 'upcoming',
        };
    }
}
