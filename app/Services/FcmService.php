<?php

namespace App\Services;

use App\Models\DeviceToken;
use App\Models\SosAlert;
use App\Models\TourLeaderLocation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Push SOS darurat + mulai-berbagi-lokasi lewat Firebase
 * Cloud Messaging HTTP v1,
 * data-only prioritas tinggi: aplikasi Flutter yang memutuskan
 * bunyi alarm/getar/notifikasi, server hanya mengirim data.
 *
 * Kredensial dari config services.fcm: FCM_PROJECT_ID +
 * FCM_CREDENTIALS_PATH (file JSON service account di server,
 * DI LUAR public_html, tidak pernah masuk repo). Tanpa salah
 * satu, service diam (return 0) dan SOS tetap jalan lewat
 * polling/banner seperti sebelumnya.
 *
 * Fail-soft total: semua method menangkap Throwable, mencatat
 * warning tanpa token/secret, dan mengembalikan jumlah pesan
 * terkirim. Kegagalan FCM tidak boleh menggagalkan SOS.
 *
 * Penerima:
 * - sendSos: semua device token user SELAIN pengirim SOS.
 * - sendSosResolved: semua device token user SELAIN aktor
 *   ack/cancel — termasuk pengirim SOS, supaya alarm berhenti
 *   di HP mana pun yang masih menyala. Aktor dikecualikan
 *   karena dia yang baru saja menekan tombolnya.
 *
 * Di tes, service ini bisa diganti lewat binding container
 * (app->instance(FcmService::class, $fake)) atau Http::fake
 * dengan file kredensial fixture sementara.
 */
