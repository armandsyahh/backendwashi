<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ServiceResource;
use App\Models\GalleryImage;
use App\Models\Service;
use App\Services\SettingsService;
use App\Support\ImageStorage;
use Illuminate\Http\JsonResponse;

class PublicController extends Controller
{
    public function site(SettingsService $settings): JsonResponse
    {
        return response()->json(['data' => [
            'business' => SettingController::present($settings->get('business')),
            'operational' => $settings->get('operational'),
            'website' => $settings->get('website'),
            'gallery' => GalleryImage::latest('id')->get()->map(fn (GalleryImage $image) => [
                'id' => $image->id,
                'url' => ImageStorage::url($image->path),
                'caption' => $image->caption,
                'category' => $image->category,
            ]),
        ]]);
    }

    public function services(): JsonResponse
    {
        $services = Service::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();

        return response()->json(['data' => ServiceResource::collection($services)]);
    }
}
