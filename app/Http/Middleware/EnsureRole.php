<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Penegakan role akun Manifest di server (bukan cuma menu disembunyikan):
 * - marketing: hanya Digital Marketing.
 * - operasional: semua operasional, tanpa Digital Marketing.
 *
 * API selalu 403 JSON. Web GET diarahkan ke beranda role-nya sendiri
 * supaya tidak terkunci/nyasar ke 404; mutasi web (POST/PUT/DELETE)
 * ditolak 403 dan tidak dijalankan. Role kosong/tidak dikenal
 * ditolak 403 (halaman ramah errors/403), BUKAN dianggap operasional
 * dan BUKAN di-redirect ke beranda yang juga menolaknya (loop).
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $user = $request->user();

        if (! $user) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => 'Belum login atau token tidak valid. Silakan login ulang.',
                ], 401);
            }

            return redirect()->route('login');
        }

        if ($user->normalizedRole() === strtolower(trim($role))) {
            return $next($request);
        }

        // Pantau Lapangan + notifikasi SOS: owner (Pak Rizal),
        // operasional (Teh Syifa), marketing (Zahran) sama-sama
        // boleh masuk; batas kelola ditegakkan controller
        // (canManageField), marketing hanya memantau.
        if (strtolower(trim($role)) === 'monitor' && $user->canMonitor()) {
            return $next($request);
        }

        // Owner (Pak Rizal) memantau SEMUA: boleh membuka halaman
        // operasional + marketing, tetapi read-only. Mutasi hanya
        // di halaman Pantau (tugaskan tour leader, tanggapi SOS,
        // buat akun lapangan) dan tandai notifikasi dibaca.
        if ($user->isOwner()) {
            if ($request->isMethod('GET') || $request->isMethod('HEAD')
                || $request->routeIs('pantau.*', 'notifications.read', 'notifications.readAll')) {
                return $next($request);
            }
            $message = 'Akun Owner bersifat pantau (read-only) di halaman ini.';
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => $message], 403);
            }
            abort(403, $message);
        }

        if (! $user->hasValidRole()) {
            $message = 'Role akun ini tidak valid atau belum diatur, '
                .'jadi akses ditolak. Hubungi admin untuk memperbaiki '
                .'role akun, lalu login ulang.';
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => $message], 403);
            }
            abort(403, $message);
        }

        $message = match (true) {
            $user->isMarketing() => 'Akun ini khusus Digital Marketing, jadi halaman operasional tidak bisa dibuka.',
            $user->isTourLeader() => 'Akun Tour Leader hanya bisa membuka trip yang ditugaskan.',
            default => 'Akun operasional tidak punya akses Digital Marketing.',
        };

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            // Root '/' adalah pintu masuk umum: akun marketing
            // diarahkan diam-diam ke Pusat Konten tanpa banner
            // error (bukan kesalahan pengguna membuka alamat utama).
            if (($user->isMarketing() || $user->isTourLeader()) && $request->path() === '/') {
                return redirect()->route($user->homeRouteName());
            }

            return redirect()->route($user->homeRouteName())
                ->with('error', $message);
        }

        abort(403, $message);
    }
}
