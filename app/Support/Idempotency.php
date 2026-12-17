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
    public static function api(Request $request, string $scope, callable $handler): JsonResponse
    {
        // Header utama; field body idempotency_key diterima sebagai
        // cadangan (aplikasi Flutter mengirim keduanya).
        $key = trim((string) $request->header('Idempotency-Key', ''));
        if ($key === '') {
            $key = trim((string) $request->input('idempotency_key', ''));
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
        $payload = $request->except(['file', 'idempotency_key', '_idem']);
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $payload['_file'] = [$file->getClientOriginalName(), $file->getSize()];
        }

        return self::sortKeys($payload);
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
        $token = trim((string) $request->input('_idem', ''));
        if ($token === '' || mb_strlen($token) > 128) {
            return false;
        }
        $cacheKey = 'idem:web:'.$scope.':'.($request->user()?->id ?? 0).':'.hash('sha256', $token);

        return ! Cache::add($cacheKey, now()->toIso8601String(), now()->addMinutes(30));
    }

    public static function webRelease(Request $request, string $scope): void
    {
        $token = trim((string) $request->input('_idem', ''));
        if ($token !== '') {
            Cache::forget('idem:web:'.$scope.':'.($request->user()?->id ?? 0).':'.hash('sha256', $token));
        }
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
