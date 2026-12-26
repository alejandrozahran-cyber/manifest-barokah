<?php

namespace App\Support;

use App\Models\IdempotencyKey;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Guard mutasi dobel:
 * - API: header "Idempotency-Key". Kunci DIKLAIM dulu (baris
 *   reservasi response_status=0, unique user+scope+key) sebelum
 *   mutasi jalan, jadi dua request bersamaan dengan kunci sama
 *   tidak sama-sama mengeksekusi mutasi. Kiriman ulang dengan
 *   kunci + isi sama mengembalikan respons pertama (header
 *   Idempotent-Replay: true); kunci sama isi beda ditolak 409;
 *   yang datang saat request pertama masih jalan ditolak 409
 *   "sedang diproses" supaya klien mencoba lagi dan menerima
 *   replay. Mutasi gagal (validasi/non-2xx) melepas klaim.
 * - Web: token tersembunyi per form (_idem); submit dobel (klik
 *   dua kali / refresh POST) tidak memproses mutasi kedua.
 */
class Idempotency
{
    /** Jalankan mutasi API dengan perlindungan idempotency-key. */
    public static function api(Request $request, string $scope, callable $handler): \Symfony\Component\HttpFoundation\Response
    {
        // Header utama; field body idempotency_key diterima sebagai
        // cadangan (aplikasi Flutter mengirim keduanya).
        $key = trim((string) $request->header('Idempotency-Key', ''));
        if ($key === '') {
            $bodyKey = $request->input('idempotency_key', '');
            $key = is_scalar($bodyKey) ? trim((string) $bodyKey) : '';
        }
        if (self::isSensitive($request, $scope)) {
            // Endpoint password/auth (login, ganti password, logout)
            // dan request ber-field password* TIDAK disimpan sama
            // sekali: hash payload berisi password bisa di-brute-force
            // offline dan response_body bisa berisi token baru.
            // Baris lama scope ini (tersimpan sebelum perbaikan)
            // ikut dibersihkan supaya hash sensitif tidak menunggu
            // retensi pruning 7 hari.
            if (Schema::hasTable('idempotency_keys')) {
                IdempotencyKey::query()
                    ->where('user_id', $request->user()?->id)
                    ->where('scope', $scope)
                    ->delete();
            }

            return $handler();
        }
        if ($key === '' || ! Schema::hasTable('idempotency_keys')) {
            return $handler();
        }
        if (mb_strlen($key) > 128) {
            return response()->json(['message' => 'Idempotency-Key maksimal 128 karakter.'], 422);
        }

        $hash = hash('sha256', json_encode(
            self::canonicalPayload($request), JSON_UNESCAPED_UNICODE) ?: '');
        $userId = $request->user()?->id;

        // Klaim atomik: INSERT reservasi; unique index menentukan
        // pemenang bila dua request bersamaan memakai kunci sama.
        try {
            $claim = IdempotencyKey::create([
                'user_id' => $userId,
                'scope' => $scope,
                'key' => $key,
                'request_hash' => $hash,
                'response_status' => 0,
                'response_body' => null,
            ]);
        } catch (QueryException $e) {
            if (! DocumentNumbers::isUniqueViolation($e, 'idempotency_keys')
                && ! str_contains($e->getMessage(), 'key')) {
                throw $e;
            }
            $existing = IdempotencyKey::query()
                ->where('user_id', $userId)->where('scope', $scope)->where('key', $key)
                ->first();
            if (! $existing) {
                throw $e;
            }
            if (! hash_equals($existing->request_hash, $hash)) {
                return response()->json([
                    'message' => 'Idempotency-Key yang sama sudah dipakai untuk isi permintaan yang berbeda.',
                ], 409);
            }
            if ((int) $existing->response_status === 0) {
                // Klaim macet (proses mati sebelum selesai >10 menit):
                // rebut atomik lalu jalankan ulang mutasinya, jangan
                // mengunci kunci ini selamanya.
                $stuck = $existing->created_at
                    && $existing->created_at->lt(now()->subMinutes(10));
                if ($stuck && IdempotencyKey::whereKey($existing->id)
                    ->where('response_status', 0)->delete() === 1) {
                    return self::api($request, $scope, $handler);
                }

                return response()->json([
                    'message' => 'Permintaan dengan Idempotency-Key ini sedang diproses; coba lagi sebentar.',
                ], 409)->header('Retry-After', '2');
            }

            return response()->json(
                json_decode((string) $existing->response_body, true) ?: [],
                (int) $existing->response_status
            )->header('Idempotent-Replay', 'true');
        }

        try {
            $response = $handler();
        } catch (\Throwable $e) {
            $claim->delete(); // gagal validasi dll: klien boleh mencoba lagi
            throw $e;
        }
        if ($response->getStatusCode() >= 200 && $response->getStatusCode() < 300) {
            $claim->update([
                'response_status' => $response->getStatusCode(),
                'response_body' => $response->getContent(),
            ]);
        } else {
            $claim->delete();
        }

        return $response;
    }

