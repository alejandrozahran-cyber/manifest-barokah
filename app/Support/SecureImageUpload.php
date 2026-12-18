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
 * - nama file acak (UUID) dengan ekstensi dari MIME server;
 * - metadata EXIF/GPS/komentar dibersihkan sebelum disimpan
 *   (re-encode GD bila tersedia, selain itu strip segmen/chunk
 *   metadata JPEG/PNG/WebP secara manual).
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
        $target = $directory.DIRECTORY_SEPARATOR.$name;
        $bytes = file_get_contents($path);
        $clean = $bytes !== false ? self::stripMetadata($bytes, $mime) : null;
        // Metadata tidak bisa dibersihkan = tolak. TIDAK ada fallback
        // menyimpan file asli (EXIF/GPS tidak boleh ikut tersimpan).
        if ($clean === null || file_put_contents($target, $clean) === false) {
            @unlink($target);
            throw ValidationException::withMessages([
                $field => 'Gambar tidak bisa diproses dengan aman; coba ekspor ulang gambarnya lalu upload lagi.',
            ]);
        }

        return $name;
    }

    /**
     * Bersihkan metadata (EXIF/GPS/XMP/komentar) dari byte gambar.
     * Mengembalikan byte bersih, atau null bila tidak bisa diproses
     * (pemanggil MENOLAK upload, bukan menyimpan file apa adanya).
     */
    public static function stripMetadata(string $bytes, string $mime): ?string
    {
        // GD: decode + encode ulang membuang semua metadata.
        if (function_exists('imagecreatefromstring')) {
            $image = @imagecreatefromstring($bytes);
            if ($image !== false) {
                if ($mime !== 'image/jpeg') {
                    imagealphablending($image, false);
                    imagesavealpha($image, true);
                }
                ob_start();
                $ok = match ($mime) {
                    'image/jpeg' => imagejpeg($image, null, 90),
                    'image/png' => imagepng($image),
                    'image/webp' => function_exists('imagewebp') && imagewebp($image, null, 90),
                    default => false,
                };
                $encoded = ob_get_clean();
                imagedestroy($image);
                if ($ok && is_string($encoded) && $encoded !== '') {
                    return $encoded;
                }
            }
        }

        return match ($mime) {
            'image/jpeg' => self::stripJpegMetadata($bytes),
            'image/png' => self::stripPngMetadata($bytes),
            'image/webp' => self::stripWebpMetadata($bytes),
            default => null,
        };
    }

    /** Buang segmen APP1 (EXIF/XMP) & COM dari JPEG, sisanya utuh. */
    private static function stripJpegMetadata(string $bytes): ?string
    {
        if (! str_starts_with($bytes, "\xFF\xD8")) {
            return null;
        }
        $out = "\xFF\xD8";
        $pos = 2;
        $len = strlen($bytes);
        while ($pos + 4 <= $len) {
            if ($bytes[$pos] !== "\xFF") {
                return null; // struktur tidak dikenal: jangan rusak file
            }
            $marker = ord($bytes[$pos + 1]);
            if ($marker === 0xDA) { // SOS: sisa data scan apa adanya
                return $out.substr($bytes, $pos);
            }
            $segLen = (ord($bytes[$pos + 2]) << 8) + ord($bytes[$pos + 3]);
            if ($segLen < 2 || $pos + 2 + $segLen > $len) {
                return null;
            }
            // APP1 (EXIF/XMP) dan COM (komentar) dibuang; APP0 (JFIF) tetap.
            if ($marker !== 0xE1 && $marker !== 0xFE) {
                $out .= substr($bytes, $pos, 2 + $segLen);
            }
            $pos += 2 + $segLen;
        }

        return null;
    }

    /** Buang chunk teks/EXIF dari PNG (tEXt, iTXt, zTXt, eXIf, tIME). */
    private static function stripPngMetadata(string $bytes): ?string
    {
        $signature = "\x89PNG\r\n\x1a\n";
        if (! str_starts_with($bytes, $signature)) {
            return null;
        }
        $drop = ['tEXt' => true, 'iTXt' => true, 'zTXt' => true, 'eXIf' => true, 'tIME' => true];
        $out = $signature;
        $pos = strlen($signature);
        $len = strlen($bytes);
        while ($pos + 12 <= $len) {
            $chunkLen = unpack('N', substr($bytes, $pos, 4))[1];
            $type = substr($bytes, $pos + 4, 4);
            $total = 12 + $chunkLen;
            if ($pos + $total > $len) {
                return null;
            }
            if (! isset($drop[$type])) {
                $out .= substr($bytes, $pos, $total);
            }
            $pos += $total;
            if ($type === 'IEND') {
                return $out;
            }
        }

        return null;
    }

    /** Buang chunk EXIF/XMP dari WebP (RIFF), perbaiki ukuran RIFF. */
    private static function stripWebpMetadata(string $bytes): ?string
    {
        if (strlen($bytes) < 12 || substr($bytes, 0, 4) !== 'RIFF'
            || substr($bytes, 8, 4) !== 'WEBP') {
            return null;
        }
        $out = '';
        $pos = 12;
        $len = strlen($bytes);
        while ($pos + 8 <= $len) {
            $type = substr($bytes, $pos, 4);
            $chunkLen = unpack('V', substr($bytes, $pos + 4, 4))[1];
            $total = 8 + $chunkLen + ($chunkLen % 2);
            if ($pos + $total > $len) {
                return null;
            }
            if ($type !== 'EXIF' && $type !== 'XMP ') {
                $out .= substr($bytes, $pos, $total);
            }
            $pos += $total;
        }
        if ($pos !== $len) {
            return null;
        }

        return 'RIFF'.pack('V', 4 + strlen($out)).'WEBP'.$out;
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
