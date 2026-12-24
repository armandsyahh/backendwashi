<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Http\Resources\TransactionResource;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Support\PlateNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    private const SORTABLE = ['name', 'total_transactions', 'total_spent', 'last_visit_at'];

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(self::SORTABLE)],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $customers = Customer::query()
            ->withCount('paidTransactions as total_transactions')
            ->withSum('paidTransactions as total_spent', 'total')
            ->withMax('paidTransactions as last_visit_at', 'paid_at')
            ->when($data['search'] ?? null, fn ($q, string $search) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")
                ->orWhere('plate_number', 'like', '%'.(PlateNumber::normalize($search) ?? $search).'%')))
            ->orderBy($data['sort'] ?? 'name', $data['direction'] ?? 'asc')
            ->orderBy('id')
            ->paginate($data['per_page'] ?? 10);

        return response()->json([
            'data' => CustomerResource::collection($customers->items()),
            'meta' => ['page' => $customers->currentPage(), 'per_page' => $customers->perPage(), 'total' => $customers->total(), 'last_page' => $customers->lastPage()],
        ]);
    }

    public function store(CustomerRequest $request): JsonResponse
    {
        $customer = Customer::create($request->validated());
        ActivityLog::record('customer.create', "Menambah pelanggan {$customer->name}", $customer);

        return response()->json(['data' => new CustomerResource($customer), 'message' => 'Pelanggan ditambahkan.'], 201);
    }

    public function update(CustomerRequest $request, Customer $customer): JsonResponse
    {
        $customer->update($request->validated());
        ActivityLog::record('customer.update', "Mengubah pelanggan {$customer->name}", $customer);

        return response()->json(['data' => new CustomerResource($customer), 'message' => 'Pelanggan diperbarui.']);
    }

    public function destroy(Customer $customer): JsonResponse
    {
        $customer->delete();
        ActivityLog::record('customer.delete', "Menghapus pelanggan {$customer->name}", $customer);

        return response()->json(['message' => 'Pelanggan dihapus.']);
    }

    public function transactions(Request $request, Customer $customer): JsonResponse
    {
        $transactions = $customer->transactions()
            ->visibleTo($request->user())
            ->with(TransactionResource::RELATIONS)
            ->latest('id')->limit(50)->get();

        return response()->json(['data' => TransactionResource::collection($transactions)]);
    }
}
