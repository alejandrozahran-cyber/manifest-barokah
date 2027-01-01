<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\SosAlert;
use App\Models\TourLeaderLocation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SharelockSafetyRegressionTest extends TestCase
{
    use RefreshDatabase;

    private function authFor(User $user): array
    {
        [, $token] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$token];
    }

    private function position(int $timestamp, array $extra = []): array
    {
        return $extra + ['latitude' => -6.9, 'longitude' => 107.1, 'accuracy' => 12,
            'client_timestamp' => $timestamp];
    }

    public function test_stale_and_out_of_order_gps_never_replace_the_newest_fix(): void
    {
        $now = now()->startOfSecond();
        $this->travelTo($now);
        $user = User::factory()->tourLeader()->create();
        $headers = $this->authFor($user);
        $session = (string) Str::uuid();

        $this->postJson('/api/sharelock/location', $this->position($now->getTimestampMs(), [
            'start' => true, 'session_id' => $session,
        ]), $headers)->assertOk()->assertJsonPath('session_id', $session)
            ->assertJsonPath('position_accepted', true);

        $this->travel(1)->minutes();
        foreach ([$now->copy()->subHours(6), $now->copy()->subSeconds(30), $now->copy()->addDays(2)] as $bad) {
            $this->postJson('/api/sharelock/location', $this->position($bad->getTimestampMs(), [
                'latitude' => -7.2, 'session_id' => $session,
            ]), $headers)->assertOk()->assertJsonPath('position_accepted', false);
        }

        $loc = TourLeaderLocation::where('user_id', $user->id)->firstOrFail();
        $this->assertEqualsWithDelta(-6.9, (float) $loc->latitude, 0.000001);
        $this->assertEquals($now, $loc->client_recorded_at);
        $this->assertEquals($now, $loc->recorded_at);
        $this->getJson('/api/sharelock/status', $headers)->assertOk()->assertJsonFragment([
            'user_id' => $user->id, 'state' => 'nyala',
            'location_age_seconds' => 60, 'location_source' => 'gps',
        ]);

        $this->travel(6)->minutes();
        $this->postJson('/api/sharelock/location', $this->position($now->getTimestampMs(), [
            'latitude' => -7.4, 'session_id' => $session,
        ]), $headers)->assertOk()->assertJsonPath('position_accepted', false)
            ->assertJsonPath('location_stale', true);
        $this->getJson('/api/sharelock/status', $headers)->assertOk()->assertJsonFragment([
            'user_id' => $user->id, 'state' => 'basi', 'location_source' => 'gps',
        ]);
    }

    public function test_new_session_rejects_old_ping_and_old_stop_even_while_sos_active(): void
    {
        $this->freezeTime();
        $user = User::factory()->tourLeader()->create();
        $headers = $this->authFor($user);
        $first = (string) Str::uuid();
        $second = (string) Str::uuid();
        $this->postJson('/api/sharelock/location', $this->position(now()->getTimestampMs(), [
            'start' => true, 'session_id' => $first,
        ]), $headers)->assertOk();
        $this->postJson('/api/sos', ['message' => 'synthetic emergency'], $headers)->assertCreated();

        $this->travel(2)->seconds();
        $this->postJson('/api/sharelock/stop', ['session_id' => $first], $headers)
            ->assertOk()->assertJsonPath('sharing', false);
        $this->postJson('/api/sharelock/location', $this->position(now()->getTimestampMs(), [
            'session_id' => $first,
        ]), $headers)->assertUnprocessable()->assertJsonPath('expired', true);
        $this->postJson('/api/sharelock/location', $this->position(now()->getTimestampMs(), [
            'start' => true, 'session_id' => $first,
        ]), $headers)->assertUnprocessable();

        $this->travel(2)->seconds();
        $this->postJson('/api/sharelock/location', $this->position(now()->getTimestampMs(), [
            'start' => true, 'session_id' => $second,
        ]), $headers)->assertOk()->assertJsonPath('session_id', $second);
        $this->postJson('/api/sharelock/stop', ['session_id' => $first], $headers)->assertConflict();
        $this->postJson('/api/sharelock/location', $this->position(now()->getTimestampMs(), [
            'session_id' => $first,
        ]), $headers)->assertUnprocessable();
        $this->assertSame(1, TourLeaderLocation::where('user_id', $user->id)->where('sharing', true)->count());
        $this->assertSame($second, TourLeaderLocation::where('user_id', $user->id)->where('sharing', true)->value('session_id'));
        // Old installed clients can still explicitly stop the current own session.
        $this->postJson('/api/sharelock/stop', [], $headers)->assertOk()->assertJsonPath('sharing', false);
    }

    public function test_scoped_stop_before_first_start_arrives_prevents_delayed_start(): void
    {
        $this->freezeTime();
        $user = User::factory()->tourLeader()->create();
        $headers = $this->authFor($user);
        $old = (string) Str::uuid();
        $new = (string) Str::uuid();
        $this->postJson('/api/sharelock/stop', ['session_id' => $old], $headers)->assertOk();
        $this->travel(2)->seconds();
        $this->postJson('/api/sharelock/location', $this->position(now()->getTimestampMs(), [
            'start' => true, 'session_id' => $old,
        ]), $headers)->assertUnprocessable()->assertJsonPath('expired', true);
        $this->postJson('/api/sharelock/location', $this->position(now()->getTimestampMs(), [
            'start' => true, 'session_id' => $new,
        ]), $headers)->assertOk();
        $this->travel(1)->seconds();
        $this->postJson('/api/sharelock/location', $this->position(now()->getTimestampMs(), [
            'start' => true, 'session_id' => (string) Str::uuid(),
        ]), $headers)->assertUnprocessable();
        $this->assertSame($new, TourLeaderLocation::where('user_id', $user->id)->where('sharing', true)->value('session_id'));
    }

    public function test_sos_reports_location_provenance_and_versions_independently_of_created_time(): void
    {
        $this->freezeTime();
        $user = User::factory()->tourLeader()->create();
        $headers = $this->authFor($user);
        $owner = User::factory()->owner()->create();
        $ownerHeaders = $this->authFor($owner);
        $old = now()->subDays(4);
        TourLeaderLocation::create(['user_id' => $user->id, 'latitude' => -7.5, 'longitude' => 107.3,
            'accuracy' => 20, 'sharing' => false, 'recorded_at' => $old, 'client_recorded_at' => $old]);
        $sos = $this->postJson('/api/sos', ['message' => 'synthetic emergency'], $headers)
            ->assertCreated()->assertJsonPath('sos.location_source', 'last_known')
            ->assertJsonPath('sos.location_stale', true)
            ->assertJsonPath('sos.location_age_seconds', 345600)
            ->assertJsonPath('sos.event_version', 1)->json('sos.id');
        $this->postJson('/api/sos/'.$sos.'/ack', [], $ownerHeaders)->assertOk()
            ->assertJsonPath('sos.event_version', 2)->assertJsonPath('sos.status', 'ditangani');
        $this->postJson('/api/sos', $this->position(now()->getTimestampMs()), $headers)
            ->assertOk()->assertJsonPath('sos.event_version', 3)->assertJsonPath('sos.location_source', 'gps');
        $this->assertSame(1, SosAlert::where('user_id', $user->id)->where('status', '!=', 'selesai')->count());
        $this->postJson('/api/sos/'.$sos.'/cancel', [], $headers)->assertOk()
            ->assertJsonPath('sos.event_version', 4)->assertJsonPath('sos.status', 'selesai');
        $this->postJson('/api/sos/'.$sos.'/cancel', [], $headers)->assertOk()->assertJsonPath('sos.event_version', 4);
        $other = User::factory()->tourLeader()->create();
        $this->postJson('/api/sos', ['latitude' => 0], $this->authFor($other))->assertCreated()
            ->assertJsonPath('sos.location_source', 'unavailable')->assertJsonPath('sos.lat', null);
    }

    public function test_repeated_sos_unverified_coordinates_cannot_replace_known_fix(): void
    {
        $this->freezeTime();
        $user = User::factory()->tourLeader()->create();
        $headers = $this->authFor($user);
        $this->postJson('/api/sos', $this->position(now()->getTimestampMs()), $headers)
            ->assertCreated()->assertJsonPath('sos.location_source', 'gps');
        $this->travel(2)->minutes();
        $this->postJson('/api/sos', ['latitude' => -8.1, 'longitude' => 108.2, 'accuracy' => 5], $headers)
            ->assertOk()->assertJsonPath('sos.location_source', 'gps')
            ->assertJsonPath('sos.location_age_seconds', 120);
        $alert = SosAlert::where('user_id', $user->id)->firstOrFail();
        $this->assertEqualsWithDelta(-6.9, (float) $alert->latitude, 0.000001);
        $this->assertEqualsWithDelta(107.1, (float) $alert->longitude, 0.000001);
        $other = User::factory()->tourLeader()->create();
        $this->postJson('/api/sos', ['latitude' => -8.1, 'longitude' => 108.2], $this->authFor($other))
            ->assertCreated()->assertJsonPath('sos.location_source', 'server_received')
            ->assertJsonPath('sos.location_recorded_at', null);
    }

    public function test_preexisting_stale_gps_is_not_marked_live_just_because_receipt_is_recent(): void
    {
        $user = User::factory()->tourLeader()->create();
        TourLeaderLocation::create(['user_id' => $user->id, 'latitude' => -7, 'longitude' => 107,
            'sharing' => true, 'recorded_at' => now(), 'client_recorded_at' => now()->subHours(6)]);
        $headers = $this->authFor($user);
        $this->getJson('/api/sharelock/status', $headers)->assertOk()->assertJsonFragment([
            'user_id' => $user->id, 'state' => 'basi', 'location_stale' => true,
        ]);
    }
}
