<?php

namespace App\Support;

use App\Models\IdempotencyKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Guard mutasi dobel:
 * - API: header "Idempotency-Key" pada pembayaran/import. Kiriman
 *   ulang dengan kunci + isi sama mengembalikan respons pertama
 *   (header Idempotent-Replay: true) tanpa membuat data baru;
 *   kunci sama tapi isi beda ditolak 409.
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

        // File upload tidak ikut hash isi (nama+ukuran saja) supaya
        // kiriman ulang file yang sama tetap dikenali.
        $payload = $request->except(['file']);
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $payload['_file'] = [$file->getClientOriginalName(), $file->getSize()];
        }
        $hash = hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE) ?: '');
        $userId = $request->user()?->id;

        $existing = IdempotencyKey::query()
            ->where('user_id', $userId)->where('scope', $scope)->where('key', $key)
            ->first();
        if ($existing) {
            if (! hash_equals($existing->request_hash, $hash)) {
                return response()->json([
                    'message' => 'Idempotency-Key yang sama sudah dipakai untuk isi permintaan yang berbeda.',
                ], 409);
            }

            return response()->json(
                json_decode((string) $existing->response_body, true) ?: [],
                (int) $existing->response_status
            )->header('Idempotent-Replay', 'true');
        }

        $response = $handler();
        if ($response->getStatusCode() >= 200 && $response->getStatusCode() < 300) {
            try {
                IdempotencyKey::create([
                    'user_id' => $userId,
                    'scope' => $scope,
                    'key' => $key,
                    'request_hash' => $hash,
                    'response_status' => $response->getStatusCode(),
                    'response_body' => $response->getContent(),
                ]);
            } catch (\Throwable) {
                // Balapan dua request bersamaan: yang kalah unik-indeks
                // tetap menerima responsnya; mutasi bisnisnya sendiri
                // sudah dijaga transaksi + kunci baris.
            }
        }

        return $response;
    }

    /**
     * Guard submit dobel form web. Mengembalikan true bila token ini
     * sudah pernah diproses (mutasi harus dilewati). Panggil release()
     * bila mutasi gagal validasi supaya admin bisa mencoba lagi.
     */
    public static function webDuplicate(Request $request, string $scope): bool
    {
        $token = trim((string) $request->input('_idem', ''));
        if ($token === '') {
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
