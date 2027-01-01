<?php

namespace App\Http\Middleware;

use App\Support\Idempotency;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        // Chat authorizes current membership on every action; Snap bytes must
        // never be cached/replayed by generic API idempotency. Message/group IDs
        // provide their own scoped transport deduplication.
        if ($request->routeIs('api.team-chat.*')) {
            return $next($request);
        }
        // Device registration must authorize current role and be scoped
        // to this exact bearer. Otherwise a key reused by a new login
        // can replay the old session's success without re-registering.
        if ($request->routeIs('api.device-token.*')) {
            if (! $request->user()?->hasValidRole() || $request->user()->must_change_password) {
                return response()->json(['message' => 'Akses notifikasi ditolak.'], 403);
            }
            $sessionId = $request->attributes->get('api_token')?->id;
            if ($sessionId === null) {
                return response()->json(['message' => 'Sesi tidak valid. Silakan login ulang.'], 401);
            }
            $scope = 'api:device:'.substr(hash('sha256', $request->method().'|'.$sessionId.'|'.$request->user()->normalizedRole()), 0, 40);

            // Do not consult the pre-fix user-only legacy replay scope.
            return Idempotency::api($request, $scope, fn () => $next($request));
        }
        // Mark-read is intrinsically idempotent (only unread rows change).
        // Re-authorize every read action; never return cached notification
        // payload to an account whose role/visibility changed in the meantime.
        if ($request->routeIs('api.notifications.read', 'api.notifications.readAll')) {
            if (! $request->user()?->canMonitor()) {
                return response()->json(['message' => 'Akses notifikasi ditolak.'], 403);
            }

            return $next($request);
        }
        $ditolak = $this->tolakBilaRoleTidakSesuai($request);
        if ($ditolak !== null) {
            return $ditolak;
        }
        $legacyScope = 'api:'.$request->method().':'
            .($request->route()?->getName() ?? $request->path());
        // Scope per resource; hash keeps the 60-character DB column safe.
        // Binding runs later, so original path is stable even after delete.
        $scope = 'api:r:'.substr(hash('sha256', $legacyScope.'|'.$request->path()), 0, 54);
        $run = fn () => Idempotency::api($request, $scope, fn () => $next($request), $legacyScope);

        // Report creation is purely database work. Persist both the row
        // and response claim together to make loss of response retry-safe.
        return $request->routeIs('api.tour-leader-reports.store')
            ? DB::transaction($run)
            : $run();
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
        // Report mutations belong to the tour leader only, including replay.
        if ($request->routeIs('api.tour-leader-reports.*') && ! $user?->isTourLeader()) {
            return response()->json(['message' => 'Hanya tour leader yang boleh mengubah laporan.'], 403);
        }
        foreach ($request->route()?->gatherMiddleware() ?? [] as $middleware) {
            // Alias 'role:...' maupun nama kelas ter-resolusi
            // 'App\Http\Middleware\EnsureRole:...' sama-sama dikenali.
            if (! is_string($middleware)
                || (! str_starts_with($middleware, 'role:')
                    && ! str_starts_with($middleware, EnsureRole::class.':'))) {
                continue;
            }
            $roleWajib = strtolower(trim(substr($middleware, strrpos($middleware, ':') + 1)));
            if ($roleWajib === 'monitor' && $user?->canManageField()) {
                continue;
            }
            if ($user !== null && $user->normalizedRole() === $roleWajib) {
                continue;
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
                    ? 'Akun ini khusus Digital Marketing, jadi halaman Admin tidak bisa dibuka.'
                    : 'Akun Admin tidak punya akses Digital Marketing.');

            return response()->json(['message' => $message], 403);
        }

        return null;
    }
}
