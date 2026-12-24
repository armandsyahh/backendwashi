<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTransactionRequest;
use App\Http\Resources\TransactionResource;
use App\Models\Transaction;
use App\Services\TransactionService;
use App\Support\Csv;
use App\Support\PlateNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TransactionController extends Controller
{
    private const SORTABLE = ['invoice_number', 'created_at', 'total', 'status', 'plate_number'];

    public function __construct(private readonly TransactionService $transactions) {}

    public function index(Request $request): JsonResponse
    {
        $page = $this->filtered($request)
            ->with(TransactionResource::RELATIONS)
            ->paginate($request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:100']])['per_page'] ?? 10);

        return response()->json([
            'data' => TransactionResource::collection($page->items()),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(Transaction $transaction): JsonResponse
    {
        return $this->respond($transaction);
    }

    public function store(StoreTransactionRequest $request): JsonResponse
    {
        $transaction = $this->transactions->create($request->user(), $request->validated());

        return $this->respond($transaction, $transaction->wasRecentlyCreated ? 201 : 200);
    }

    public function confirm(Request $request, Transaction $transaction): JsonResponse
    {
        $data = $request->validate(['reference' => ['nullable', 'string', 'max:100']]);

        return $this->respond($this->transactions->confirmPayment($transaction, $request->user(), $data['reference'] ?? null));
    }

    public function cancel(Request $request, Transaction $transaction): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:200']]);

        return $this->respond($this->transactions->cancel($transaction, $request->user(), $data['reason']));
    }

    /** CSV berisi seluruh hasil filter, bukan hanya halaman yang tampil. */
    public function export(Request $request): StreamedResponse
    {
        $query = $this->filtered($request)->with(TransactionResource::RELATIONS);
        $labels = ['pending' => 'Menunggu Pembayaran', 'paid' => 'Lunas', 'cancelled' => 'Dibatalkan'];

        return Csv::download('transaksi-washiwashi-'.now()->format('Ymd-His').'.csv',
            ['Invoice', 'Tanggal', 'Plat Nomor', 'Pelanggan', 'Layanan', 'Total', 'Metode', 'Uang Diterima', 'Kembalian', 'Kasir', 'Status', 'Catatan', 'Alasan Batal'],
            (function () use ($query, $labels) {
                foreach ($query->lazy(500) as $t) {
                    yield [
                        $t->invoice_number, $t->created_at->format('Y-m-d H:i'), $t->plate_number, $t->customer?->name,
                        $t->items->map(fn ($i) => "{$i->service_name} x{$i->quantity}")->join('; '),
                        $t->total, $t->paymentMethod->name, $t->cash_received, $t->change_amount,
                        $t->cashier->name, $labels[$t->status], $t->note, $t->cancel_reason,
                    ];
                }
            })());
    }

    private function filtered(Request $request): Builder
    {
        $f = $request->validate([
            'search' => ['nullable', 'string', 'max:50'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'service_id' => ['nullable', 'integer'],
            'payment_method' => ['nullable', 'string', 'max:20'],
            'status' => ['nullable', Rule::in(Transaction::STATUSES)],
            'sort' => ['nullable', Rule::in(self::SORTABLE)],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        return Transaction::query()
            ->visibleTo($request->user())
            ->when($f['search'] ?? null, fn (Builder $q, string $search) => $q->where(fn (Builder $w) => $w
                ->where('invoice_number', 'like', "%{$search}%")
                ->orWhere('plate_number', 'like', "%{$search}%")
                ->orWhere('plate_number', 'like', '%'.(PlateNumber::normalize($search) ?? $search).'%')))
            ->when($f['date_from'] ?? null, fn (Builder $q, string $date) => $q->where('created_at', '>=', Carbon::parse($date)->startOfDay()))
            ->when($f['date_to'] ?? null, fn (Builder $q, string $date) => $q->where('created_at', '<=', Carbon::parse($date)->endOfDay()))
            ->when($f['service_id'] ?? null, fn (Builder $q, $id) => $q->whereHas('items', fn (Builder $i) => $i->where('service_id', $id)))
            ->when($f['payment_method'] ?? null, fn (Builder $q, string $code) => $q->whereHas('paymentMethod', fn (Builder $m) => $m->where('code', $code)))
            ->when($f['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->orderBy($f['sort'] ?? 'created_at', $f['direction'] ?? 'desc')
            ->orderByDesc('id');
    }

    private function respond(Transaction $transaction, int $status = 200): JsonResponse
    {
        return response()->json(['data' => new TransactionResource($transaction->load(TransactionResource::RELATIONS))], $status);
    }
}
