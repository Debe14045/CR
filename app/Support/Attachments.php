<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Lampiran CR dan invoice. Disimpan di disk privat (storage/app/private) dan hanya disajikan lewat
 * route yang lebih dulu memeriksa policy `view` pada CR-nya.
 */
class Attachments
{
    public const DISK = 'local';

    /** Lokasi lama. Masih dibaca sampai `php artisan lampiran:pindah-privat --jalankan` dijalankan. */
    public const LEGACY_DISK = 'public';

    public static function store(UploadedFile $file, string $folder): string
    {
        return $file->store($folder, self::DISK);
    }

    /** Null bila berkas belum diunggah atau hilang. Pemanggil wajib memeriksa hak akses lebih dulu. */
    public static function response(?string $path): ?StreamedResponse
    {
        foreach ([self::DISK, self::LEGACY_DISK] as $disk) {
            if ($path && Storage::disk($disk)->exists($path)) {
                return Storage::disk($disk)->response($path, null, ['Cache-Control' => 'private, no-store']);
            }
        }

        return null;
    }

    /** @param array<string> $paths */
    public static function delete(array $paths): void
    {
        foreach ([self::DISK, self::LEGACY_DISK] as $disk) {
            Storage::disk($disk)->delete($paths);
        }
    }
}
