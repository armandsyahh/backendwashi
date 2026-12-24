<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Service;
use App\Models\Transaction;
use App\Models\User;
use App\Support\PlateNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class TransactionService
{
    public function __construct(private readonly NotificationService $notifications) {}

    /**
     * Menyimpan transaksi kasir. Harga selalu diambil dari database, bukan dari klien.
     * Permintaan berulang dengan idempotency_key yang sama mengembalikan transaksi yang sudah ada.
     */
    public function create(User $cashier, array $data): Transaction
    {
        $hash = $this->hash($data);

        if ($existing = $this->findExisting($cashier, $data['idempotency_key'], $hash)) {
            return $existing;
        }

        try {
            $transaction = DB::transaction(fn () => $this->store($cashier, $data, $hash), 3);
        } catch (UniqueConstraintViolationException $e) {
            // Dua permintaan identik tiba bersamaan: yang kalah memakai hasil yang menang.
            return $this->findExisting($cashier, $data['idempotency_key'], $hash) ?? throw $e;
        }

        $this->notifications->transactionCreated($transaction->load('cashier'));

        return $transaction;
    }

    public function confirmPayment(Transaction $transaction, User $user, ?string $reference): Transaction
    {
        DB::transaction(function () use ($transaction, $user, $reference) {
            $locked = Transaction::lockForUpdate()->findOrFail($transaction->id);

            if ($locked->status === Transaction::STATUS_PAID) {
                return; // Konfirmasi ganda tidak mengubah apa pun.
            }

            if ($locked->status === Transaction::STATUS_CANCELLED) {
                throw new BusinessException('Transaksi sudah dibatalkan sehingga tidak dapat dikonfirmasi.', 'already_cancelled', 409);
            }

            $now = now();
            $locked->update(['status' => Transaction::STATUS_PAID, 'paid_at' => $now]);
            $locked->payment()->update([
                'status' => Payment::STATUS_CONFIRMED,
                'reference' => $reference,
                'confirmed_by' => $user->id,
                'confirmed_at' => $now,
            ]);

            ActivityLog::record('transaction.confirm', "Mengonfirmasi pembayaran {$locked->invoice_number}", $locked, ['reference' => $reference]);
        });

        $this->notifications->forgetPendingPayment($transaction);

        return $transaction->refresh();
    }

    public function cancel(Transaction $transaction, User $user, string $reason): Transaction
    {
        DB::transaction(function () use ($transaction, $user, $reason) {
            $locked = Transaction::lockForUpdate()->findOrFail($transaction->id);

            if ($locked->status === Transaction::STATUS_CANCELLED) {
                throw new BusinessException('Transaksi ini sudah dibatalkan sebelumnya.', 'already_cancelled', 409);
            }

            // Transaksi lunas memengaruhi laporan, jadi hanya pemegang izin khusus yang boleh membatalkan.
            if ($locked->status === Transaction::STATUS_PAID && ! $user->hasPermission('transactions.cancel')) {
                throw new BusinessException('Hanya admin yang dapat membatalkan transaksi yang sudah lunas.', 'forbidden', 403);
            }

            $previous = $locked->status;
            $locked->update([
                'status' => Transaction::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by' => $user->id,
                'cancel_reason' => $reason,
            ]);
            $locked->payment()->update(['status' => Payment::STATUS_CANCELLED]);

            ActivityLog::record('transaction.cancel', "Membatalkan transaksi {$locked->invoice_number}", $locked, [
                'reason' => $reason,
                'previous_status' => $previous,
                'total' => $locked->total,
            ]);
        });

        $this->notifications->forgetPendingPayment($transaction);

        return $transaction->refresh();
    }

    private function store(User $cashier, array $data, string $hash): Transaction
    {
        $items = $this->buildItems($data['items']);
        $total = array_sum(array_column($items, 'subtotal'));

        // Harga berubah sejak halaman kasir dibuka: kasir harus melihat total baru dulu.
        if ($total !== (int) $data['expected_total']) {
            throw new BusinessException('Harga layanan baru saja berubah. Periksa kembali total sebelum menyimpan.', 'price_changed', 409);
        }

        $method = PaymentMethod::where('code', $data['payment_method'])->firstOrFail();
        $isCash = $method->code === PaymentMethod::CASH;
        $cash = $isCash ? (int) $data['cash_received'] : null;

        if ($isCash && $cash < $total) {
            throw new BusinessException('Uang yang diterima kurang dari total pembayaran.', 'insufficient_cash');
        }

        $now = now();
        $paid = ! $method->requires_confirmation;
        $plate = PlateNumber::normalize($data['plate_number'] ?? null);
        $customer = $this->resolveCustomer($data['customer_id'] ?? null, $plate);

        $transaction = Transaction::create([
            'invoice_number' => $this->nextInvoiceNumber(),
            'idempotency_key' => $data['idempotency_key'],
            'request_hash' => $hash,
            'cashier_id' => $cashier->id,
            'customer_id' => $customer?->id,
            'payment_method_id' => $method->id,
            'plate_number' => $plate ?? $customer?->plate_number,
            'subtotal' => $total,
            'total' => $total,
            'cash_received' => $cash,
            'change_amount' => $isCash ? $cash - $total : 0,
            'status' => $paid ? Transaction::STATUS_PAID : Transaction::STATUS_PENDING,
            'note' => $data['note'] ?? null,
            'paid_at' => $paid ? $now : null,
        ]);

        $transaction->items()->createMany($items);
        $transaction->payment()->create([
            'payment_method_id' => $method->id,
            'amount' => $total,
            'status' => $paid ? Payment::STATUS_CONFIRMED : Payment::STATUS_PENDING,
            'confirmed_by' => $paid ? $cashier->id : null,
            'confirmed_at' => $paid ? $now : null,
        ]);

        ActivityLog::record('transaction.create', "Membuat transaksi {$transaction->invoice_number}", $transaction, ['total' => $total], $cashier->id);

        return $transaction;
    }

    /** @return list<array{service_id:int,service_name:string,unit_price:int,quantity:int,subtotal:int}> */
    private function buildItems(array $items): array
    {
        $services = Service::whereIn('id', array_column($items, 'service_id'))->where('is_active', true)->get()->keyBy('id');

        return array_map(function (array $item) use ($services) {
            $service = $services->get($item['service_id'])
                ?? throw new BusinessException('Ada layanan di keranjang yang sudah tidak tersedia.', 'service_unavailable', 409);

            return [
                'service_id' => $service->id,
                'service_name' => $service->name,
                'unit_price' => $service->price,
                'quantity' => (int) $item['quantity'],
                'subtotal' => $service->price * (int) $item['quantity'],
            ];
        }, array_values($items));
    }

    private function resolveCustomer(?int $customerId, ?string $plate): ?Customer
    {
        if ($customerId) {
            return Customer::findOrFail($customerId);
        }

        return $plate ? Customer::where('plate_number', $plate)->first() : null;
    }

    /** Harus dipanggil di dalam DB transaction agar kunci baris bertahan sampai commit. */
    private function nextInvoiceNumber(): string
    {
        $date = today()->toDateString();

        $lastNumber = fn () => DB::table('invoice_counters')->where('date', $date)->lockForUpdate()->value('last_number');

        if (($last = $lastNumber()) === null) {
            DB::table('invoice_counters')->insertOrIgnore(['date' => $date, 'last_number' => 0]);
            $last = $lastNumber();
        }

        $next = $last + 1;
        DB::table('invoice_counters')->where('date', $date)->update(['last_number' => $next]);

        return sprintf('INV-%s-%04d', today()->format('Ymd'), $next);
    }

    private function findExisting(User $cashier, string $key, string $hash): ?Transaction
    {
        $existing = Transaction::where('idempotency_key', $key)->first();

        if (! $existing) {
            return null;
        }

        if ($existing->cashier_id !== $cashier->id) {
            throw new BusinessException('Kunci transaksi tidak valid. Muat ulang halaman kasir.', 'invalid_key', 409);
        }

        if ($existing->request_hash !== $hash) {
            throw new BusinessException(
                "Keranjang ini sudah tersimpan sebagai {$existing->invoice_number}.",
                'already_saved',
                409,
                ['transaction_id' => $existing->id],
            );
        }

        return $existing;
    }

    private function hash(array $data): string
    {
        $items = collect($data['items'])
            ->map(fn (array $i) => [(int) $i['service_id'], (int) $i['quantity']])
            ->sortBy(0)->values()->all();

        return hash('sha256', json_encode([
            $items,
            $data['payment_method'],
            (int) $data['expected_total'],
            (int) ($data['cash_received'] ?? 0),
            PlateNumber::normalize($data['plate_number'] ?? null),
            $data['customer_id'] ?? null,
            $data['note'] ?? null,
        ]));
    }
}
