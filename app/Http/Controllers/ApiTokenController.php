<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Daftar & pencabutan token API (aplikasi Flutter) milik admin login. */
class ApiTokenController extends Controller
{
    public function index(Request $request): View
    {
        return view('auth.tokens', [
            'tokens' => $request->user()->apiTokens()->latest()->get(),
        ]);
    }

    public function destroy(Request $request, int $token): RedirectResponse
    {
        $model = $request->user()->apiTokens()->whereKey($token)->firstOrFail();
        $name = $model->name;
        $model->delete();
        AuditLog::record('api_token.revoked',
            'Token API "'.$name.'" (#'.$token.') dicabut dari web.', $request->user(), strict: true);

        return back()->with('success', 'Token API dicabut. Perangkat itu harus login ulang.');
    }

    public function revokeAll(Request $request): RedirectResponse
    {
        $count = $request->user()->apiTokens()->delete();
        AuditLog::record('api_token.revoked_all',
            $count.' token API dicabut dari web.', $request->user(), strict: true);

        return back()->with('success', $count.' token API dicabut. Semua perangkat harus login ulang.');
    }
}
