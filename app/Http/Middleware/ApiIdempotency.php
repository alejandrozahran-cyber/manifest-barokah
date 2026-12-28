<?php

namespace App\Http\Middleware;

use App\Support\Idempotency;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Semua mutasi API (POST/PUT/PATCH/DELETE) menghormati header
 * Idempotency-Key, bukan hanya endpoint yang membungkusnya manual:
 * retry swap kursi / buat signer / marketing dll dengan kunci sama
 * mengembalikan respons pertama, bukan mengeksekusi ulang
 * (swap tidak bertukar balik). Tanpa kunci, perilaku lama.
 *
 * Role route dicek ULANG di sini sebelum replay: prioritas
 * middleware di bootstrap/app.php memang menaruh EnsureRole di
 * depan, tetapi replay respons tersimpan tidak boleh pernah
 * melewati pemeriksaan role (mis. role akun berubah setelah
 * request pertama sukses) hanya karena urutan middleware berubah.
 */
class ApiIdempotency
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $next($request);
        }
        $ditolak = $this->tolakBilaRoleTidakSesuai($request);
        if ($ditolak !== null) {
            return $ditolak;
        }
        $scope = 'api:'.$request->method().':'
            .($request->route()?->getName() ?? $request->path());

        return Idempotency::api($request, $scope, fn () => $next($request));
    }

    /**
     * 403 JSON bila route menuntut role tertentu (middleware
     * 'role:...') dan role user saat ini tidak memenuhinya —
     * termasuk role kosong/tidak dikenal. Null = boleh lanjut
     * (EnsureRole tetap penegak utama untuk request biasa).
     */
    private function tolakBilaRoleTidakSesuai(Request $request): ?Response
    {
        $user = $request->user();
        foreach ($request->route()?->gatherMiddleware() ?? [] as $middleware) {
            // Alias 'role:...' maupun nama kelas ter-resolusi
            // 'App\Http\Middleware\EnsureRole:...' sama-sama dikenali.
            if (! is_string($middleware)
                || (! str_starts_with($middleware, 'role:')
                    && ! str_starts_with($middleware, EnsureRole::class.':'))) {
                continue;
            }
            $roleWajib = strtolower(trim(substr($middleware, strrpos($middleware, ':') + 1)));
            if ($user !== null && $user->normalizedRole() === $roleWajib) {
                return null;
            }
            // Owner read-only: mutasi API tidak pernah lolos replay.
            if ($user !== null && $user->isOwner()) {
                return response()->json([
                    'message' => 'Akun Owner bersifat pantau (read-only).',
                ], 403);
            }
            $message = $user === null || ! $user->hasValidRole()
                ? 'Role akun ini tidak valid atau belum diatur, jadi akses ditolak. Hubungi admin untuk memperbaiki role akun, lalu login ulang.'
                : ($user->isMarketing()
                    ? 'Akun ini khusus Digital Marketing, jadi halaman operasional tidak bisa dibuka.'
                    : 'Akun operasional tidak punya akses Digital Marketing.');

            return response()->json(['message' => $message], 403);
        }

        return null;
    }
}
