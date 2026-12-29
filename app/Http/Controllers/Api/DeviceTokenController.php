<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DeviceToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Registrasi token FCM perangkat aplikasi Flutter untuk push
 * SOS. Wajib login (grup api.token di routes/api.php) dan role
 * valid, sama seperti endpoint SOS. Aplikasi memanggil POST
 * sesudah login / saat token FCM berubah, DELETE saat logout.
 */
class DeviceTokenController extends Controller
{
    /**
     * Simpan/perbarui token milik user yang login. Token yang
     * sama sebelumnya milik user lain (HP berganti akun) pindah
     * ke user ini, supaya push SOS tidak nyasar ke akun lama.
     */
    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasValidRole(), 403);
        $data = $request->validate([
            'token' => ['required', 'string', 'max:512'],
            'platform' => ['nullable', 'string', 'max:32'],
            'app_version' => ['nullable', 'string', 'max:32'],
        ]);

        $device = DeviceToken::firstOrNew(['token' => $data['token']]);
        $device->user_id = $request->user()->id;
        if (filled($data['platform'] ?? null)) {
            $device->platform = $data['platform'];
        }
        if (filled($data['app_version'] ?? null)) {
            $device->app_version = $data['app_version'];
        }
        $device->last_seen_at = now();
        $device->save();

        return response()->json(['ok' => true]);
    }

    /** Hapus token milik user yang login (logout/ganti HP). */
    public function destroy(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasValidRole(), 403);
        $data = $request->validate([
            'token' => ['required', 'string', 'max:512'],
        ]);

        $deleted = DeviceToken::where('user_id', $request->user()->id)
            ->where('token', $data['token'])
            ->delete();

        return response()->json(['ok' => true, 'deleted' => $deleted > 0]);
    }
}
