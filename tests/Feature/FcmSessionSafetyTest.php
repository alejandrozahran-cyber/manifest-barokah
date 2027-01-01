<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\DeviceToken;
use App\Models\SosAlert;
use App\Models\TourLeaderLocation;
use App\Models\User;
use App\Services\FcmService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class FcmSessionSafetyTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: ApiToken, 1: array<string, string>} */
    private function bearerSession(User $user): array
    {
        [$record, $plain] = ApiToken::issue($user);

        return [$record, ['Authorization' => 'Bearer '.$plain]];
    }

    private function register(string $fcmToken, array $headers): void
    {
        $this->postJson('/api/device-token', ['token' => $fcmToken, 'platform' => 'android'], $headers)
            ->assertOk()->assertJsonPath('ok', true);
    }

    private function sos(User $user): SosAlert
    {
        return SosAlert::create([
            'user_id' => $user->id,
            'latitude' => -7.1,
            'longitude' => 107.1,
            'accuracy' => 12,
            'message' => 'Lokasi pribadi uji',
            'status' => 'aktif',
        ]);
    }

    private function configureFakeFcm(): void
    {
        // Use a synthetic OAuth cache entry; no real credential file or
        // network access is needed to exercise the real delivery service.
        $path = '/tmp/not-a-real-fcm-credential.json';
        config(['services.fcm.project_id' => 'fcm-safety-fixture', 'services.fcm.credentials_path' => $path]);
        Cache::put('fcm.access_token.'.sha1($path.'|fcm-safety-fixture'), 'fake-access-token', 3600);
        Http::preventStrayRequests();
    }

    private function assertOnlySosSignal(SosAlert $sos, string $token): void
    {
        Http::assertSent(fn ($request) => $request['message']['token'] === $token
            && $request['message']['data'] === [
                'type' => 'sos',
                'sos_id' => (string) $sos->id,
                'status' => 'aktif',
                'event_version' => (string) ($sos->event_version ?? 1),
            ]);
    }

    public function test_revoking_one_api_session_removes_only_its_push_registration(): void
    {
        $user = User::factory()->owner()->create();
        [$a, $headersA] = $this->bearerSession($user);
        [$b, $headersB] = $this->bearerSession($user);
        $this->register('device-a', $headersA);
        $this->register('device-b', $headersB);

        $this->deleteJson("/api/tokens/{$b->id}", [], $headersA)->assertOk();
        $this->getJson('/api/me', $headersB)->assertUnauthorized();
        $this->assertDatabaseMissing('device_tokens', ['api_token_id' => $b->id]);
        $this->assertDatabaseHas('device_tokens', ['api_token_id' => $a->id, 'token' => 'device-a']);
        $this->getJson('/api/me', $headersA)->assertOk();

        $sos = $this->sos(User::factory()->tourLeader()->create());
        $this->configureFakeFcm();
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'sent'])]);
        $this->assertSame(1, app(FcmService::class)->sendSos($sos));
        Http::assertSentCount(1);
        $this->assertOnlySosSignal($sos, 'device-a');
        Http::assertNotSent(fn ($request) => $request['message']['token'] === 'device-b');
    }

    public function test_logout_bulk_revoke_password_change_and_admin_reset_remove_bound_devices(): void
    {
        $user = User::factory()->operasional()->create();
        [$a, $headersA] = $this->bearerSession($user);
        [$b, $headersB] = $this->bearerSession($user);
        [$c, $headersC] = $this->bearerSession($user);
        $this->register('device-a', $headersA);
        $this->register('device-b', $headersB);
        $this->register('device-c', $headersC);

        $this->postJson('/api/logout', [], $headersC)->assertOk();
        $this->assertDatabaseMissing('device_tokens', ['api_token_id' => $c->id]);
        $this->postJson('/api/tokens/revoke-others', [], $headersA)->assertOk()->assertJsonPath('data.revoked', 1);
        $this->assertDatabaseMissing('device_tokens', ['api_token_id' => $b->id]);
        $this->assertDatabaseHas('device_tokens', ['api_token_id' => $a->id]);

        $old = Str::random(20);
        $new = Str::random(20);
        $user->update(['password' => Hash::make($old)]);
        $this->postJson('/api/change-password', [
            'current_password' => $old, 'password' => $new, 'password_confirmation' => $new,
        ], $headersA)->assertOk();
        $this->assertDatabaseMissing('device_tokens', ['user_id' => $user->id]);

        $leader = User::factory()->tourLeader()->create();
        [$leaderToken, $leaderHeaders] = $this->bearerSession($leader);
        $this->register('leader-device', $leaderHeaders);
        [, $ownerHeaders] = $this->bearerSession(User::factory()->owner()->create());
        $password = Str::random(20);
        $this->postJson("/api/pantau/accounts/{$leader->id}/reset-password", [
            'password' => $password, 'password_confirmation' => $password,
        ], $ownerHeaders)->assertOk();
        $this->assertDatabaseMissing('device_tokens', ['api_token_id' => $leaderToken->id]);
        $this->getJson('/api/me', $leaderHeaders)->assertUnauthorized();
    }

    public function test_legacy_expired_unsafe_role_and_invalid_scope_never_receive_any_push(): void
    {
        $legacy = User::factory()->operasional()->create();
        DeviceToken::create(['user_id' => $legacy->id, 'token' => 'legacy']);
        $expired = User::factory()->owner()->create();
        [$expiredSession, $expiredHeaders] = $this->bearerSession($expired);
        $this->register('expired', $expiredHeaders);
        $expiredSession->update(['expires_at' => now()->subDay()]);
        $invalidScope = User::factory()->owner()->create();
        [$invalidSession, $invalidHeaders] = $this->bearerSession($invalidScope);
        $this->register('invalid-scope', $invalidHeaders);
        $invalidSession->update(['abilities' => []]);
        $roleChanged = User::factory()->owner()->create();
        [, $roleHeaders] = $this->bearerSession($roleChanged);
        $this->register('changed-role', $roleHeaders);
        $roleChanged->update(['role' => User::ROLE_MARKETING]);
        $locked = User::factory()->owner()->create();
        [, $lockedHeaders] = $this->bearerSession($locked);
        $this->register('locked-password', $lockedHeaders);
        $locked->update(['must_change_password' => true]);

        $valid = User::factory()->tourLeader()->create();
        [$validSession, $validHeaders] = $this->bearerSession($valid);
        $this->register('valid', $validHeaders);
        // Seed a corrupted binding with a mismatching session's owner.
        DeviceToken::create([
            'user_id' => $legacy->id, 'api_token_id' => $validSession->id,
            'registered_role' => $legacy->normalizedRole(), 'registration_id' => (string) Str::uuid(), 'token' => 'mismatched',
        ]);
        $sender = User::factory()->tourLeader()->create(['name' => 'Nama pribadi uji']);
        $sos = $this->sos($sender);
        $location = new TourLeaderLocation([
            'user_id' => $sender->id, 'latitude' => -7.1, 'longitude' => 107.1,
        ]);
        $group = DB::table('team_chat_groups')->insertGetId([
            'creator_id' => $sender->id, 'name' => 'Grup privat uji', 'client_id' => (string) Str::uuid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $message = DB::table('team_chat_messages')->insertGetId([
            'group_id' => $group, 'sender_id' => $sender->id, 'client_id' => (string) Str::uuid(),
            'kind' => 'text', 'body' => 'Isi pribadi uji', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([$sender, $legacy, $expired, $invalidScope, $roleChanged, $locked, $valid] as $user) {
            DB::table('team_chat_members')->insert([
                'group_id' => $group, 'user_id' => $user->id, 'visible_after_id' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $this->configureFakeFcm();
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'sent'])]);

        $service = app(FcmService::class);
        $this->assertSame(1, $service->sendSos($sos));
        $this->assertSame(1, $service->sendSharelockStarted($location));
        $this->assertSame(1, $service->sendTeamChat($group, $message, $sender->id));
        $this->assertSame(1, $service->sendSosResolved($sos, $sender->id));
        Http::assertSentCount(4);
        Http::assertNotSent(fn ($request) => $request['message']['token'] !== 'valid');
        Http::assertSent(fn ($request) => $request['message']['data'] === ['type' => 'sharelock_started']);
        Http::assertSent(fn ($request) => $request['message']['data'] === ['type' => 'team_chat']);
    }

    public function test_installation_rebinds_to_new_session_and_delayed_old_request_cannot_reclaim_it(): void
    {
        $userA = User::factory()->owner()->create();
        $userB = User::factory()->operasional()->create();
        [$a, $headersA] = $this->bearerSession($userA);
        [$b, $headersB] = $this->bearerSession($userB);
        $this->register('shared-device', $headersA);
        $this->register('shared-device', $headersB);
        $this->assertDatabaseHas('device_tokens', ['token' => 'shared-device', 'user_id' => $userB->id, 'api_token_id' => $b->id]);

        $this->postJson('/api/device-token', ['token' => 'shared-device'], $headersA)->assertConflict();
        $this->deleteJson('/api/device-token', ['token' => 'shared-device'], $headersA)
            ->assertOk()->assertJsonPath('deleted', false);
        $this->postJson('/api/logout', [], $headersA)->assertOk();
        $this->assertDatabaseHas('device_tokens', ['token' => 'shared-device', 'api_token_id' => $b->id]);
        $this->assertDatabaseMissing('device_tokens', ['api_token_id' => $a->id]);
        $this->register('rotated-token', $headersB);
        $this->assertDatabaseMissing('device_tokens', ['token' => 'shared-device']);
        $this->assertDatabaseHas('device_tokens', ['token' => 'rotated-token', 'api_token_id' => $b->id]);
    }

    public function test_same_idempotency_key_in_second_session_rebinds_legacy_registration(): void
    {
        $user = User::factory()->owner()->create();
        DeviceToken::create(['user_id' => $user->id, 'token' => 'legacy-device']);
        [$a, $headersA] = $this->bearerSession($user);
        [$b, $headersB] = $this->bearerSession($user);
        $key = ['Idempotency-Key' => 'same-request-in-two-sessions'];
        $this->register('legacy-device', $headersA + $key);
        $this->assertDatabaseHas('device_tokens', ['token' => 'legacy-device', 'api_token_id' => $a->id]);
        $this->register('legacy-device', $headersB + $key);
        $this->assertDatabaseHas('device_tokens', ['token' => 'legacy-device', 'api_token_id' => $b->id]);
        $this->postJson('/api/logout', [], $headersA)->assertOk();
        $this->assertDatabaseHas('device_tokens', ['token' => 'legacy-device', 'api_token_id' => $b->id]);
        $this->getJson('/api/me', $headersA)->assertUnauthorized();
    }

    public function test_dispatch_rechecks_session_revoked_during_previous_send_and_dead_token_cleanup_is_scoped(): void
    {
        $a = User::factory()->owner()->create();
        $b = User::factory()->operasional()->create();
        $replacement = User::factory()->tourLeader()->create();
        [$aSession, $aHeaders] = $this->bearerSession($a);
        [$bSession, $bHeaders] = $this->bearerSession($b);
        [$replacementSession] = $this->bearerSession($replacement);
        $this->register('device-a', $aHeaders);
        $this->register('device-b', $bHeaders);
        $sos = $this->sos(User::factory()->tourLeader()->create());
        $this->configureFakeFcm();
        Http::fake(['fcm.googleapis.com/*' => function ($request) use ($aSession, $bSession, $replacement, $replacementSession) {
            $token = $request['message']['token'];
            $other = $token === 'device-a' ? $bSession : $aSession;
            // After the original recipient list has been read, revoke
            // whichever device would be sent next and rebind the current
            // token while provider's stale UNREGISTERED response is returned.
            $other->delete();
            DeviceToken::where('token', $token)->update([
                'user_id' => $replacement->id,
                'api_token_id' => $replacementSession->id,
                'registered_role' => $replacement->normalizedRole(), 'registration_id' => (string) Str::uuid(),
            ]);

            return Http::response(['error' => ['status' => 'UNREGISTERED']], 404);
        }]);

        $this->assertSame(0, app(FcmService::class)->sendSos($sos));
        Http::assertSentCount(1);
        $this->assertSame(1, DeviceToken::count());
        $this->assertDatabaseHas('device_tokens', ['api_token_id' => $replacementSession->id]);
    }

    public function test_stale_provider_error_does_not_delete_registration_refreshed_in_same_session(): void
    {
        $user = User::factory()->owner()->create();
        [$session, $headers] = $this->bearerSession($user);
        $this->register('device', $headers);
        $before = DeviceToken::where('api_token_id', $session->id)->firstOrFail()->registration_id;
        $sos = $this->sos(User::factory()->tourLeader()->create());
        $this->configureFakeFcm();
        Http::fake(['fcm.googleapis.com/*' => function () use ($headers) {
            // The same installation may register again while an older
            // push request is in flight (provider returns stale error).
            $this->register('device', $headers);

            return Http::response(['error' => ['status' => 'UNREGISTERED']], 404);
        }]);
        $this->assertSame(0, app(FcmService::class)->sendSos($sos));
        Http::assertSentCount(1);
        $after = DeviceToken::where('api_token_id', $session->id)->firstOrFail()->registration_id;
        $this->assertNotSame($before, $after);
    }

    public function test_api_token_cap_and_account_deletion_cascade_bound_devices(): void
    {
        $user = User::factory()->owner()->create();
        [$first, $firstHeaders] = $this->bearerSession($user);
        $this->register('first-device', $firstHeaders);
        for ($i = 0; $i < ApiToken::MAX_PER_USER; $i++) {
            $this->bearerSession($user);
        }
        $this->assertDatabaseMissing('api_tokens', ['id' => $first->id]);
        $this->assertDatabaseMissing('device_tokens', ['token' => 'first-device']);
        [, $headers] = $this->bearerSession($user);
        $this->register('last-device', $headers);
        $user->delete();
        $this->assertDatabaseMissing('device_tokens', ['token' => 'last-device']);
    }
}
