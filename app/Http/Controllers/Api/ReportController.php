<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    public function daily(Request $request): JsonResponse
    {
        $date = $this->date($request, 'date');

        return $this->respond($this->reports->build($date, $date), $date, $date);
    }

    /** `date` boleh hari apa saja dalam minggu yang diinginkan (Senin–Minggu). */
    public function weekly(Request $request): JsonResponse
    {
        $date = $this->date($request, 'date');
        $start = $date->startOfWeek();
        $end = $date->endOfWeek()->startOfDay();

        return $this->respond($this->reports->build($start, $end), $start, $end);
    }

    public function monthly(Request $request): JsonResponse
    {
        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = isset($data['month']) ? CarbonImmutable::parse($data['month'].'-01') : CarbonImmutable::today()->startOfMonth();

        return $this->respond($this->reports->monthly($month), $month, $month->endOfMonth());
    }

    public function range(Request $request): JsonResponse
    {
        $data = $request->validate([
            'start' => ['required', 'date_format:Y-m-d'],
            'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start'],
        ]);
        $start = CarbonImmutable::parse($data['start']);
        $end = CarbonImmutable::parse($data['end']);

        if ($start->diffInDays($end) > 366) {
            throw ValidationException::withMessages(['end' => 'Rentang tanggal maksimal 1 tahun.']);
        }

        return $this->respond($this->reports->build($start, $end), $start, $end);
    }

    private function date(Request $request, string $key): CarbonImmutable
    {
        $data = $request->validate([$key => ['nullable', 'date_format:Y-m-d']]);

        return isset($data[$key]) ? CarbonImmutable::parse($data[$key]) : CarbonImmutable::today();
    }

    private function respond(array $report, CarbonImmutable $start, CarbonImmutable $end): JsonResponse
    {
        // Pembelian (PO) dikirim di kunci terpisah agar tidak tercampur dengan pendapatan.
        return response()->json(['data' => [...$report, 'purchases' => $this->reports->purchases($start, $end)]]);
    }
}
