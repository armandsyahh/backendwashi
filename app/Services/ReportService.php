<?php

namespace App\Services;

use App\Models\PaymentMethod;
use App\Models\PurchaseOrder;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Seluruh angka pendapatan di sini HANYA menghitung transaksi berstatus "paid" berdasarkan waktu lunas (paid_at).
 * Transaksi pending / dibatalkan tidak pernah ikut, dan pembelian (PO) dilaporkan terpisah.
 */
class ReportService
{
    /** @param User|null $cashier Bila diisi, hanya transaksi milik kasir tersebut. */
    public function build(CarbonImmutable $start, CarbonImmutable $end, ?User $cashier = null): array
    {
        $days = $this->countDays($start, $end);
        // Periode yang masih berjalan dibandingkan dengan jumlah hari yang sama di periode sebelumnya.
        $elapsedEnd = $this->elapsedEnd($start, $end);
        $previousStart = $start->subDays($days);
        $previousEnd = $previousStart->addDays($this->countDays($start, $elapsedEnd) - 1);
        $totals = $this->totals($start, $end, $cashier);

        return [
            'period' => ['start' => $start->toDateString(), 'end' => $end->toDateString(), 'days' => $days],
            'summary' => $totals,
            'comparison' => $this->compare($totals, $previousStart, $previousEnd, $cashier),
            'series' => $this->daily($start, $elapsedEnd, $cashier)->values()->all(),
            'services' => $this->services($start, $end, $cashier),
            'payment_methods' => $this->paymentMethods($start, $end, $cashier),
        ];
    }

    /** Laporan bulanan: dibandingkan dengan bulan sebelumnya + tren enam bulan. */
    public function monthly(CarbonImmutable $month): array
    {
        $start = $month->startOfMonth();
        $end = $month->endOfMonth();
        $previousStart = $start->subMonthNoOverflow();
        $previousEnd = $start->isSameMonth(today())
            ? $previousStart->addDays(min(today()->day, $previousStart->daysInMonth) - 1)
            : $previousStart->endOfMonth();

        $report = $this->build($start, $end);
        $report['comparison'] = $this->compare($report['summary'], $previousStart, $previousEnd);
        $report['growth'] = $this->grouped($start->subMonthsNoOverflow(5), $end, 'monthly');

        return $report;
    }

    /** @return array{transactions:int,revenue:int,average:int,items_sold:int,customers:int} */
    public function totals(CarbonImmutable $start, CarbonImmutable $end, ?User $cashier = null): array
    {
        $row = $this->paid($start, $end, $cashier)
            ->selectRaw('COUNT(*) as transactions, COALESCE(SUM(t.total), 0) as revenue')
            ->selectRaw('COUNT(DISTINCT t.plate_number) as plates')
            ->selectRaw('COALESCE(SUM(CASE WHEN t.plate_number IS NULL THEN 1 ELSE 0 END), 0) as anonymous')
            ->first();

        $items = $this->paid($start, $end, $cashier)
            ->join('transaction_items as i', 'i.transaction_id', '=', 't.id')
            ->sum('i.quantity');

        $transactions = (int) $row->transactions;
        $revenue = (int) $row->revenue;

        return [
            'transactions' => $transactions,
            'revenue' => $revenue,
            'average' => $transactions ? (int) round($revenue / $transactions) : 0,
            'items_sold' => (int) $items,
            // Plat berbeda = pelanggan berbeda; transaksi tanpa plat dihitung satu pelanggan.
            'customers' => (int) $row->plates + (int) $row->anonymous,
        ];
    }

    /** @return Collection<string, array{date:string,revenue:int,transactions:int}> Termasuk hari tanpa transaksi. */
    public function daily(CarbonImmutable $start, CarbonImmutable $end, ?User $cashier = null): Collection
    {
        $rows = $this->paid($start, $end, $cashier)
            ->selectRaw('DATE(t.paid_at) as day, SUM(t.total) as revenue, COUNT(*) as transactions')
            ->groupByRaw('DATE(t.paid_at)')
            ->get()
            ->keyBy('day');

        return collect(CarbonPeriod::create($start->startOfDay(), $end->startOfDay()))
            ->mapWithKeys(function ($date) use ($rows) {
                $day = $date->toDateString();

                return [$day => [
                    'date' => $day,
                    'revenue' => (int) ($rows[$day]->revenue ?? 0),
                    'transactions' => (int) ($rows[$day]->transactions ?? 0),
                ]];
            });
    }

