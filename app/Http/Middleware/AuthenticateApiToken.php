<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autentikasi API Barokah Manifest via header "Authorization: Bearer <token>".
 * Tanpa token / token salah / kedaluwarsa -> 401 JSON.
 */
class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = ApiToken::findByPlainText($request->bearerToken());

        if (! $token || ! $token->user || ! $token->can('manifest:admin')) {
            return response()->json([
                'message' => 'Belum login atau token tidak valid. Silakan login ulang.',
            ], 401);
        }

        $token->touchLastUsed();
        $request->setUserResolver(fn () => $token->user);
        // Samakan dengan login web: auth()->user() terisi supaya audit log
        // API tercatat atas nama admin dan rule current_password bekerja.
        auth()->setUser($token->user);
        $request->attributes->set('api_token', $token);

        return $next($request);
    }
}