    /**
     * Isi permintaan yang di-hash: urutan kunci dinormalisasi
     * (retry dengan urutan field beda tetap dikenali), kunci
     * idempotency sendiri dikeluarkan, file upload diwakili
     * nama+ukuran supaya kiriman ulang file sama dikenali.
     */
    private static function canonicalPayload(Request $request): array
    {
        // Semua field file (file import, photo trip, dll) dikeluarkan
        // dari payload biasa lalu diwakili hash isinya di bawah:
        // objek UploadedFile tidak ter-encode JSON secara bermakna,
        // jadi tanpa ini kunci sama + file beda akan replay salah.
        $fileFields = array_keys($request->allFiles());
        $payload = self::redactSensitive(
            $request->except([...$fileFields, 'idempotency_key', '_idem']));
        // Parameter route (mis. ID peserta) ikut di-hash: kunci sama
        // untuk peserta lain tidak boleh replay respons peserta pertama.
        $routeParams = [];
        foreach ($request->route()?->parameters() ?? [] as $name => $value) {
            $routeParams[$name] = is_object($value)
                ? (method_exists($value, 'getKey') ? $value->getKey() : get_class($value))
                : $value;
        }
        if ($routeParams !== []) {
            $payload['_route'] = $routeParams;
        }
        $files = self::fileHashes($request->allFiles());
        if (array_keys($files) === ['file']) {
            // Kompatibilitas kunci lama import: field "file" saja
            // dulu di-hash persis sebagai _file. Pertahankan bentuk
            // itu supaya kiriman ulang kunci yang masih tersimpan
            // tetap dikenali sebagai replay, bukan ditolak 409.
            $payload['_file'] = $files['file'];
        } elseif ($files !== []) {
            $payload['_files'] = $files;
        }

        return self::sortKeys($payload);
    }

    /**
     * Peta field file -> [nama asli, sha256 isi]. Isi di-hash (bukan
     * nama+ukuran): file beda dengan nama/ukuran sama tidak
     * dikenali sebagai kiriman ulang. Upload array diratakan
     * dengan kunci titik (mis. "photos.0").
     */
    private static function fileHashes(array $files, string $prefix = ''): array
    {
        $hashes = [];
        foreach ($files as $field => $file) {
            $key = $prefix === '' ? (string) $field : $prefix.'.'.$field;
            if (is_array($file)) {
                $hashes += self::fileHashes($file, $key);
            } elseif ($file instanceof \Illuminate\Http\UploadedFile) {
                $realPath = $file->getRealPath();
                $hashes[$key] = [
                    $file->getClientOriginalName(),
                    $realPath && is_file($realPath) ? hash_file('sha256', $realPath) : null,
                ];
            }
        }

        return $hashes;
    }

