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
 * ditolak 403 dan tidak dijalankan.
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

        if ($user->role === $role) {
            return $next($request);
        }

        $message = $user->isMarketing()
            ? 'Akun ini khusus Digital Marketing, jadi halaman operasional tidak bisa dibuka.'
            : 'Akun operasional tidak punya akses Digital Marketing.';

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            return redirect()->route($user->homeRouteName())
                ->with('error', $message);
        }

        abort(403, $message);
    }
}
