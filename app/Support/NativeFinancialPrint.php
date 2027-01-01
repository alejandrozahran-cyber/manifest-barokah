<?php

namespace App\Support;

/** Offline print assets: only known document logo and a record's own stored signature. */
class NativeFinancialPrint
{
    public function logo(): string
    {
        $uri = $this->image(public_path('images/logo-barokah-invoice.jpg'), public_path('images'));
        abort_if($uri === '', 422, 'Logo invoice belum tersedia. Hubungi Admin.');

        return $uri;
    }

    public function signature(?string $path): string
    {
        if ($path === 'private-default/tanda-tangan-syifa.jpg' || $path === 'images/tanda-tangan-syifa.jpg') {
            return $this->image(resource_path('private/tanda-tangan-syifa.jpg'), resource_path('private'));
        }
        if (preg_match('#\Aprivate/signatures/([a-zA-Z0-9_-]+\.(?:jpe?g|png|webp))\z#i', (string) $path, $m)) {
            return $this->image(storage_path('app/private/signatures/'.$m[1]), storage_path('app/private/signatures'));
        }
        if (preg_match('#\Aimages/signatures/([a-zA-Z0-9_-]+\.(?:jpe?g|png|webp))\z#i', (string) $path, $m)) {
            return $this->image(public_path('images/signatures/'.$m[1]), public_path('images/signatures'));
        }

        return '';
    }

    private function image(string $path, string $directory): string
    {
        $root = realpath($directory);
        $real = realpath($path);
        if ($root === false || $real === false || dirname($real) !== $root || ! is_file($real) || is_link($path)) {
            return '';
        }
        $size = filesize($real);
        $info = @getimagesize($real);
        $mime = $info['mime'] ?? '';
        if ($size === false || $size > 4 * 1024 * 1024 || $info === false || ! isset(SecureImageUpload::ALLOWED[$mime]) || $info[0] * $info[1] > 12_000_000) {
            return '';
        }
        $bytes = file_get_contents($real);

        return is_string($bytes) && strlen($bytes) === $size ? 'data:'.$mime.';base64,'.base64_encode($bytes) : '';
    }
}
