<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\DeviceToken;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class DeviceTokenController extends Controller
{
    /** Register the installation to the exact authenticated API session. */
    public function store(Request $request): JsonResponse
    {
        $this->ensureSessionBindingReady();
        $data = $request->validate([
            'token' => ['required', 'string', 'max:512'],
            'platform' => ['nullable', 'string', 'max:32'],
            'app_version' => ['nullable', 'string', 'max:32'],
        ]);

        DB::transaction(function () use ($request, $data) {
            // Same lock order as login/password-reset: user before token.
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->hasValidRole() && ! $user->must_change_password, 403);
            $session = ApiToken::whereKey($request->attributes->get('api_token')?->id)
                ->where('user_id', $user->id)->lockForUpdate()->first();
            abort_unless($session?->isActive(), 401, 'Sesi sudah berakhir. Silakan login kembali.');

            $attributes = [
                'token' => $data['token'],
                'user_id' => $user->id,
                'api_token_id' => $session->id,
                'registered_role' => $user->normalizedRole(),
                'registration_id' => (string) Str::uuid(),
                'last_seen_at' => now(),
            ];
            foreach (['platform', 'app_version'] as $field) {
                if (filled($data[$field] ?? null)) {
                    $attributes[$field] = $data[$field];
                }
            }

            // Claim the globally unique token once, then lock its row.
            // INSERT ... ignore handles cross-user registration of a new
            // installation racing while their respective user locks differ.
            DB::table('device_tokens')->insertOrIgnore($attributes + [
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $device = DeviceToken::where('token', $data['token'])->lockForUpdate()->firstOrFail();

            // A delayed registration from an older login must not reclaim
            // an installation already bound to a newer login. The client
            // can always claim it again after signing in freshly.
            abort_if($device->api_token_id !== null && $device->api_token_id > $session->id,
                409, 'Pendaftaran notifikasi sudah berpindah sesi. Silakan login ulang.');
            $device->fill($attributes)->save();

            // One bearer is issued per device/session. A refreshed FCM
            // token replaces previous registrations from that bearer.
            DeviceToken::where('api_token_id', $session->id)->whereKeyNot($device->id)->delete();
        }, attempts: 3);

        return response()->json(['ok' => true]);
    }

    /** Only remove this session's registration (or own unbound legacy row). */
    public function destroy(Request $request): JsonResponse
    {
        $this->ensureSessionBindingReady();
        abort_unless($request->user()->hasValidRole(), 403);
        $data = $request->validate([
            'token' => ['required', 'string', 'max:512'],
        ]);

        $deleted = DeviceToken::where('user_id', $request->user()->id)
            ->where('token', $data['token'])
            ->where(fn ($query) => $query
                ->where('api_token_id', $request->attributes->get('api_token')?->id)
                ->orWhereNull('api_token_id'))
            ->delete();

        return response()->json(['ok' => true, 'deleted' => $deleted > 0]);
    }

    private function ensureSessionBindingReady(): void
    {
        // During staged deployment do not accidentally fall back to the
        // pre-migration, unbound registration path.
        abort_unless(Schema::hasColumns('device_tokens', ['api_token_id', 'registered_role', 'registration_id']),
            503, 'Pendaftaran notifikasi sementara belum tersedia. Coba buka kembali aplikasi setelah pembaruan.');
    }
}
