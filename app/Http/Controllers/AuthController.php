<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\TourLeaderLocation;
use App\Models\User;
use App\Support\LoginGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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
        [$user, $locked] = LoginGuard::attempt($request, $login, $data['password'], 'web');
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
        // Password awal akun permanen wajib diganti dulu.
        if ($user->must_change_password ?? false) {
            return redirect()->route('password.edit')->with('error',
                'Ini login pertamamu dengan password awal dari kantor. '
                .'Ganti password dulu, setelah itu kamu bisa masuk seperti biasa.');
        }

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

        $user = DB::transaction(function () use ($request, $data) {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            if (! Hash::check($data['current_password'], $user->password)) {
                throw ValidationException::withMessages(['current_password' => 'Password saat ini salah.']);
            }
            $user->update(['password' => Hash::make($data['password']),
                'must_change_password' => false]);
            // Semua token API + sesi web lain dicabut: login ulang.
            $user->apiTokens()->delete();
            $revoked = $user->revokeOtherWebSessions($request->session()->getId());
            AuditLog::record('password.changed',
                'Admin mengganti password sendiri; token API dan '.$revoked.' sesi web lain dicabut.',
                $user, details: ['sessions_revoked' => $revoked], strict: true);

            return $user;
        });
        Auth::setUser($user);
        $request->session()->regenerate();

        return redirect()->route('password.edit')
            ->with('success', 'Password berhasil diganti. Token API aplikasi Flutter dicabut, silakan login ulang di aplikasi.');
    }

    /** Halaman lupa sandi: minta tautan reset lewat email. */
    public function showForgotPassword(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Kirim tautan reset sandi. Anti-enumerasi: jawaban SELALU
     * sama, ada/tidak ada akunnya. Hanya email asli yang dikirimi
     * (email internal @barokah.local tidak pernah dikirimi).
     * Token dibuat broker Laravel: ter-hash di database, sekali
     * pakai, kedaluwarsa 60 menit (config/auth.php).
     */
    public function sendResetLink(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ], ['email.email' => 'Format email tidak valid.']);
        $email = strtolower(trim($data['email']));
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();
        if ($user && $user->displayEmail() !== null) {
            try {
                Password::sendResetLink(['email' => $user->email]);
            } catch (\Throwable) {
                // Kegagalan kirim email tidak dibocorkan ke peminta
                // (anti-enumerasi); admin memeriksa konfigurasi MAIL_*
                // di server bila tautan tidak sampai.
            }
        }

        return back()->with('success',
            'Kalau email itu terdaftar, tautan reset sandi sudah dikirim. '
            .'Periksa kotak masuk (dan folder spam); tautan berlaku 60 menit.');
    }

    /** Halaman reset sandi dari tautan email. */
    public function showResetPassword(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    /**
     * Reset sandi dengan token email. Setelah berhasil semua
     * token API + sesi web akun itu dicabut (login ulang di
     * semua perangkat), token reset tidak bisa dipakai lagi.
     */
    public function resetPassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'password.min' => 'Password baru minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password baru tidak sama.',
        ]);
        $status = Password::reset(
            ['email' => strtolower(trim($data['email'])),
                'password' => $data['password'],
                'password_confirmation' => $data['password_confirmation'] ?? $data['password'],
                'token' => $data['token']],
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'must_change_password' => false,
                    'remember_token' => Str::random(60),
                ])->save();
                $user->apiTokens()->delete();
                $revoked = $user->revokeOtherWebSessions();
                AuditLog::record('password.reset',
                    'Password direset lewat tautan email; token API dan '
                    .$revoked.' sesi web dicabut.',
                    $user, details: ['sessions_revoked' => $revoked], strict: true);
            });
        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'Tautan reset tidak valid atau sudah kedaluwarsa. Minta tautan baru lewat Lupa Sandi.']);
        }

        return redirect()->route('login')
            ->with('success', 'Password berhasil direset. Silakan login dengan password baru.');
    }

    public function logout(Request $request): RedirectResponse
    {
        if ($request->user()) {
            if ($request->boolean('stop_sharelock')) {
                $sessionId = $request->input('sharelock_session_id');
                // Skip malformed IDs without preventing logout. Legacy
                // forms omit the ID; new forms only stop their own session.
                if ($sessionId === null || (is_string($sessionId) && Str::isUuid($sessionId))) {
                    TourLeaderLocation::stopForUser($request->user()->id, $sessionId);
                }
            }
            AuditLog::record('auth.logout', 'Admin logout dari web.', $request->user());
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