    /**
     * Request sensitif yang tidak boleh masuk penyimpanan
     * idempotency: endpoint password/auth (nama route, path, atau
     * scope menyebut login/logout/password) atau payload membawa
     * field password* di level mana pun.
     */
    private static function isSensitive(Request $request, string $scope): bool
    {
        $identitas = strtolower($scope.' '
            .($request->route()?->getName() ?? '').' '.$request->path());
        foreach (['password', 'login', 'logout', 'ganti-password'] as $kata) {
            if (str_contains($identitas, $kata)) {
                return true;
            }
        }

        return self::hasPasswordField($request->all());
    }

    private static function hasPasswordField(mixed $value): bool
    {
        if (! is_array($value)) {
            return false;
        }
        foreach ($value as $k => $v) {
            if (is_string($k) && stripos($k, 'password') !== false) {
                return true;
            }
            if (self::hasPasswordField($v)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Redaksi rekursif field password* sebelum di-hash (pertahanan
     * berlapis di luar bypass isSensitive): nilai asli tidak pernah
     * ikut fingerprint API maupun web.
     */
    private static function redactSensitive(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        $hasil = [];
        foreach ($value as $k => $v) {
            $hasil[$k] = is_string($k) && stripos($k, 'password') !== false
                ? '[redacted]'
                : self::redactSensitive($v);
        }

        return $hasil;
    }

    private static function sortKeys(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        $isList = array_is_list($value);
        $sorted = [];
        foreach ($value as $k => $v) {
            $sorted[$k] = self::sortKeys($v);
        }
        if (! $isList) {
            ksort($sorted);
        }

        return $sorted;
    }

    /**
     * Guard submit dobel form web. Mengembalikan true bila token ini
     * sudah pernah diproses (mutasi harus dilewati). Panggil release()
     * bila mutasi gagal validasi supaya admin bisa mencoba lagi.
     */
    public static function webDuplicate(Request $request, string $scope): bool
    {
        $cacheKey = self::webCacheKey($request, $scope);
        if ($cacheKey === null) {
            return false;
        }

        return ! Cache::add($cacheKey, now()->toIso8601String(), now()->addMinutes(30));
    }

    public static function webRelease(Request $request, string $scope): void
    {
        $cacheKey = self::webCacheKey($request, $scope);
        if ($cacheKey !== null) {
            Cache::forget($cacheKey);
        }
    }

    /**
     * Kunci token web terikat user + scope + parameter route
     * (entitas) + hash isi form TERMASUK hash isi file upload:
     * token yang sama untuk peserta/nominal/foto lain tidak
     * memblokir (kirim ulang yang hanya mengganti foto adalah
     * kiriman baru, bukan dobel), kiriman dobel persis diblokir.
     * Versi namespace dinaikkan saat restore backup.
     */
    private static function webCacheKey(Request $request, string $scope): ?string
    {
        $raw = $request->input('_idem', '');
        $token = is_scalar($raw) ? trim((string) $raw) : '';
        if ($token === '' || mb_strlen($token) > 128) {
            return null;
        }
        $payload = self::redactSensitive(
            $request->except(['_idem', '_token', ...array_keys($request->allFiles())]));
        $routeParams = [];
        foreach ($request->route()?->parameters() ?? [] as $name => $value) {
            $routeParams[$name] = is_object($value)
                ? (method_exists($value, 'getKey') ? $value->getKey() : get_class($value))
                : $value;
        }
        $fingerprint = hash('sha256', json_encode(
            self::sortKeys([
                'route' => $routeParams,
                'payload' => $payload,
                'files' => self::fileHashes($request->allFiles()),
            ]),
            JSON_UNESCAPED_UNICODE) ?: '');
        $version = (int) Cache::get('idem:web:version', 1);

        return 'idem:web:v'.$version.':'.$scope.':'.($request->user()?->id ?? 0)
            .':'.hash('sha256', $token).':'.$fingerprint;
    }

    /** Buang kunci idempotency lama (dipanggil perintah pruning). */
    public static function prune(int $days = 7): int
    {
        if (! Schema::hasTable('idempotency_keys')) {
            return 0;
        }

        return IdempotencyKey::where('created_at', '<', now()->subDays($days))->delete();
    }
}
