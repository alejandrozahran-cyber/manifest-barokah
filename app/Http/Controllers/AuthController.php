<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route(Auth::user()->homeRouteName());
        }
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        // Login memakai username (mis. adminsyifa / adminzahran),
        // tidak harus format email. Field lama "email" tetap diterima
        // supaya form/klien lama tidak rusak.
        $data = $request->validate([
            'username' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'string', 'max:150'],
            'password' => ['required', 'string'],
        ]);

        $login = trim($data['username'] ?? $data['email'] ?? '');
        [$user, $locked] = \App\Support\LoginGuard::attempt($request, $login, $data['password'], 'web');
        if (! $user) {
            return back()
                ->withErrors(['username' => $locked
                    ? 'Terlalu banyak percobaan login gagal. Coba lagi dalam 15 menit.'
                    : 'Username atau password salah.'])
                ->onlyInput('username');
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        AuditLog::record('auth.login', 'Admin login ke web.', $user);
        // Intended URL dari role lain akan ditolak middleware role
        // dan diarahkan ke beranda sendiri; fallback-nya beranda role.
        return redirect()->intended(route($user->homeRouteName()));
    }

    /** Halaman ganti password admin yang sedang login. */
    public function showChangePassword(): View
    {
        return view('auth.change-password');
    }

    public function changePassword(Request $request): RedirectResponse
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
        // Semua token API + sesi web lain dicabut: login ulang.
        $user->apiTokens()->delete();
        $revoked = $user->revokeOtherWebSessions($request->session()->getId());
        AuditLog::record('password.changed',
            'Admin mengganti password sendiri; token API dan '.$revoked.' sesi web lain dicabut.',
            $user, details: ['sessions_revoked' => $revoked], strict: true);
        $request->session()->regenerate();

        return redirect()->route('password.edit')
            ->with('success', 'Password berhasil diganti. Token API aplikasi Flutter dicabut, silakan login ulang di aplikasi.');
    }

    public function logout(Request $request): RedirectResponse
    {
        if ($request->user()) {
            AuditLog::record('auth.logout', 'Admin logout dari web.', $request->user());
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }
}
