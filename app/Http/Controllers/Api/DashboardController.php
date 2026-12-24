<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TransactionResource;
use App\Models\Transaction;
use App\Models\User;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DashboardController extends Controller
{
    private const MAX_RANGE_DAYS = 731;

    public function __construct(private readonly ReportService $reports) {}

    public function summary(Request $request): JsonResponse
    {
        $scope = $this->scope($request);
        $today = CarbonImmutable::today();
        $yesterday = $today->subDay();
        $monthStart = $today->startOfMonth();

        $current = $this->reports->totals($today, $today, $scope);
        $previous = $this->reports->totals($yesterday, $yesterday, $scope);
        $stats = [];

        foreach (['transactions', 'revenue', 'customers', 'average'] as $key) {
            $stats[$key] = [
                'value' => $current[$key],
                'previous' => $previous[$key],
                'change' => ReportService::change($current[$key], $previous[$key]),
            ];
        }

        $month = $this->reports->totals($monthStart, $today, $scope);

        return response()->json(['data' => [
            'scope' => $scope ? 'own' : 'all',
            'today' => $stats,
            'month' => [
                'start' => $monthStart->toDateString(),
                'end' => $today->toDateString(),
                'revenue' => $month['revenue'],
                'transactions' => $month['transactions'],
                'services' => $this->reports->services($monthStart, $today, $scope),
                'payment_methods' => $this->reports->paymentMethods($monthStart, $today, $scope),
            ],
            'pending_payments' => Transaction::visibleTo($request->user())->where('status', Transaction::STATUS_PENDING)->count(),
        ]]);
    }

    public function revenue(Request $request): JsonResponse
    {
        $data = $request->validate([
            'period' => ['required', Rule::in(['daily', 'weekly', 'monthly'])],
            'start' => ['nullable', 'required_with:end', 'date_format:Y-m-d'],
            'end' => ['nullable', 'required_with:start', 'date_format:Y-m-d', 'after_or_equal:start'],
        ]);

        $today = CarbonImmutable::today();
        $end = isset($data['end']) ? CarbonImmutable::parse($data['end']) : $today;
        $start = isset($data['start']) ? CarbonImmutable::parse($data['start']) : match ($data['period']) {
            'daily' => $today->subDays(13),
            'weekly' => $today->startOfWeek()->subWeeks(11),
            'monthly' => $today->startOfMonth()->subMonths(11),
        };

        if ($start->diffInDays($end) > self::MAX_RANGE_DAYS) {
            throw ValidationException::withMessages(['end' => 'Rentang tanggal maksimal 2 tahun.']);
        }

        return response()->json(['data' => [
            'period' => $data['period'],
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
            'series' => $this->reports->grouped($start, $end, $data['period'], $this->scope($request)),
        ]]);
    }

    public function recentTransactions(Request $request): JsonResponse
    {
        $transactions = Transaction::visibleTo($request->user())
            ->with(TransactionResource::RELATIONS)
            ->latest('created_at')->latest('id')->limit(8)->get();

        return response()->json(['data' => TransactionResource::collection($transactions)]);
    }

    /** Kasir hanya melihat angka dari transaksinya sendiri. */
    private function scope(Request $request): ?User
    {
        return $request->user()->hasPermission('transactions.view_all') ? null : $request->user();
    }
}
