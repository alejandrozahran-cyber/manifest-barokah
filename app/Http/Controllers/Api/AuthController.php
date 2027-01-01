<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Idempotency;
use App\Support\LoginGuard;
use App\Support\TokenRevocation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** POST /api/login — role marketing / operasional. */
    public function login(Request $request): JsonResponse
    {
        // Login memakai username (mis. adminsyifa / adminzahran),
        // tidak harus format email. Field lama "email" tetap diterima.
        $data = $request->validate([
            'username' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'string', 'max:150'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $login = trim($data['username'] ?? $data['email'] ?? '');
        [$user, $locked] = LoginGuard::attempt($request, $login, $data['password'], 'API');
        if (! $user) {
            return response()->json([
                'message' => $locked
                    ? 'Terlalu banyak percobaan login gagal. Coba lagi dalam 15 menit.'
                    : 'Username atau password salah.',
            ], $locked ? 429 : 401);
        }

        [$token, $plain] = ApiToken::issue($user, $data['device_name'] ?? null);
        // Penerbitan bearer token tidak mengautentikasi sesi web.
        AuditLog::record('auth.login', 'Admin login ke API (token diterbitkan).', $user, actor: $user);

        return response()->json([
            'token' => $plain,
            'token_type' => 'Bearer',
            'expires_at' => $token->expires_at->toIso8601String(),
            'user' => $this->userArray($user),
        ]);
    }

    /** GET /api/me */
    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->userArray($request->user())]);
    }

    /** POST /api/logout — token yang sedang dipakai di-revoke. */
    public function logout(Request $request): JsonResponse
    {
        AuditLog::record('auth.logout', 'Admin logout dari API (token dicabut).', $request->user());
        $request->attributes->get('api_token')?->delete();

        return response()->json(['message' => 'Sudah logout. Token dinonaktifkan.']);
    }

    /**
     * POST /api/change-password
     * Body {current_password, password, password_confirmation} —
     * validasi sama persis ganti password web. Semua token API user
     * ini (termasuk token yang sedang dipakai) dicabut: login ulang.
     */
    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ], [
            'current_password.current_password' => 'Password saat ini salah.',
            'password.min' => 'Password baru minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password baru tidak sama.',
            'password.different' => 'Password baru harus berbeda dari password saat ini.',
        ]);

        $user = DB::transaction(function () use ($request, $data) {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            if (! Hash::check($data['current_password'], $user->password)) {
                throw ValidationException::withMessages(['current_password' => 'Password saat ini salah.']);
            }
            $user->update(['password' => Hash::make($data['password']),
                'must_change_password' => false]);
            $user->apiTokens()->delete();
            $revoked = $user->revokeOtherWebSessions();
            AuditLog::record('password.changed',
                'Admin mengganti password sendiri lewat API; token API dan '
                .$revoked.' sesi web dicabut.', $user,
                details: ['sessions_revoked' => $revoked], strict: true);

            return $user;
        });

        return response()->json([
            'data' => $this->userArray($user),
            'message' => 'Password berhasil diganti. Token API aplikasi Flutter dicabut, silakan login ulang di aplikasi.',
        ]);
    }

    /** GET /api/tokens — daftar token aktif milik admin yang login. */
    public function tokens(Request $request): JsonResponse
    {
        $currentId = $request->attributes->get('api_token')?->id;
        $tokens = $request->user()->apiTokens()->latest()->get()
            ->map(fn (ApiToken $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'last_used_at' => $t->last_used_at?->toIso8601String(),
                'expires_at' => $t->expires_at?->toIso8601String(),
                'created_at' => $t->created_at?->toIso8601String(),
                'is_current' => $t->id === $currentId,
                'is_expired' => $t->isExpired(),
                // Token lama tanpa abilities ditolak middleware
                // walau belum kedaluwarsa: jangan tampil aktif.
                'is_active' => $t->isActive(),
            ])->values()->all();

        return response()->json(['data' => $tokens, 'message' => 'Token API aktif.']);
    }

    /** DELETE /api/tokens/{token} — cabut satu token milik sendiri. */
    public function revokeToken(Request $request, int $token): JsonResponse
    {
        return Idempotency::api($request, 'api_token.revoke.'.$token,
            function () use ($request, $token) {
                $model = $request->user()->apiTokens()->whereKey($token)->firstOrFail();
                $name = $model->name;
                $model->delete();
                AuditLog::record('api_token.revoked',
                    'Token API "'.$name.'" (#'.$token.') dicabut lewat API.', $request->user(), strict: true);

                return response()->json(['message' => 'Token API dicabut. Perangkat itu harus login ulang.']);
            });
    }

    /** POST /api/tokens/revoke-others — cabut semua token kecuali yang dipakai. */
    public function revokeOtherTokens(Request $request): JsonResponse
    {
        return Idempotency::api($request, 'api_token.revoke_others.'.$request->user()->id,
            function () use ($request) {
                $currentId = $request->attributes->get('api_token')?->id;
                $count = $request->user()->apiTokens()
                    ->when($currentId, fn ($q) => $q->where('id', '!=', $currentId))
                    ->delete();
                AuditLog::record('api_token.revoked_others',
                    $count.' token API lain dicabut lewat API.', $request->user(), strict: true);

                return response()->json([
                    'data' => ['revoked' => $count],
                    'message' => $count.' token API lain dicabut.',
                ]);
            });
    }

    /** Revoke every API device for this account, including current token. */
    public function revokeAllTokens(Request $request): JsonResponse
    {
        $data = TokenRevocation::allFor($request->user(), 'API');

        return response()->json([
            'data' => $data,
            'message' => $data['revoked'].' token API dicabut. Semua perangkat harus login ulang.',
        ]);
    }

    private function userArray(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            // Jujur apa adanya: role kosong/tidak dikenal TIDAK
            // dilaporkan sebagai 'operasional'. Klien (APK) wajib
            // menolak role di luar marketing/operasional.
            'role' => $user->normalizedRole(),
            'role_valid' => $user->hasValidRole(),
            'role_label' => $user->roleLabel(),
            'must_change_password' => (bool) ($user->must_change_password ?? false),
        ];
    }
}
