<?php

namespace App\Support;

/** Self-contained HTML for Android's offline, script-disabled PrintManager. */
class GuidebookNativePrint
{
    private const FIXED = [
        'images/guidebook-fixed/about.jpg',
        'images/guidebook-fixed/doa1.jpg',
        'images/guidebook-fixed/doa2.jpg',
        'images/guidebook-fixed/tatib.jpg',
        'images/guidebook-fixed/back.jpg',
    ];

    private const MAX_IMAGE_BYTES = 5 * 1024 * 1024;

    // Data URI adds ~33%; reserve space for HTML/CSS, stay below app limit.
    private const MAX_IMAGE_TOTAL = 8 * 1024 * 1024;

    private int $imageBytes = 0;

    private int $imagePixels = 0;

    public function image(?string $relative): string
    {
        if ($relative === null || $relative === '') {
            return '';
        }
        // Do not read arbitrary paths or accept a URL from a stored record.
        $photoAllowed = preg_match('#\Aimages/guidebooks/[a-zA-Z0-9_-]+\.(?:jpe?g|png|webp)\z#i', $relative);
        abort_unless(in_array($relative, self::FIXED, true) || $photoAllowed, 422,
            'Foto panduan tidak valid. Periksa foto di buku panduan.');

        $wantedDirectory = dirname(public_path($relative));
        $directory = realpath($wantedDirectory);
        $public = realpath(public_path());
        $full = realpath(public_path($relative));
        abort_unless($public !== false && $directory !== false && $full !== false
            && $directory === $public.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, dirname($relative))
            && dirname($full) === $directory && is_file($full) && is_readable($full), 422,
            'Aset foto panduan belum tersedia. Periksa aset buku panduan.');

        $size = filesize($full);
        abort_unless($size !== false && $size <= self::MAX_IMAGE_BYTES
            && $this->imageBytes + $size <= self::MAX_IMAGE_TOTAL, 413,
            'Foto panduan terlalu besar untuk cetak di HP. Perkecil foto atau gunakan DOCX.');
        $info = @getimagesize($full);
        $mime = $info['mime'] ?? null;
        abort_unless($info !== false && isset(SecureImageUpload::ALLOWED[$mime]), 422,
            'Foto panduan tidak valid. Periksa foto di buku panduan.');
        $pixels = ($info[0] ?? 0) * ($info[1] ?? 0);
        abort_unless($pixels > 0 && $pixels <= 12_000_000
            && $this->imagePixels + $pixels <= 24_000_000, 413,
            'Resolusi foto terlalu besar untuk cetak di HP. Perkecil foto atau gunakan DOCX.');
        $bytes = file_get_contents($full);
        abort_unless(is_string($bytes) && strlen($bytes) === $size, 422,
            'Aset foto panduan tidak dapat dibaca.');
        $this->imageBytes += $size;
        $this->imagePixels += $pixels;

        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    public function css(): string
    {
        $path = public_path('css/guidebook-bg.css');
        abort_unless(is_file($path) && filesize($path) <= 256 * 1024, 422,
            'Latar panduan belum tersedia.');
        $css = file_get_contents($path);
        abort_unless(is_string($css), 422, 'Latar panduan belum tersedia.');

        return $css;
    }
}
