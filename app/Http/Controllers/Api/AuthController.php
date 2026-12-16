<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /** POST /api/login — role satu-satunya: Admin. */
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
        $user = $login === '' ? null : User::where('username', $login)
            ->orWhere('email', $login)
            ->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json([
                'message' => 'Username atau password salah.',
            ], 401);
        }

        [$token, $plain] = ApiToken::issue($user, $data['device_name'] ?? null);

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

        $user = $request->user();
        $user->update(['password' => Hash::make($data['password'])]);
        $user->apiTokens()->delete();
        AuditLog::record('password.changed',
            'Admin mengganti password sendiri lewat API; token API dicabut.', $user);

        return response()->json([
            'data' => $this->userArray($user),
            'message' => 'Password berhasil diganti. Token API aplikasi Flutter dicabut, silakan login ulang di aplikasi.',
        ]);
    }

    private function userArray(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'role' => 'Admin',
        ];
    }
}
