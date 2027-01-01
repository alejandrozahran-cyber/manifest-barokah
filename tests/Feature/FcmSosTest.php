<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\DeviceToken;
use App\Models\SosAlert;
use App\Models\User;
use App\Services\FcmService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Push SOS FCM sisi server: registrasi token perangkat,
 * hook SOS/ack/cancel, fail-soft tanpa kredensial, dan
 * pembersihan token UNREGISTERED. Tidak ada key asli di sini:
 * kredensial fixture dibuat sementara dari RSA hasil generate
 * di dalam tes, HTTP selalu di-fake.
 */
class FcmSosTest extends TestCase
{
    use RefreshDatabase;

    /** @var string[] file kredensial fixture untuk dibersihkan */
    private array $fixtureFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->fixtureFiles as $path) {
            @unlink($path);
        }
        parent::tearDown();
    }

    private function auth(User $user): array
    {
        [, $token] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$token];
    }

    private function registerDevice(User $user, string $token): void
    {
        $this->postJson('/api/device-token', ['token' => $token], $this->auth($user))
            ->assertOk()->assertJsonPath('ok', true);
    }

    /** FcmService palsu pencatat panggilan, diikat ke container. */
    private function fakeFcm(): FcmService
    {
        $fake = new class extends FcmService
        {
            public array $sosSent = [];

            public array $resolvedSent = [];

            public function sendSos(SosAlert $sos): int
            {
                $this->sosSent[] = $sos->id;

                return 1;
            }

            public function sendSosResolved(SosAlert $sos, ?int $actorUserId = null): int
            {
                $this->resolvedSent[] = [$sos->id, $actorUserId];

                return 1;
            }
        };
        $this->app->instance(FcmService::class, $fake);

        return $fake;
    }

    /**
     * Kredensial service account fixture: RSA digenerate di tes,
     * ditulis ke file sementara, config diarahkan ke sana.
     */
    private function configureFcmFixture(): void
    {
        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $this->assertNotFalse($key, 'openssl_pkey_new gagal di lingkungan tes');
        openssl_pkey_export($key, $pem);

        $path = tempnam(sys_get_temp_dir(), 'fcm-fixture-');
        file_put_contents($path, json_encode([
            'client_email' => 'fcm-uji@example.invalid',
            'private_key' => $pem,
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ]));
        $this->fixtureFiles[] = $path;

        config([
            'services.fcm.project_id' => 'proyek-uji',
            'services.fcm.credentials_path' => $path,
        ]);
        Cache::flush();
    }

    private function sosDari(User $sender): SosAlert
    {
        return SosAlert::create([
            'user_id' => $sender->id,
            'latitude' => -7.1,
            'longitude' => 107.6,
            'accuracy' => 12,
            'message' => 'bus mogok',
            'status' => 'aktif',
        ]);
    }

    public function test_token_tersimpan_milik_user_dan_pindah_dari_user_lain(): void
    {
        $a = User::factory()->tourLeader()->create();
        $b = User::factory()->owner()->create();

        $this->postJson('/api/device-token', [
            'token' => 'token-hp-bersama',
            'platform' => 'android',
            'app_version' => '1.0.0',
        ], $this->auth($a))->assertOk()->assertJsonPath('ok', true);
        $this->assertDatabaseHas('device_tokens', [
            'token' => 'token-hp-bersama',
            'user_id' => $a->id,
            'api_token_id' => $a->apiTokens()->firstOrFail()->id,
            'registered_role' => $a->normalizedRole(),
            'platform' => 'android',
            'app_version' => '1.0.0',
        ]);
        $this->assertNotNull(DeviceToken::firstOrFail()->last_seen_at);

        // Registrasi ulang token yang sama: perbarui, bukan duplikat.
        $this->postJson('/api/device-token', [
            'token' => 'token-hp-bersama',
            'app_version' => '1.1.0',
        ], $this->auth($a))->assertOk();
        $this->assertSame(1, DeviceToken::count());
        $this->assertDatabaseHas('device_tokens', [
            'token' => 'token-hp-bersama',
            'app_version' => '1.1.0',
            'platform' => 'android',
        ]);

        // HP yang sama login akun lain: token pindah pemilik.
        $this->postJson('/api/device-token', [
            'token' => 'token-hp-bersama',
            'platform' => 'android',
        ], $this->auth($b))->assertOk();
        $this->assertSame(1, DeviceToken::count());
        $this->assertDatabaseHas('device_tokens', [
            'token' => 'token-hp-bersama',
            'user_id' => $b->id,
        ]);
        $this->assertSame(1, $b->deviceTokens()->count());
        $this->assertSame(0, $a->deviceTokens()->count());
    }

    public function test_delete_token_hanya_milik_sendiri_dan_tamu_ditolak(): void
    {
        $a = User::factory()->tourLeader()->create();
        $b = User::factory()->tourLeader()->create();
        DeviceToken::create(['user_id' => $a->id, 'token' => 'token-a']);

        // Tamu tanpa login ditolak di kedua endpoint.
        $this->postJson('/api/device-token', ['token' => 'token-x'])
            ->assertUnauthorized();
        $this->deleteJson('/api/device-token', ['token' => 'token-a'])
            ->assertUnauthorized();

        // User lain tidak bisa menghapus token bukan miliknya.
        $this->deleteJson('/api/device-token', ['token' => 'token-a'],
            $this->auth($b))->assertOk()->assertJsonPath('deleted', false);
        $this->assertDatabaseHas('device_tokens', ['token' => 'token-a']);

        // Pemilik menghapus tokennya sendiri (logout).
        $this->deleteJson('/api/device-token', ['token' => 'token-a'],
            $this->auth($a))->assertOk()->assertJsonPath('deleted', true);
        $this->assertDatabaseMissing('device_tokens', ['token' => 'token-a']);

        // Token kosong tidak valid.
        $this->postJson('/api/device-token', [], $this->auth($a))
            ->assertUnprocessable();
    }

    public function test_sos_memicu_fcm_sekali_per_kejadian_bukan_tiap_update(): void
    {
        $fake = $this->fakeFcm();
        $leader = User::factory()->tourLeader()->create();
        $owner = User::factory()->owner()->create();

        $this->postJson('/api/sos', ['message' => 'tolong'],
            $this->auth($leader))->assertCreated();
        $sos = SosAlert::firstOrFail();
        $this->assertSame([$sos->id], $fake->sosSent);

        // Kirim lagi saat masih aktif = update posisi, tanpa push baru.
        $this->postJson('/api/sos', ['message' => 'tolong, derek'],
            $this->auth($leader))->assertOk();
        $this->assertSame([$sos->id], $fake->sosSent);

        // Sesudah ditangani lalu dikirim lagi = menyala ulang, push lagi.
        $this->postJson("/api/sos/{$sos->id}/ack", [],
            $this->auth($owner))->assertOk();
        $this->postJson('/api/sos', ['message' => 'tolong lagi'],
            $this->auth($leader))->assertOk();
        $this->assertSame([$sos->id, $sos->id], $fake->sosSent);
    }

    public function test_ack_dan_cancel_api_memicu_resolved_sekali_per_perubahan(): void
    {
        $fake = $this->fakeFcm();
        $leader = User::factory()->tourLeader()->create();
        $owner = User::factory()->owner()->create();

        $this->postJson('/api/sos', ['message' => 'tolong'],
            $this->auth($leader))->assertCreated();
        $sos = SosAlert::firstOrFail();

        $this->postJson("/api/sos/{$sos->id}/ack", [],
            $this->auth($owner))->assertOk();
        $this->assertSame([[$sos->id, $owner->id]], $fake->resolvedSent);

        // Ack ulang tanpa perubahan status: tanpa push resolved baru.
        $this->postJson("/api/sos/{$sos->id}/ack", [],
            $this->auth($owner))->assertOk();
        $this->assertCount(1, $fake->resolvedSent);

        // Pengirim membatalkan: resolved dengan aktor pengirim.
        $this->postJson("/api/sos/{$sos->id}/cancel", [],
            $this->auth($leader))->assertOk();
        $this->assertSame(
            [[$sos->id, $owner->id], [$sos->id, $leader->id]],
            $fake->resolvedSent
        );

        // Cancel ulang sesudah selesai: tanpa push baru.
        $this->postJson("/api/sos/{$sos->id}/cancel", [],
            $this->auth($leader))->assertOk();
        $this->assertCount(2, $fake->resolvedSent);
    }

    public function test_ack_dan_selesai_web_pantau_memicu_resolved(): void
    {
        $fake = $this->fakeFcm();
        $leader = User::factory()->tourLeader()->create();
        $owner = User::factory()->owner()->create();
        $sos = $this->sosDari($leader);

        $this->actingAs($owner)->post(route('pantau.sos.ack', $sos))
            ->assertRedirect();
        $this->assertSame([[$sos->id, $owner->id]], $fake->resolvedSent);

        $this->actingAs($owner)->post(route('pantau.sos.resolve', $sos))
            ->assertRedirect();
        $this->assertCount(2, $fake->resolvedSent);

        // Selesai ulang tanpa perubahan: tanpa push baru.
        $this->actingAs($owner)->post(route('pantau.sos.resolve', $sos))
            ->assertRedirect();
        $this->assertCount(2, $fake->resolvedSent);
    }

    public function test_fcm_belum_konfigurasi_sos_tetap_berhasil_tanpa_http(): void
    {
        config([
            'services.fcm.project_id' => null,
            'services.fcm.credentials_path' => null,
        ]);
        Http::fake();
        $leader = User::factory()->tourLeader()->create();
        $owner = User::factory()->owner()->create();
        $this->registerDevice($owner, 'token-owner');

        $this->postJson('/api/sos', ['message' => 'tolong'],
            $this->auth($leader))->assertCreated()->assertJsonPath('ok', true);
        $sos = SosAlert::firstOrFail();
        $this->postJson("/api/sos/{$sos->id}/ack", [],
            $this->auth($owner))->assertOk();

        Http::assertNothingSent();
    }

    public function test_chat_push_is_generic_and_only_for_eligible_members(): void
    {
        $sender = User::factory()->operasional()->create();
        $member = User::factory()->tourLeader()->create();
        $new = User::factory()->marketing()->create();
        $outsider = User::factory()->owner()->create();
        $group = DB::table('team_chat_groups')->insertGetId(['creator_id' => $sender->id, 'name' => 'Grup Privat Uji', 'client_id' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);
        $message = DB::table('team_chat_messages')->insertGetId(['group_id' => $group, 'sender_id' => $sender->id, 'client_id' => (string) Str::uuid(), 'kind' => 'text', 'body' => 'Konten privat', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([$sender, $member, $new] as $u) {
            DB::table('team_chat_members')->insert(['group_id' => $group, 'user_id' => $u->id, 'visible_after_id' => $u->id === $new->id ? $message : 0, 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ([$sender, $member, $new, $outsider] as $u) {
            $this->registerDevice($u, 'token-uji-'.$u->id);
        }
        $this->configureFcmFixture();
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['access_token' => 'access-token-uji', 'expires_in' => 3600]), 'fcm.googleapis.com/*' => Http::response(['name' => 'projects/proyek-uji/messages/chat'])]);
        $this->assertSame(1, app(FcmService::class)->sendTeamChat($group, $message, $sender->id));
        Http::assertSentCount(2);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'fcm.googleapis.com') && $r['message']['token'] === 'token-uji-'.$member->id && $r['message']['data'] === ['type' => 'team_chat'] && $r['message']['android']['priority'] === 'NORMAL');
    }

    public function test_send_sos_ke_token_penerima_lain_bukan_pengirim(): void
    {
        $this->configureFcmFixture();
        $leader = User::factory()->tourLeader()->create(['name' => 'Asep SOS']);
        $owner = User::factory()->owner()->create();
        $ops = User::factory()->operasional()->create();
        $this->registerDevice($leader, 'token-pengirim');
        $this->registerDevice($owner, 'token-owner');
        $this->registerDevice($ops, 'token-ops');
        $sos = $this->sosDari($leader);

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response([
                'access_token' => 'access-token-uji', 'expires_in' => 3600,
            ]),
            'fcm.googleapis.com/*' => Http::response([
                'name' => 'projects/proyek-uji/messages/1',
            ]),
        ]);

        $sent = app(FcmService::class)->sendSos($sos);

        $this->assertSame(2, $sent);
        // 1 tukar JWT + 2 kirim FCM (owner + ops, bukan pengirim).
        Http::assertSentCount(3);
        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'oauth2.googleapis.com')) {
                return false;
            }
            $data = $request->data();

            return ($data['grant_type'] ?? null)
                    === 'urn:ietf:params:oauth:grant-type:jwt-bearer'
                && substr_count((string) ($data['assertion'] ?? ''), '.') === 2;
        });
        Http::assertSent(function ($request) use ($sos) {
            if (! str_contains($request->url(), 'fcm.googleapis.com')) {
                return false;
            }
            $message = $request->data()['message'] ?? [];

            return ($message['token'] ?? null) !== 'token-pengirim'
                && ($message['data']['type'] ?? null) === 'sos'
                && ($message['data']['sos_id'] ?? null) === (string) $sos->id
                && $message['data'] === [
                    'type' => 'sos',
                    'sos_id' => (string) $sos->id,
                    'status' => 'aktif',
                    'event_version' => (string) ($sos->event_version ?? 1),
                ]
                && ($message['android']['priority'] ?? null) === 'HIGH'
                && ($message['android']['collapse_key'] ?? null) === 'sos-'.$sos->id;
        });
    }

    public function test_send_resolved_ke_semua_perangkat_termasuk_aktor_dan_pengirim(): void
    {
        $this->configureFcmFixture();
        $leader = User::factory()->tourLeader()->create();
        $owner = User::factory()->owner()->create();
        $this->registerDevice($leader, 'token-pengirim');
        $this->registerDevice($owner, 'token-owner');
        $this->registerDevice($owner, 'token-owner-hp-lain');
        $sos = $this->sosDari($leader);
        $sos->update(['status' => 'ditangani']);

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response([
                'access_token' => 'access-token-uji', 'expires_in' => 3600,
            ]),
            'fcm.googleapis.com/*' => Http::response([
                'name' => 'projects/proyek-uji/messages/2',
            ]),
        ]);

        // Owner yang ack di satu HP juga harus menghentikan alarm
        // di HP miliknya yang lain; pengirim tetap mendapat resolved.
        $sent = app(FcmService::class)->sendSosResolved($sos, $owner->id);

        $this->assertSame(3, $sent);
        Http::assertSentCount(4); // OAuth + 3 perangkat
        foreach (['token-pengirim', 'token-owner', 'token-owner-hp-lain'] as $token) {
            Http::assertSent(fn ($request) => str_contains($request->url(), 'fcm.googleapis.com')
                && $request['message']['token'] === $token
                && $request['message']['data'] === [
                    'type' => 'sos_resolved',
                    'sos_id' => (string) $sos->id,
                    'status' => 'ditangani',
                    'event_version' => (string) ($sos->event_version ?? 1),
                ]);
        }
    }

    public function test_token_unregistered_dibersihkan_token_sehat_tetap(): void
    {
        $this->configureFcmFixture();
        $leader = User::factory()->tourLeader()->create();
        $owner = User::factory()->owner()->create();
        $ops = User::factory()->operasional()->create();
        $this->registerDevice($owner, 'token-mati');
        $this->registerDevice($ops, 'token-sehat');
        $sos = $this->sosDari($leader);

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response([
                'access_token' => 'access-token-uji', 'expires_in' => 3600,
            ]),
            'fcm.googleapis.com/*' => function ($request) {
                $token = $request->data()['message']['token'] ?? '';

                return $token === 'token-mati'
                    ? Http::response(['error' => [
                        'code' => 404,
                        'message' => 'Requested entity was not found.',
                        'status' => 'UNREGISTERED',
                        'details' => [[
                            '@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError',
                            'errorCode' => 'UNREGISTERED',
                        ]],
                    ]], 404)
                    : Http::response(['name' => 'projects/proyek-uji/messages/3']);
            },
        ]);

        $sent = app(FcmService::class)->sendSos($sos);

        $this->assertSame(1, $sent);
        $this->assertDatabaseMissing('device_tokens', ['token' => 'token-mati']);
        $this->assertDatabaseHas('device_tokens', ['token' => 'token-sehat']);
    }
}
