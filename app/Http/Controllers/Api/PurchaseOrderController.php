<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PurchaseOrderRequest;
use App\Http\Resources\PurchaseOrderResource;
use App\Models\ActivityLog;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PurchaseOrderController extends Controller
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function index(): JsonResponse
    {
        $orders = PurchaseOrder::with(['supplier', 'items'])
            ->orderByRaw('CASE WHEN completed_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('due_date')->orderBy('id')->get();

        return response()->json(['data' => PurchaseOrderResource::collection($orders)]);
    }

    public function suppliers(): JsonResponse
    {
        return response()->json(['data' => Supplier::orderBy('name')->get(['id', 'name', 'phone'])]);
    }

    public function store(PurchaseOrderRequest $request): JsonResponse
    {
        $po = $this->save(new PurchaseOrder(['created_by' => $request->user()->id]), $request->validated());
        ActivityLog::record('po.create', "Membuat PO {$po->po_number}", $po, ['total' => $po->total]);

        return $this->respond($po, 'Purchase Order dibuat.', 201);
    }

    public function update(PurchaseOrderRequest $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $po = $this->save($purchaseOrder, $request->validated());
        ActivityLog::record('po.update', "Mengubah PO {$po->po_number}", $po, ['total' => $po->total]);

        return $this->respond($po, 'Purchase Order diperbarui.');
    }

    public function updateStatus(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $completed = $request->validate(['completed' => ['required', 'boolean']])['completed'];
        $purchaseOrder->update(['completed_at' => $completed ? now() : null]);
        $this->notifications->forgetPurchaseOrder($purchaseOrder);
        ActivityLog::record('po.status', ($completed ? 'Menyelesaikan' : 'Membuka kembali')." PO {$purchaseOrder->po_number}", $purchaseOrder);

        return $this->respond($purchaseOrder, $completed ? 'PO ditandai selesai.' : 'PO dibuka kembali.');
    }

    public function destroy(PurchaseOrder $purchaseOrder): JsonResponse
    {
        $purchaseOrder->delete();
        $this->notifications->forgetPurchaseOrder($purchaseOrder);
        ActivityLog::record('po.delete', "Menghapus PO {$purchaseOrder->po_number}", $purchaseOrder);

        return response()->json(['message' => 'Purchase Order dihapus.']);
    }

    private function save(PurchaseOrder $po, array $data): PurchaseOrder
    {
        $items = array_map(fn (array $item) => [
            'name' => $item['name'],
            'quantity' => (int) $item['quantity'],
            'unit_price' => (int) $item['unit_price'],
            'subtotal' => $item['quantity'] * $item['unit_price'],
        ], $data['items']);

        DB::transaction(function () use ($po, $data, $items) {
            $po->fill([
                'supplier_id' => Supplier::firstOrCreate(['name' => trim($data['supplier_name'])])->id,
                'order_date' => $data['order_date'],
                'due_date' => $data['due_date'],
                'description' => $data['description'] ?? null,
                'note' => $data['note'] ?? null,
                'total' => array_sum(array_column($items, 'subtotal')),
                'po_number' => ($data['po_number'] ?? null) ?: ($po->exists ? $po->po_number : $this->nextNumber($data['order_date'])),
            ])->save();

            $po->items()->delete();
            $po->items()->createMany($items);
        }, 3);

        // Jatuh tempo mungkin berubah: hapus peringatan lama, buat ulang bila perlu.
        $this->notifications->forgetPurchaseOrder($po);

        return $po->unsetRelations();
    }

    private function nextNumber(string $orderDate): string
    {
        $prefix = 'PO-'.date('Ym', strtotime($orderDate)).'-';
        $last = PurchaseOrder::withTrashed()->where('po_number', 'like', "{$prefix}%")->lockForUpdate()->pluck('po_number')
            ->map(fn (string $number) => (int) substr($number, strlen($prefix)))->max();

        return $prefix.str_pad((string) ($last + 1), 3, '0', STR_PAD_LEFT);
    }

    private function respond(PurchaseOrder $po, string $message, int $status = 200): JsonResponse
    {
        return response()->json(['data' => new PurchaseOrderResource($po->load(['supplier', 'items'])), 'message' => $message], $status);
    }
}
