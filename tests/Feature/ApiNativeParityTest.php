<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\SeatMap;
use App\Models\TourPackage;
use App\Models\Trip;
use App\Models\User;
use App\Models\VendorPrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApiNativeParityTest extends TestCase
{
    use RefreshDatabase;

    private function auth(User $user): array
    {
        [, $token] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_clear_all_is_atomic_and_preserves_participants_payments_labels(): void
    {
        $ops = User::factory()->operasional()->create();
        $trip = Trip::create([
            'name' => 'Trip Sintetis', 'departure_date' => '2027-02-03',
            'price_per_person' => 300000, 'seat_quota' => 20,
        ]);
        $participant = $trip->participants()->create([
            'name' => 'Peserta Uji', 'whatsapp' => '081200000000', 'pax' => 2,
        ]);
        $participant->payments()->create(['amount' => 50000, 'paid_at' => '2027-01-01']);
        $map = SeatMap::forTrip($trip);
        $map->assignSeat(1, ['participant_id' => $participant->id, 'label' => 'A1']);
        $map->assignSeat(2, ['participant_id' => $participant->id]);
        $uri = "/api/trips/{$trip->id}/seat-map/clear-all";
        $this->postJson($uri)->assertUnauthorized();
        foreach ([User::factory()->owner()->create(), User::factory()->marketing()->create(), User::factory()->tourLeader()->create()] as $denied) {
            $this->postJson($uri, [], $this->auth($denied))->assertForbidden();
        }
        $this->assertSame(2, $map->fresh()->occupiedCount());

        $headers = $this->auth($ops) + ['Idempotency-Key' => Str::uuid()->toString()];
        $this->postJson($uri, [], $headers)->assertOk()
            ->assertJsonPath('data.occupied_count', 0);
        $this->assertDatabaseHas('seat_assignments', [
            'seat_map_id' => $map->id, 'seat_number' => 1, 'label' => 'A1', 'participant_id' => null,
        ]);
        $this->assertDatabaseMissing('seat_assignments', ['seat_map_id' => $map->id, 'seat_number' => 2]);
        $this->assertDatabaseHas('participants', ['id' => $participant->id, 'pax' => 2]);
        $this->assertSame(50000, (int) $participant->payments()->sum('amount'));
        $this->postJson($uri, [], $headers)->assertOk()->assertHeader('Idempotent-Replay', 'true');
        $this->assertSame(1, AuditLog::where('action', 'seat_map.clear_all')->count());
    }

    public function test_link_rotation_revokes_old_public_link_and_replay_does_not_rotate_twice(): void
    {
        $ops = User::factory()->operasional()->create();
        $trip = Trip::create([
            'name' => 'Trip Sintetis', 'departure_date' => '2027-02-03',
            'price_per_person' => 300000, 'seat_quota' => 20,
        ]);
        $map = SeatMap::forTrip($trip);
        $old = $map->share_token;
        $uri = "/api/trips/{$trip->id}/seat-map/reset-share";
        $headers = $this->auth($ops) + ['Idempotency-Key' => Str::uuid()->toString()];

        $this->postJson($uri, [], $this->auth(User::factory()->owner()->create()))->assertForbidden();
        $this->assertSame($old, $map->fresh()->share_token);
        $response = $this->postJson($uri, [], $headers)->assertOk()
            ->assertJsonPath('data.share_expired', false);
        $new = $map->fresh()->share_token;
        $this->assertNotSame($old, $new);
        $this->assertStringContainsString($new, $response->json('data.share_url'));
        $this->get('/denah/'.$old)->assertNotFound();
        $this->get('/denah/'.$new)->assertOk();
        $this->postJson($uri, [], $headers)->assertOk()->assertHeader('Idempotent-Replay', 'true');
        $this->assertSame($new, $map->fresh()->share_token);
        $this->assertSame(1, AuditLog::where('action', 'seat_map.share_reset')->count());
    }

    public function test_account_reset_permissions_validation_revocation_and_secret_not_logged(): void
    {
        $ops = User::factory()->operasional()->create();
        $owner = User::factory()->owner()->create();
        $leader = User::factory()->tourLeader()->create(['username' => 'leaderuji']);
        $marketing = User::factory()->marketing()->create();
        $original = $leader->password;
        $leaderHeaders = $this->auth($leader);
        DB::table('sessions')->insert(['id' => Str::random(40), 'user_id' => $leader->id, 'payload' => '', 'last_activity' => time()]);
        $password = Str::random(24);
        $body = ['password' => $password, 'password_confirmation' => $password];
        $uri = "/api/pantau/accounts/{$leader->id}/reset-password";
        $this->postJson($uri, $body)->assertUnauthorized();
        foreach ([$marketing, $leader] as $denied) {
            $this->postJson($uri, $body, $this->auth($denied))->assertForbidden();
        }
        $ownerHeaders = $this->auth($owner);
        $this->postJson("/api/pantau/accounts/{$owner->id}/reset-password", $body, $ownerHeaders)->assertUnprocessable();
        $this->postJson("/api/pantau/accounts/{$ops->id}/reset-password", $body, $ownerHeaders)->assertUnprocessable();
        $this->postJson($uri, ['password' => 'leaderuji', 'password_confirmation' => 'leaderuji'], $ownerHeaders)
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson($uri, ['password' => $password, 'password_confirmation' => Str::random(24)], $ownerHeaders)
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertSame($original, $leader->fresh()->password);

        $response = $this->postJson($uri, $body, $ownerHeaders + ['Idempotency-Key' => Str::uuid()->toString()])
            ->assertOk();
        $this->assertStringNotContainsString($password, $response->getContent());
        $this->assertTrue(Hash::check($password, $leader->fresh()->password));
        $this->assertTrue((bool) $leader->fresh()->must_change_password);
        $this->assertSame(0, $leader->apiTokens()->count());
        $this->assertDatabaseMissing('sessions', ['user_id' => $leader->id]);
        $this->getJson('/api/me', $leaderHeaders)->assertUnauthorized();
        $this->assertStringNotContainsString($password, AuditLog::where('action', 'account.password_reset_by_admin')->firstOrFail()->toJson());
        $this->assertDatabaseCount('idempotency_keys', 0);
    }

    public function test_permanent_rename_and_nested_assignment_are_real_server_operations(): void
    {
        $ops = User::factory()->operasional()->create();
        $leader = User::factory()->tourLeader()->create(['username' => 'risman']);
        $trip = Trip::create([
            'name' => 'Trip Uji', 'departure_date' => '2027-02-03',
            'price_per_person' => 300000, 'seat_quota' => 20,
        ]);
        $trip->tourLeaders()->attach($leader->id);
        $uri = "/api/pantau/accounts/{$leader->id}/rename";
        $marketing = $this->auth(User::factory()->marketing()->create());
        $this->postJson($uri, [], $marketing)->assertForbidden();
        $prior = $this->auth($leader);
        $opsAuth = $this->auth($ops);
        $this->getJson('/api/pantau/data', $opsAuth)->assertOk()
            ->assertJsonPath('data.can_manage', true)
            ->assertJsonPath('data.trips.0.tour_leaders.0.id', $leader->id);
        $this->postJson($uri, [], $opsAuth)->assertOk();
        $this->assertSame('Risman', $leader->fresh()->username);
        $this->assertSame(0, $leader->apiTokens()->count());
        $this->getJson('/api/me', $prior)->assertUnauthorized();
        $this->assertDatabaseHas('users', ['id' => $leader->id, 'username' => 'Risman']);
        $this->assertTrue($trip->tourLeaders()->where('users.id', $leader->id)->exists());
        $this->deleteJson("/api/pantau/assign/{$trip->id}/{$leader->id}", [], $opsAuth)->assertOk();
        $this->getJson('/api/pantau/data', $opsAuth)->assertOk()
            ->assertJsonPath('data.trips.0.tour_leaders', []);
    }

    public function test_package_native_pricing_contract_and_snapshot_preservation(): void
    {
        $ops = User::factory()->operasional()->create();
        $headers = $this->auth($ops);
        $vendor = VendorPrice::create([
            'category' => 'tiket', 'name' => 'Tiket Uji', 'vendor_name' => 'Vendor Uji',
            'unit' => 'per_pax', 'price' => 300000, 'source_note' => 'Konfirmasi uji',
            'verified_at' => now()->toDateString(),
        ]);
        $this->getJson('/api/packages/meta', $headers)->assertOk()
            ->assertJsonPath('data.vendors.0.id', $vendor->id)
            ->assertJsonPath('data.vendors.0.is_verified', true);
        $body = [
            'title' => 'Paket Uji', 'participants' => '30', 'days' => '3', 'nights' => '1',
            'foc' => '2', 'crew' => '3', 'status' => 'deal', 'margin_type' => 'percent_price',
            'margin_value' => '12.5', 'fee_type' => 'per_pax', 'fee_value' => '15000',
            'dp_type' => 'percent', 'dp_value' => '25', 'child_percent' => '75',
            'single_supplement' => '12000', 'rounding' => '5000',
            'items' => [['name' => 'Tiket Uji', 'vendor_price_id' => $vendor->id, 'quantity' => '1.25', 'multiplier' => '2']],
        ];
        $response = $this->postJson('/api/packages', $body, $headers)->assertCreated()
            ->assertJsonPath('data.items.0.unit_price', 300000)
            ->assertJsonPath('data.items.0.vendor_price_id', $vendor->id)
            ->assertJsonPath('data.can_export', true);
        $id = $response->json('data.id');
        $itemId = $response->json('data.items.0.id');
        $this->getJson('/api/packages', $headers)->assertOk()
            ->assertJsonPath('data.packages.0.id', $id)
            ->assertJsonPath('data.packages.0.calc.price_per_pax', $response->json('data.calc.price_per_pax'));
        // Vendor changes after package saved. Editing only notes or quantity
        // must not silently update or discard the saved price/source.
        $vendor->update(['price' => 350000, 'source_note' => 'Konfirmasi baru uji']);
        $edit = $body;
        $edit['title'] = 'Paket diedit';
        $edit['items'] = [[
            'preserve_item_id' => $itemId, 'name' => 'Nama palsu', 'unit_price' => 1,
            '_preserve' => true, '_unit_price' => 1, '_source_vendor' => 'Palsu',
            'quantity' => '1.50', 'multiplier' => '2',
        ]];
        $this->putJson("/api/packages/{$id}", $edit, $headers)->assertOk()
            ->assertJsonPath('data.items.0.unit_price', 300000)
            ->assertJsonPath('data.items.0.name', 'Tiket Uji')
            ->assertJsonPath('data.items.0.vendor_price_id', $vendor->id)
            ->assertJsonPath('data.can_export', false);
        $package = TourPackage::findOrFail($id);
        $item = $package->items()->firstOrFail();
        $this->assertSame(1.5, (float) $item->quantity);
        $this->assertSame(12.5, (float) $package->margin_value);
        $this->assertSame(25.0, (float) $package->dp_value);
        $this->assertSame('deal', $package->status);
        $this->assertStringContainsString('Konfirmasi uji', $item->source_vendor);
        $this->getJson("/api/packages/{$id}/whatsapp", $headers)->assertUnprocessable();
        // Foreign or stale item IDs must fail atomically.
        $edit['items'] = [['preserve_item_id' => $itemId]];
        $edit['title'] = 'Tidak tersimpan';
        $this->putJson("/api/packages/{$id}", $edit, $headers)->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.preserve_item_id');
        $this->assertSame('Paket diedit', $package->fresh()->title);
        // Refresh is explicit: selecting verified vendor again uses current
        // server price rather than any client-supplied snapshot/nominal.
        $edit['title'] = 'Paket diperbarui';
        $edit['items'] = [[
            'name' => 'Tiket', 'vendor_price_id' => $vendor->id,
            '_preserve' => true, '_unit_price' => 1, '_source_vendor' => 'Palsu',
            'quantity' => '1.50', 'multiplier' => '2',
        ]];
        $this->putJson("/api/packages/{$id}", $edit, $headers)->assertOk()
            ->assertJsonPath('data.items.0.unit_price', 350000)
            ->assertJsonPath('data.can_export', true);
        $this->getJson("/api/packages/{$id}/whatsapp", $headers)->assertOk();
    }
}
