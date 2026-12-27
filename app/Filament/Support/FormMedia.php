<?php

namespace App\Filament\Support;

use App\Models\MediaFile;
use App\Services\MediaFileService;
use Illuminate\Support\Facades\Storage;

/**
 * Bridges Filament FileUpload state (a stored path) to media_files rows
 * (spec §4.13). Re-selecting the same file never creates a duplicate row —
 * that would discard the cached Telegram file_id.
 */
class FormMedia
{
    public static function resolveMediaFileId(?string $uploadedPath, ?MediaFile $current): ?int
    {
        if ($uploadedPath === null || $uploadedPath === '') {
            return null;
        }

        if ($current !== null && $current->path === $uploadedPath) {
            return $current->id;
        }

        return app(MediaFileService::class)->register($uploadedPath)->id;
    }

    /** A link an admin's browser can show, or null for non-images and missing files. */
    public static function previewUrl(string $path): ?string
    {
        $disk = Storage::disk();

        if (! $disk->exists($path) || ! str_starts_with((string) $disk->mimeType($path), 'image/')) {
            return null;
        }

        return $disk->temporaryUrl($path, now()->addMinutes(30));
    }
}
