<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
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
