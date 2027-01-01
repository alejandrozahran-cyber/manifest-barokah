<?php

namespace Tests\Feature;

use App\Models\AdminNotification;
use App\Models\ApiToken;
use App\Models\InvoiceSetting;
use App\Models\SeatMap;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnerClosureParityTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $user): array
    {
        [, $token] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_owner_seat_get_does_not_create_map_or_share_token_and_reads_saved_rows(): void
    {
        $owner = $this->headers(User::factory()->owner()->create());
        $ops = $this->headers(User::factory()->operasional()->create());
        $marketing = $this->headers(User::factory()->marketing()->create());
        $trip = Trip::create(['name' => 'Denah Uji', 'departure_date' => now()->addDays(2)->toDateString(), 'price_per_person' => 100000, 'seat_quota' => 20]);
        $base = '/api/trips/'.$trip->id.'/seat-map';
        $this->getJson($base, $owner)->assertOk()->assertJsonPath('configured', false)->assertJsonPath('data', null);
        $this->getJson($base.'/share-link', $owner)->assertOk()->assertJsonPath('data.url', null);
        $this->assertDatabaseCount('seat_maps', 0);
        $this->getJson($base, $marketing)->assertForbidden();
        $this->getJson($base, $ops)->assertOk()->assertJsonPath('data.total_seats', 20);
        $map = SeatMap::where('trip_id', $trip->id)->firstOrFail();
        $map->assignments()->create(['seat_number' => 1, 'label' => '1A', 'occupant_name' => 'Peserta Uji', 'color' => '#00AAFF']);
        $map->forceFill(['share_expires_at' => now()->subDay()])->save();
        $before = $map->getAttributes();
        $this->getJson($base, $owner)->assertOk()->assertJsonPath('data.seats.0.label', '1A')
            ->assertJsonPath('data.seats.0.occupant_name', 'Peserta Uji')
            ->assertJsonMissingPath('data.share_url');
        $this->getJson($base.'/share-link', $owner)->assertOk()->assertJsonPath('data.url', null);
        $this->assertSame($before, $map->fresh()->getAttributes());
        $this->postJson($base.'/clear-all', [], $owner)->assertForbidden();
        $this->assertDatabaseCount('seat_assignments', 1);
    }

    public function test_owner_settings_read_does_not_initialize_default_and_reminder_history_allowed(): void
    {
        $owner = $this->headers(User::factory()->owner()->create());
        $marketing = $this->headers(User::factory()->marketing()->create());
        InvoiceSetting::query()->delete();
        $this->getJson('/api/invoice-settings', $owner)->assertOk()->assertJsonPath('initialized', false)
            ->assertJsonPath('data.company_name', InvoiceSetting::defaults()['company_name']);
        $this->assertDatabaseCount('invoice_settings', 0);
        $this->getJson('/api/invoice-signers', $owner)->assertOk();
        $this->getJson('/api/reminders', $owner)->assertOk();
        $this->getJson('/api/reports/refund-reschedule', $owner)->assertOk();
        $this->getJson('/api/reports/lead-sources', $owner)->assertOk();
        $this->putJson('/api/invoice-settings', ['company_name' => 'Tidak boleh'], $owner)->assertForbidden();
        $this->postJson('/api/invoice-signers', ['name' => 'Tidak boleh'], $owner)->assertForbidden();
        $this->getJson('/api/invoice-settings', $marketing)->assertForbidden();
        $this->assertDatabaseCount('invoice_settings', 0);
    }

    public function test_marketing_can_open_and_read_own_sharelock_but_not_other_accounts(): void
    {
        $marketing = User::factory()->marketing()->create();
        $other = User::factory()->marketing()->create();
        $mine = AdminNotification::create(['user_id' => $marketing->id, 'type' => 'sharelock_started', 'title' => 'Lokasi Uji', 'body' => 'Uji', 'url' => route('sharelock.index')]);
        $theirs = AdminNotification::create(['user_id' => $other->id, 'type' => 'sharelock_started', 'title' => 'Lain', 'body' => 'Uji']);
        $headers = $this->headers($marketing);
        $this->getJson('/api/notifications', $headers)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
        $this->postJson('/api/notifications/'.$mine->id.'/read', [], $headers)->assertOk();
        $this->assertNotNull($mine->fresh()->read_at);
        $this->postJson('/api/notifications/'.$theirs->id.'/read', [], $headers)->assertNotFound();
        $mine->update(['read_at' => null]);
        $this->actingAs($marketing)->get(route('notifications.open', $mine))->assertRedirect(route('sharelock.index'));
        $this->assertNotNull($mine->fresh()->read_at);
        $this->actingAs($marketing)->get(route('notifications.open', $theirs))->assertNotFound();
        $this->assertNull($theirs->fresh()->read_at);
    }

    public function test_notification_mark_read_scope_matches_web_and_never_replays_other_role_data(): void
    {
        $owner = User::factory()->owner()->create();
        $marketing = User::factory()->marketing()->create();
        $ops = User::factory()->operasional()->create();
        $tl = User::factory()->tourLeader()->create();
        $hOwner = $this->headers($owner);
        $hMarketing = $this->headers($marketing);
        $mine = AdminNotification::create(['user_id' => $owner->id, 'type' => 'pembayaran', 'title' => 'Owner only notice', 'body' => 'Data owner']);
        $other = AdminNotification::create(['user_id' => $ops->id, 'type' => 'pembayaran', 'title' => 'Admin only notice', 'body' => 'Data admin']);
        $marketingSos = AdminNotification::create(['user_id' => $marketing->id, 'type' => 'sos', 'title' => 'My SOS', 'body' => 'Data SOS']);
        $marketingWrong = AdminNotification::create(['user_id' => $marketing->id, 'type' => 'pembayaran', 'title' => 'Wrong role notice', 'body' => 'Data dilarang']);
        $legacy = AdminNotification::create(['type' => 'pembayaran', 'title' => 'Legacy notice', 'body' => 'Data legacy']);
        $this->getJson('/api/notifications', $hMarketing)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $marketingSos->id);
        $this->postJson('/api/notifications/'.$mine->id.'/read', [], $hMarketing)->assertNotFound();
        $this->postJson('/api/notifications/'.$marketingWrong->id.'/read', [], $hMarketing)->assertNotFound();
        $this->postJson('/api/notifications/'.$other->id.'/read', [], $hOwner)->assertNotFound();
        $idem = $hOwner + ['Idempotency-Key' => 'read-owner-test'];
        $this->postJson('/api/notifications/'.$mine->id.'/read', [], $idem)->assertOk();
        $this->assertNotNull($mine->fresh()->read_at);
        $this->assertNull($other->fresh()->read_at);
        $this->postJson('/api/notifications/'.$marketingSos->id.'/read', [], $hMarketing)->assertOk();
        $this->postJson('/api/notifications/read-all', [], $hMarketing)->assertOk();
        $this->assertNull($marketingWrong->fresh()->read_at);
        $this->assertNull($legacy->fresh()->read_at);
        $this->postJson('/api/notifications/read-all', [], $hOwner)->assertOk();
        $this->assertNotNull($legacy->fresh()->read_at);
        $this->assertNull($other->fresh()->read_at);
        $this->getJson('/api/notifications', $this->headers($tl))->assertForbidden();
        $this->postJson('/api/notifications/read-all', [], $this->headers($tl))->assertForbidden();
        $owner->update(['role' => 'marketing']);
        $this->postJson('/api/notifications/'.$mine->id.'/read', [], $idem)->assertNotFound();
    }
}
