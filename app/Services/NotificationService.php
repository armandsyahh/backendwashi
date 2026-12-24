<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\PurchaseOrder;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Collection;

class NotificationService
{
    /** Pembayaran non-tunai yang belum dikonfirmasi selama ini dianggap perlu diperiksa. */
    private const PENDING_ALERT_MINUTES = 30;

    public function transactionCreated(Transaction $transaction): void
    {
        $recipients = User::withPermission('transactions.view_all')->whereKeyNot($transaction->cashier_id)->get();

        $this->notify($recipients, "transaction:{$transaction->id}", [
            'type' => 'transaction',
            'level' => 'info',
            'title' => 'Transaksi baru',
            'message' => "{$transaction->invoice_number} sebesar {$this->rupiah($transaction->total)} oleh {$transaction->cashier->name}",
            'link' => "/dashboard/transactions?detail={$transaction->id}",
        ]);
    }

    /** Membuat peringatan yang belum ada. Aman dipanggil berulang karena dedupe_key unik per pengguna. */
    public function syncWarnings(): void
    {
        $this->syncPurchaseOrders();
        $this->syncPendingPayments();
    }

    public function forgetPurchaseOrder(PurchaseOrder $po): void
    {
        AppNotification::where('dedupe_key', 'like', "po:{$po->id}:%")->delete();
    }

    public function forgetPendingPayment(Transaction $transaction): void
    {
        AppNotification::where('dedupe_key', "pending:{$transaction->id}")->delete();
    }

    private function syncPurchaseOrders(): void
    {
        $orders = PurchaseOrder::with('supplier')
            ->whereNull('completed_at')
            ->whereDate('due_date', '<=', today()->addDays(PurchaseOrder::WARNING_DAYS))
            ->get();

        if ($orders->isEmpty()) {
            return;
        }

        $recipients = User::withPermission('purchase_orders.manage')->get();

        foreach ($orders as $po) {
            $days = $po->daysLeft();
            $overdue = $po->status() === 'overdue';
            $when = match (true) {
                $overdue => 'terlambat '.abs($days).' hari',
                $days === 0 => 'jatuh tempo hari ini',
                default => "jatuh tempo {$days} hari lagi",
            };

            $this->notify($recipients, "po:{$po->id}:{$po->status()}:{$po->due_date->toDateString()}", [
                'type' => 'purchase_order',
                'level' => $overdue ? 'danger' : 'warning',
                'title' => $overdue ? 'PO melewati jatuh tempo' : 'PO mendekati jatuh tempo',
                'message' => "{$po->po_number} ({$po->supplier->name}) {$when}",
                'link' => "/dashboard/purchase-orders?detail={$po->id}",
            ]);
        }
    }

    private function syncPendingPayments(): void
    {
        $pending = Transaction::where('status', Transaction::STATUS_PENDING)
            ->where('created_at', '<=', now()->subMinutes(self::PENDING_ALERT_MINUTES))
            ->get();

        if ($pending->isEmpty()) {
            return;
        }

        $supervisors = User::withPermission('transactions.view_all')->get();
        $cashiers = User::whereIn('id', $pending->pluck('cashier_id'))->where('is_active', true)->get()->keyBy('id');

        foreach ($pending as $transaction) {
            $recipients = $supervisors->concat([$cashiers->get($transaction->cashier_id)])->filter()->unique('id');

            $this->notify($recipients, "pending:{$transaction->id}", [
                'type' => 'operational',
                'level' => 'warning',
                'title' => 'Pembayaran belum dikonfirmasi',
                'message' => "{$transaction->invoice_number} sebesar {$this->rupiah($transaction->total)} masih menunggu pembayaran",
                'link' => "/dashboard/transactions?detail={$transaction->id}",
            ]);
        }
    }

    /** @param Collection<int, User> $recipients */
    private function notify(Collection $recipients, string $dedupeKey, array $payload): void
    {
        $now = now();

        AppNotification::insertOrIgnore($recipients->map(fn (User $user) => [
            ...$payload,
            'user_id' => $user->id,
            'dedupe_key' => $dedupeKey,
            'created_at' => $now,
            'updated_at' => $now,
        ])->values()->all());
    }

    private function rupiah(int $amount): string
    {
        return 'Rp'.number_format($amount, 0, ',', '.');
    }
}
