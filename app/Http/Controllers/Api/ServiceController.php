<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ServiceRequest;
use App\Http\Resources\ServiceResource;
use App\Models\ActivityLog;
use App\Models\Service;
use App\Support\ImageStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ServiceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $services = Service::query()
            ->when($request->boolean('active'), fn ($q) => $q->where('is_active', true))
            ->orderBy('sort_order')->orderBy('id')->get();

        return response()->json(['data' => ServiceResource::collection($services)]);
    }

    public function store(ServiceRequest $request): JsonResponse
    {
        $service = Service::create([...$request->validated(), 'sort_order' => (int) Service::max('sort_order') + 1]);
        ActivityLog::record('service.create', "Menambah layanan {$service->name}", $service, ['price' => $service->price]);

        return response()->json(['data' => new ServiceResource($service->refresh()), 'message' => 'Layanan ditambahkan.'], 201);
    }

    public function update(ServiceRequest $request, Service $service): JsonResponse
    {
        $before = $service->only(['name', 'price', 'is_active']);
        $service->update($request->validated());
        ActivityLog::record('service.update', "Mengubah layanan {$service->name}", $service, [
            'before' => $before,
            'after' => $service->only(['name', 'price', 'is_active']),
        ]);

        return response()->json(['data' => new ServiceResource($service), 'message' => 'Layanan diperbarui.']);
    }

    /** Soft delete: riwayat transaksi tetap utuh. */
    public function destroy(Service $service): JsonResponse
    {
        $service->delete();
        ActivityLog::record('service.delete', "Menghapus layanan {$service->name}", $service);

        return response()->json(['message' => 'Layanan dihapus.']);
    }

    public function uploadImage(Request $request, Service $service): JsonResponse
    {
        $request->validate(['image' => ImageStorage::RULES]);
        $service->update(['image_path' => ImageStorage::replace($request->file('image'), 'services', $service->image_path)]);

        return response()->json(['data' => new ServiceResource($service), 'message' => 'Foto layanan diperbarui.']);
    }
}
