<?php

namespace App\Support;

/** APK produksi yang disetujui pengelola. Tidak ada nama file dari request. */
final class StaffAndroidRelease
{
    private const MAX_BYTES = 200 * 1024 * 1024;

    private const CHUNK_BYTES = 1024 * 1024;

    /** @return array{version:string, version_code:int, size:int, sha256:string, signer_sha256:string, commit:string}|null */
    private function approvedMetadata(): ?array
    {
        if (config('staff_android.enabled') !== true) {
            return null;
        }

        $version = config('staff_android.version');
        $rawCode = config('staff_android.version_code');
        $rawSize = config('staff_android.size');
        if ((! is_int($rawCode) && ! is_string($rawCode)) || ! preg_match('/\A[1-9][0-9]{0,9}\z/D', (string) $rawCode)
            || (! is_int($rawSize) && ! is_string($rawSize)) || ! preg_match('/\A[1-9][0-9]{0,8}\z/D', (string) $rawSize)) {
            return null;
        }

        $versionCode = filter_var($rawCode, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 2100000000],
        ]);
        $size = filter_var($rawSize, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 4, 'max_range' => self::MAX_BYTES],
        ]);
        $sha = config('staff_android.sha256');
        $signer = config('staff_android.signer_sha256');
        $commit = config('staff_android.commit');
        if (! is_string($version) || ! preg_match('/\A[0-9]{1,5}\.[0-9]{1,5}\.[0-9]{1,5}\z/D', $version)
            || $versionCode === false || $size === false
            || ! is_string($sha) || ! preg_match('/\A[a-f0-9]{64}\z/D', $sha)
            || ! is_string($signer) || ! preg_match('/\A[a-f0-9]{64}\z/D', $signer) || $signer === str_repeat('0', 64)
            || ! is_string($commit) || ! preg_match('/\A[a-f0-9]{40}\z/D', $commit) || $commit === str_repeat('0', 40)) {
            return null;
        }

        return [
            'version' => $version,
            'version_code' => $versionCode,
            'size' => $size,
            'sha256' => $sha,
            'signer_sha256' => $signer,
            'commit' => $commit,
        ];
    }

    /** Hanya folder privat di samping root aplikasi Manifest, bukan di dalam webroot. */
    private function privateDirectory(): ?string
    {
        $configured = config('staff_android.directory');
        if (! is_string($configured) || $configured === '' || str_contains($configured, "\0")) {
            return null;
        }

        $directory = rtrim($configured, DIRECTORY_SEPARATOR);
        clearstatcache(true, $directory);
        $base = realpath(base_path());
        $public = realpath(public_path());
        if ($base === false || $public === false
            || realpath($directory) !== $directory || ! is_dir($directory) || is_link($directory)
            || ! is_writable($directory)
            || dirname($directory) !== dirname($base) || $directory === $base
            || $directory === $public
            || str_starts_with($directory, $public.DIRECTORY_SEPARATOR)
            || str_starts_with($public, $directory.DIRECTORY_SEPARATOR)) {
            return null;
        }

        $permissions = @fileperms($directory);
        if ($permissions === false || (PHP_OS_FAMILY !== 'Windows' && ($permissions & 0077) !== 0)) {
            return null;
        }

        return $directory;
    }

    /**
     * Snapshot dibuat atomik di folder rilis milik akun Manifest sendiri.
     * Jika tempnam fallback ke folder lain, jangan tulis satu byte pun.
     * Nama dihapus sebelum penyalinan; handle tetap dapat dibaca pada
     * Linux/POSIX dan data hilang ketika ditutup/worker selesai.
     *
     * @return resource|null
     */
    private function privateSnapshot(string $directory)
    {
        $path = @tempnam($directory, '.download-');
        if ($path === false) {
            return null;
        }
        if (dirname($path) !== $directory || realpath($path) !== $path || ! @chmod($path, 0600)) {
            @unlink($path);

            return null;
        }

        $stream = @fopen($path, 'r+b');
        if ($stream === false) {
            @unlink($path);

            return null;
        }
        if (! @unlink($path)) {
            fclose($stream);
            @unlink($path);

            return null;
        }

        return $stream;
    }

    /**
     * Verifikasi SHA-256 persis, ukuran, dan header ZIP. Tanda tangan
     * diverifikasi apksigner SEBELUM pengelola mengaktifkan metadata.
     * Untuk unduh, salin byte sambil hash ke file sementara privat:
     * respons selalu memakai snapshot terverifikasi, bukan membuka ulang
     * path yang bisa berubah antara verifikasi dan pengiriman.
     *
     * @return array{version:string, version_code:int, size:int, sha256:string, signer_sha256:string, commit:string, stream:resource|null}|null
     */
    public function verified(bool $forDownload = false): ?array
    {
        $release = $this->approvedMetadata();
        if ($release === null) {
            return null;
        }
        $directory = $this->privateDirectory();
        if ($directory === null) {
            return null;
        }

        $path = $directory.DIRECTORY_SEPARATOR.'my-team-barokah-'.$release['version_code'].'.apk';
        clearstatcache(true, $path);
        $entry = @lstat($path);
        if ($entry === false || ! is_file($path) || is_link($path) || realpath($path) !== $path
            || ($entry['mode'] & 0170000) !== 0100000 || $entry['nlink'] !== 1
            || $entry['size'] !== $release['size']
            || (PHP_OS_FAMILY !== 'Windows' && ($entry['mode'] & 0077) !== 0)) {
            return null;
        }

        $source = @fopen($path, 'rb');
        if ($source === false) {
            return null;
        }

        $snapshot = null;
        try {
            $stat = fstat($source);
            if ($stat === false || $stat['ino'] !== $entry['ino'] || $stat['dev'] !== $entry['dev']
                || ($stat['mode'] & 0170000) !== 0100000 || $stat['nlink'] !== 1
                || $stat['size'] !== $release['size']
                || (PHP_OS_FAMILY !== 'Windows' && ($stat['mode'] & 0077) !== 0)) {
                return null;
            }

            if ($forDownload) {
                $snapshot = $this->privateSnapshot($directory);
                if ($snapshot === null) {
                    return null;
                }
            }

            $hash = hash_init('sha256');
            $remaining = $release['size'];
            $first = true;
            while ($remaining > 0) {
                $bytes = @fread($source, min($remaining, self::CHUNK_BYTES));
                if ($bytes === false || $bytes === '') {
                    return null;
                }
                if ($first && ! str_starts_with($bytes, "PK\x03\x04")) {
                    return null;
                }
                $first = false;
                hash_update($hash, $bytes);
                $remaining -= strlen($bytes);
                if (is_resource($snapshot) && @fwrite($snapshot, $bytes) !== strlen($bytes)) {
                    return null;
                }
            }

            // Jangan menerima file yang bertambah panjang saat dibaca.
            if (@fread($source, 1) !== '' || ! feof($source)
                || ! hash_equals($release['sha256'], hash_final($hash))) {
                return null;
            }
            if (is_resource($snapshot) && (! @fflush($snapshot) || ! rewind($snapshot))) {
                return null;
            }

            $result = $release + ['stream' => $snapshot];
            $snapshot = null; // kepemilikan handle berpindah ke controller

            return $result;
        } finally {
            fclose($source);
            if (is_resource($snapshot)) {
                fclose($snapshot);
            }
        }
    }
}
