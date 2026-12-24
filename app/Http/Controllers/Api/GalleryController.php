<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\GalleryImage;
use App\Support\ImageStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GalleryController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => GalleryImage::latest('id')->get()->map(self::present(...))]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'image' => ImageStorage::RULES,
            'caption' => ['nullable', 'string', 'max:150'],
            'category' => ['required', Rule::in(GalleryImage::CATEGORIES)],
        ]);

        $image = GalleryImage::create([
            'path' => ImageStorage::replace($request->file('image'), 'gallery'),
            'caption' => $data['caption'] ?? null,
            'category' => $data['category'],
        ]);
        ActivityLog::record('gallery.create', 'Menambah foto galeri', $image);

        return response()->json(['data' => self::present($image), 'message' => 'Foto ditambahkan.'], 201);
    }

    public function destroy(GalleryImage $galleryImage): JsonResponse
    {
        $galleryImage->delete();
        ImageStorage::delete($galleryImage->path);
        ActivityLog::record('gallery.delete', 'Menghapus foto galeri', $galleryImage);

        return response()->json(['message' => 'Foto dihapus.']);
    }

    private static function present(GalleryImage $image): array
    {
        return ['id' => $image->id, 'url' => ImageStorage::url($image->path), 'caption' => $image->caption, 'category' => $image->category];
    }
}