    /** @return list<array{date:string,revenue:int,transactions:int}> `date` = hari pertama tiap kelompok. */
    public function grouped(CarbonImmutable $start, CarbonImmutable $end, string $period, ?User $cashier = null): array
    {
        return $this->daily($start, $end, $cashier)
            ->groupBy(fn (array $row) => match ($period) {
                'weekly' => CarbonImmutable::parse($row['date'])->startOfWeek()->toDateString(),
                'monthly' => CarbonImmutable::parse($row['date'])->startOfMonth()->toDateString(),
                default => $row['date'],
            })
            ->map(fn (Collection $rows, string $date) => [
                'date' => $date,
                'revenue' => $rows->sum('revenue'),
                'transactions' => $rows->sum('transactions'),
            ])
            ->values()->all();
    }

    /** @return list<array{service_id:int,name:string,quantity:int,revenue:int,percentage:float}> */
    public function services(CarbonImmutable $start, CarbonImmutable $end, ?User $cashier = null): array
    {
        $rows = $this->paid($start, $end, $cashier)
            ->join('transaction_items as i', 'i.transaction_id', '=', 't.id')
            ->join('services as s', 's.id', '=', 'i.service_id')
            ->selectRaw('s.id as service_id, s.name as name, SUM(i.quantity) as quantity, SUM(i.subtotal) as revenue')
            ->groupBy('s.id', 's.name')
            ->orderByDesc('quantity')
            ->orderBy('s.id')
            ->get();

        $total = $rows->sum('quantity');

        return $rows->map(fn ($row) => [
            'service_id' => (int) $row->service_id,
            'name' => $row->name,
            'quantity' => (int) $row->quantity,
            'revenue' => (int) $row->revenue,
            'percentage' => round($row->quantity / $total * 100, 1),
        ])->all();
    }

    /** @return list<array{code:string,name:string,transactions:int,revenue:int}> */
    public function paymentMethods(CarbonImmutable $start, CarbonImmutable $end, ?User $cashier = null): array
    {
        $rows = $this->paid($start, $end, $cashier)
            ->selectRaw('t.payment_method_id, COUNT(*) as transactions, SUM(t.total) as revenue')
            ->groupBy('t.payment_method_id')
            ->get()
            ->keyBy('payment_method_id');

        return PaymentMethod::orderBy('id')->get()->map(fn (PaymentMethod $method) => [
            'code' => $method->code,
            'name' => $method->name,
            'transactions' => (int) ($rows[$method->id]->transactions ?? 0),
            'revenue' => (int) ($rows[$method->id]->revenue ?? 0),
        ])->all();
    }

    /** Ringkasan pembelian berdasarkan tanggal PO; tidak pernah digabung ke pendapatan. */
    public function purchases(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $orders = PurchaseOrder::whereDate('order_date', '>=', $start)->whereDate('order_date', '<=', $end);

        return [
            'count' => (clone $orders)->count(),
            'total' => (int) (clone $orders)->sum('total'),
            'outstanding' => (int) (clone $orders)->whereNull('completed_at')->sum('total'),
        ];
    }

    public static function change(int $current, int $previous): ?float
    {
        return $previous === 0 ? null : round(($current - $previous) / $previous * 100, 1);
    }

    private function countDays(CarbonImmutable $start, CarbonImmutable $end): int
    {
        return (int) $start->startOfDay()->diffInDays($end->startOfDay()) + 1;
    }

    /** Tanggal akhir yang sudah terlewati; grafik tidak menampilkan hari yang belum terjadi. */
    private function elapsedEnd(CarbonImmutable $start, CarbonImmutable $end): CarbonImmutable
    {
        $today = CarbonImmutable::today();

        return $end->gt($today) && $start->lte($today) ? $today : $end;
    }

    private function compare(array $totals, CarbonImmutable $start, CarbonImmutable $end, ?User $cashier = null): array
    {
        $previous = $this->totals($start, $end, $cashier);

        return [
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
            'revenue' => $previous['revenue'],
            'transactions' => $previous['transactions'],
            'revenue_change' => self::change($totals['revenue'], $previous['revenue']),
            'transactions_change' => self::change($totals['transactions'], $previous['transactions']),
        ];
    }

    private function paid(CarbonImmutable $start, CarbonImmutable $end, ?User $cashier): Builder
    {
        return DB::table('transactions as t')
            ->where('t.status', Transaction::STATUS_PAID)
            ->whereBetween('t.paid_at', [$start->startOfDay(), $end->endOfDay()])
            ->when($cashier, fn (Builder $q) => $q->where('t.cashier_id', $cashier->id));
    }
}
