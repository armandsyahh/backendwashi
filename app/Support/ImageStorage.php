<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

final class ImageStorage
{
    public const RULES = ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'];

    /** Menyimpan gambar baru dan menghapus gambar lama. */
    public static function replace(UploadedFile $file, string $directory, ?string $oldPath = null): string
    {
        $path = $file->store($directory, 'public');
        self::delete($oldPath);

        return $path;
    }

    public static function delete(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete($path);
        }
    }

    /** URL relatif; frontend meneruskan /storage/* ke backend. */
    public static function url(?string $path): ?string
    {
        return $path ? "/storage/{$path}" : null;
    }
}
