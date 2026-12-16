<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Penyimpanan upload gambar yang aman:
 * - jenis file ditentukan dari isi file (getimagesize/MIME server),
 *   BUKAN dari nama/ekstensi kiriman klien;
 * - hanya JPEG/PNG/WebP yang benar-benar gambar yang diterima
 *   (SVG, script, dan polyglot ditolak);
 * - nama file acak (UUID) dengan ekstensi dari MIME server.
 */
class SecureImageUpload
{
    /** MIME server yang diizinkan => ekstensi file akhir. */
    public const ALLOWED = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public const MAX_DIMENSION = 8000;

    /**
     * Validasi isi file lalu pindahkan ke $directory.
     * Mengembalikan nama file akhir (acak + ekstensi dari MIME).
     */
    public static function store(UploadedFile $file, string $directory, string $field = 'photo'): string
    {
        $path = $file->getRealPath();
        $info = $path ? @getimagesize($path) : false;
        $mime = $info['mime'] ?? null;

        if (! $info || ! isset(self::ALLOWED[$mime])) {
            throw ValidationException::withMessages([
                $field => 'File harus berupa gambar JPG, PNG, atau WebP yang valid.',
            ]);
        }
        if ($info[0] > self::MAX_DIMENSION || $info[1] > self::MAX_DIMENSION) {
            throw ValidationException::withMessages([
                $field => 'Ukuran gambar maksimal '.self::MAX_DIMENSION.'x'.self::MAX_DIMENSION.' piksel.',
            ]);
        }

        if (! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        $name = Str::uuid().'.'.self::ALLOWED[$mime];
        $file->move($directory, $name);

        return $name;
    }

    /** Aturan validasi Laravel pendamping (MIME server, bukan ekstensi). */
    public static function rules(int $maxKilobytes): array
    {
        return [
            'nullable', 'file',
            'mimetypes:'.implode(',', array_keys(self::ALLOWED)),
            'max:'.$maxKilobytes,
            'dimensions:max_width='.self::MAX_DIMENSION.',max_height='.self::MAX_DIMENSION,
        ];
    }
}