class FcmService
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    private const DEFAULT_TOKEN_URI = 'https://oauth2.googleapis.com/token';

    /** Kirim push SOS aktif. Return jumlah perangkat terkirim. */
    public function sendSos(SosAlert $sos): int
    {
        return $this->send($sos, 'sos', excludeUserId: $sos->user_id, ttlSeconds: 3600);
    }

    /**
     * Kirim push SOS ditangani/selesai agar alarm berhenti.
     * $actorUserId = user yang ack/cancel (web maupun API).
     */
    public function sendSosResolved(SosAlert $sos, ?int $actorUserId = null): int
    {
        return $this->send($sos, 'sos_resolved', excludeUserId: $actorUserId, ttlSeconds: 600);
    }

    /**
     * Push seseorang mulai berbagi lokasi langsung
     * (type=sharelock_started): notifikasi biasa, BUKAN
     * alarm SOS. Sekali per sesi mulai (controller hanya
     * memanggil saat transisi mati -> nyala), ke semua
     * perangkat selain pengirim, TTL pendek.
     */
    public function sendSharelockStarted(TourLeaderLocation $location): int
    {
        try {
            $projectId = trim((string) config('services.fcm.project_id', ''));
            $credentialsPath = trim((string) config('services.fcm.credentials_path', ''));
            if ($projectId === '' || $credentialsPath === '') {
                return 0;
            }
            $devices = DeviceToken::query()
                ->where('user_id', '!=', $location->user_id)->get();
            if ($devices->isEmpty()) {
                return 0;
            }
            $accessToken = $this->accessToken($credentialsPath);
            if ($accessToken === null) {
                return 0;
            }
            $location->loadMissing('user', 'trip', 'report');
            $data = [
                'type' => 'sharelock_started',
                'sender_name' => (string) ($location->user?->name ?? ''),
                'sender_username' => (string) ($location->user?->username ?? ''),
                'trip' => (string) ($location->report?->trip_name
                    ?? $location->trip?->name ?? ''),
                'expires_at' => $location->sharing_until?->toIso8601String() ?? '',
                'remaining_label' => (string) ($location->remainingLabel() ?? ''),
                'created_at' => $location->sharing_started_at?->toIso8601String() ?? '',
            ];
            if ($location->latitude !== null) {
                $data['lat'] = (string) $location->latitude;
            }
            if ($location->longitude !== null) {
                $data['lng'] = (string) $location->longitude;
            }
            $url = 'https://fcm.googleapis.com/v1/projects/'
                .rawurlencode($projectId).'/messages:send';
            $sent = 0;
            foreach ($devices as $device) {
                try {
                    $response = Http::withToken($accessToken)
                        ->timeout(5)->connectTimeout(3)
                        ->post($url, ['message' => [
                            'token' => $device->token,
                            'data' => $data,
                            'android' => [
                                'priority' => 'NORMAL',
                                'ttl' => '900s',
                                'collapse_key' => 'sharelock-'.$location->user_id,
                            ],
                        ]]);
                    if ($response->successful()) {
                        $sent++;
                    } elseif ($this->isDeadToken($response->json())) {
                        $device->delete();
                    }
                } catch (Throwable) {
                    // Satu perangkat gagal tidak menggagalkan sesi.
                }
            }

            return $sent;
        } catch (Throwable $e) {
            Log::warning('Push FCM sharelock_started gagal.', [
                'user_id' => $location->user_id,
                'error' => $e->getMessage(),
            ]);

            return 0;
        }
    }

    /** Send a generic, non-SOS chat notice only to the current eligible group members. */
    public function sendTeamChat(int $group, int $message, int $sender): int
    {
        try {
            $project = trim((string) config('services.fcm.project_id', ''));
            $credentials = trim((string) config('services.fcm.credentials_path', ''));
            if ($project === '' || $credentials === '') {
                return 0;
            }
            $recipients = DB::table('team_chat_members')->where('group_id', $group)
                ->where('visible_after_id', '<', $message)->where('user_id', '!=', $sender)->pluck('user_id');
            $devices = DeviceToken::whereIn('user_id', $recipients)->whereHas('user', fn ($q) => $q->whereIn(DB::raw('LOWER(TRIM(role))'), ['operasional', 'marketing', 'tour_leader', 'owner']))->orderByDesc('last_seen_at')->limit(100)->get();
            if ($devices->isEmpty() || ($access = $this->accessToken($credentials)) === null) {
                return 0;
            }
            $url = 'https://fcm.googleapis.com/v1/projects/'.rawurlencode($project).'/messages:send';
            $sent = 0;
            foreach ($devices as $device) {
                try {
                    $res = Http::withToken($access)->timeout(3)->connectTimeout(2)->post($url, ['message' => [
                        'token' => $device->token,
                        'data' => ['type' => 'team_chat'],
                        'android' => ['priority' => 'NORMAL', 'ttl' => '300s', 'collapse_key' => 'team-chat'],
                    ]]);
                    if ($res->successful()) {
                        $sent++;
                    } elseif ($this->isDeadToken($res->json())) {
                        $device->delete();
                    }
                } catch (Throwable) {
                    // Background delivery is best-effort; saved messages remain available.
                }
            }

            return $sent;
        } catch (Throwable) {
            Log::warning('Push obrolan tim gagal.');

            return 0;
        }
    }

    private function send(SosAlert $sos, string $type, ?int $excludeUserId, int $ttlSeconds): int
    {
        try {
            $projectId = trim((string) config('services.fcm.project_id', ''));
            $credentialsPath = trim((string) config('services.fcm.credentials_path', ''));
            if ($projectId === '' || $credentialsPath === '') {
                Log::info('FCM SOS dilewati: FCM_PROJECT_ID/FCM_CREDENTIALS_PATH belum diisi.', [
                    'sos_id' => $sos->id, 'type' => $type,
                ]);

                return 0;
            }

            $devices = DeviceToken::query()
                ->when($excludeUserId !== null,
                    fn ($q) => $q->where('user_id', '!=', $excludeUserId))
                ->get();
            if ($devices->isEmpty()) {
                return 0;
            }

            $accessToken = $this->accessToken($credentialsPath);
            if ($accessToken === null) {
                return 0;
            }

            $data = $this->payload($sos, $type);
            $url = 'https://fcm.googleapis.com/v1/projects/'
                .rawurlencode($projectId).'/messages:send';
            $sent = 0;

            foreach ($devices as $device) {
                try {
                    $response = Http::withToken($accessToken)
                        ->timeout(5)->connectTimeout(3)
                        ->post($url, ['message' => [
                            'token' => $device->token,
                            'data' => $data,
                            'android' => [
                                'priority' => 'HIGH',
                                'ttl' => $ttlSeconds.'s',
                                'collapse_key' => 'sos-'.$sos->id,
                            ],
                        ]]);

                    if ($response->successful()) {
                        $sent++;

                        continue;
                    }

                    if ($response->status() === 401) {
                        // Access token basi/dicabut: jangan pakai
                        // cache yang sama pada kiriman berikutnya.
                        Cache::forget($this->cacheKey($credentialsPath));
                    }
                    if ($this->isDeadToken($response->json())) {
                        $device->delete();
                    }
                    Log::warning('FCM SOS gagal untuk satu perangkat.', [
                        'sos_id' => $sos->id,
                        'type' => $type,
                        'http_status' => $response->status(),
                        'fcm_status' => $response->json('error.status'),
                    ]);
                } catch (Throwable $e) {
                    Log::warning('FCM SOS error untuk satu perangkat.', [
                        'sos_id' => $sos->id,
                        'type' => $type,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            return $sent;
        } catch (Throwable $e) {
            Log::warning('FCM SOS gagal total (SOS tetap tercatat).', [
                'sos_id' => $sos->id,
                'type' => $type,
                'error' => $e->getMessage(),
            ]);

            return 0;
        }
    }

    /** Data payload: semua nilai string (syarat FCM data). */
    private function payload(SosAlert $sos, string $type): array
    {
        $sender = $sos->user;
        $data = [
            'type' => $type,
            'sos_id' => (string) $sos->id,
            'status' => (string) $sos->status,
            'sender_name' => (string) ($sender?->name ?? ''),
            'sender_username' => (string) ($sender?->username ?? ''),
            'created_at' => $sos->created_at?->toIso8601String() ?? '',
        ];
        if ($sos->latitude !== null) {
            $data['lat'] = (string) $sos->latitude;
        }
        if ($sos->longitude !== null) {
            $data['lng'] = (string) $sos->longitude;
        }
        if ($sos->accuracy !== null) {
            $data['accuracy'] = (string) $sos->accuracy;
        }

        return $data;
    }

    /**
     * Token ditolak permanen oleh FCM (aplikasi di-uninstall /
     * token tidak valid) -> hapus dari database. INVALID_ARGUMENT
     * hanya bila pesannya soal registration token, bukan payload.
     */
    private function isDeadToken(mixed $body): bool
    {
        if (! is_array($body)) {
            return false;
        }
        $status = (string) ($body['error']['status'] ?? '');
        $message = (string) ($body['error']['message'] ?? '');
        foreach ((array) ($body['error']['details'] ?? []) as $detail) {
            if (is_array($detail) && ($detail['errorCode'] ?? null) === 'UNREGISTERED') {
                return true;
            }
        }
        if ($status === 'UNREGISTERED') {
            return true;
        }

        return $status === 'INVALID_ARGUMENT'
            && stripos($message, 'token') !== false;
    }

    /**
     * Access token OAuth2 dari service account: JWT RS256
     * ditandatangani manual (openssl_sign) lalu ditukar ke
     * token_uri Google. Di-cache ±50 menit (token Google
     * berlaku 60 menit). Null bila kredensial tidak valid.
     */
    private function accessToken(string $credentialsPath): ?string
    {
        return Cache::remember(
            $this->cacheKey($credentialsPath),
            now()->addMinutes(50),
            function () use ($credentialsPath) {
                $credentials = $this->readCredentials($credentialsPath);
                if ($credentials === null) {
                    return null;
                }

                $tokenUri = $credentials['token_uri'] ?? self::DEFAULT_TOKEN_URI;
                $jwt = $this->signJwt($credentials, $tokenUri);
                if ($jwt === null) {
                    return null;
                }

                $response = Http::asForm()->timeout(5)->connectTimeout(3)
                    ->post($tokenUri, [
                        'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                        'assertion' => $jwt,
                    ]);
                $token = $response->json('access_token');
                if (! $response->successful() || ! is_string($token) || $token === '') {
                    Log::warning('FCM: tukar JWT ke access token gagal.', [
                        'http_status' => $response->status(),
                    ]);

                    return null;
                }

                return $token;
            }
        );
    }

    private function cacheKey(string $credentialsPath): string
    {
        // Tanpa secret: cukup sidik jari path + project.
        return 'fcm.access_token.'.sha1(
            $credentialsPath.'|'.(string) config('services.fcm.project_id', '')
        );
    }

    /** @return array{client_email:string, private_key:string, token_uri?:string}|null */
    private function readCredentials(string $credentialsPath): ?array
    {
        if (! is_readable($credentialsPath)) {
            Log::warning('FCM: file kredensial service account tidak terbaca.');

            return null;
        }
        $decoded = json_decode((string) file_get_contents($credentialsPath), true);
        if (! is_array($decoded)
            || empty($decoded['client_email'])
            || empty($decoded['private_key'])) {
            Log::warning('FCM: file kredensial service account tidak valid.');

            return null;
        }

        return $decoded;
    }

    private function signJwt(array $credentials, string $tokenUri): ?string
    {
        $now = time();
        $segments = [
            $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
            $this->base64Url(json_encode([
                'iss' => $credentials['client_email'],
                'scope' => self::SCOPE,
                'aud' => $tokenUri,
                'iat' => $now,
                'exp' => $now + 3600,
            ])),
        ];
        $signingInput = implode('.', $segments);
        $signature = '';
        $signed = openssl_sign(
            $signingInput,
            $signature,
            $credentials['private_key'],
            OPENSSL_ALGO_SHA256
        );
        if ($signed !== true) {
            Log::warning('FCM: tanda tangan JWT service account gagal.');

            return null;
        }
        $segments[] = $this->base64Url($signature);

        return implode('.', $segments);
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
