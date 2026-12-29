<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Password awal akun permanen wajib diganti pada login pertama:
 * selama must_change_password aktif, web diarahkan ke halaman
 * Ganti Password dan API ditolak 403, kecuali endpoint ganti
 * password / me / logout itu sendiri.
 */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! ($user->must_change_password ?? false)) {
            return $next($request);
        }

        if ($request->routeIs(
            'password.edit', 'password.update', 'logout',
            'api.me', 'api.logout', 'api.changePassword'
        )) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json([
                'message' => 'Ganti password awal kamu dulu sebelum memakai Manifest.',
                'must_change_password' => true,
            ], 403);
        }

        return redirect()->route('password.edit')->with('error',
            'Ini login pertamamu dengan password awal dari kantor. '
            .'Ganti password dulu, setelah itu kamu bisa masuk seperti biasa.');
    }
}
