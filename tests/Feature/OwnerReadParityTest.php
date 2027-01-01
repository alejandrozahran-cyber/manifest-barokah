<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Guidebook;
use App\Models\TourPackage;
use App\Models\Trip;
use App\Models\User;
use App\Models\VendorPrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnerReadParityTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $user): array
    {
        [, $token] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_owner_read_endpoints_and_web_dashboard_same_data_without_mutation(): void
    {
        $ops = User::factory()->operasional()->create();
        $owner = User::factory()->owner()->create();
        $marketing = User::factory()->marketing()->create();
        $tl = User::factory()->tourLeader()->create();
        $trip = Trip::create([
            'name' => 'Trip dashboard uji', 'departure_date' => now()->addDays(5)->toDateString(),
            'price_per_person' => 300000, 'seat_quota' => 20,
        ]);
        $guide = Guidebook::create(['title' => 'Panduan Uji', 'content' => Guidebook::defaultContent()]);
        $pack = TourPackage::create(['title' => 'Paket Uji', 'participants' => 10, 'days' => 1]);
        $vendor = VendorPrice::create(['category' => 'tiket', 'name' => 'Vendor Uji', 'vendor_name' => 'Sumber Uji', 'unit' => 'per_pax',
            'source_note' => 'Verifikasi sintetis', 'verified_at' => now()->toDateString(), 'price' => 120000]);
        $opsHeaders = $this->headers($ops);
        $estimateId = $this->postJson('/api/estimates', ['client_name' => 'Klien Uji', 'items' => [
            ['description' => 'Jasa Uji', 'qty' => 2, 'rate' => 100000],
        ]], $opsHeaders)->assertCreated()->json('data.id');
        $headers = $this->headers($owner);
        foreach (['/api/packages', '/api/packages/'.$pack->id, '/api/vendor-prices/'.$vendor->id,
            '/api/guidebooks', '/api/guidebooks/'.$guide->id, '/api/guidebooks/defaults',
            '/api/ai-memories', '/api/invoices', '/api/estimates', '/api/purchase-orders', '/api/inventory-items',
            '/api/receipts', '/api/trash', '/api/notifications', '/api/backups', '/api/marketing/strategy'] as $path) {
            $this->getJson($path, $headers)->assertOk();
        }
        $this->getJson('/api/estimates/'.$estimateId, $headers)->assertOk()
            ->assertJsonPath('data.total', 200000)->assertJsonPath('data.items.0.description', 'Jasa Uji');
        $r = $this->getJson('/api/dashboard', $headers)->assertOk()
            ->assertJsonPath('data.tripCount', 1)->assertJsonPath('data.guidebookCount', 1)
            ->assertJsonPath('data.packageCount', 1)->assertJsonPath('data.upcomingTrips.0.id', $trip->id);
        $this->getJson('/api/dashboard', $this->headers($marketing))->assertForbidden();
        $this->getJson('/api/dashboard', $this->headers($tl))->assertForbidden();
        $this->getJson('/api/estimates', $this->headers($marketing))->assertForbidden();
        foreach (['/api/packages', '/api/vendor-prices', '/api/guidebooks', '/api/ai-memories', '/api/estimates',
            '/api/purchase-orders', '/api/inventory-items', '/api/receipts', '/api/backup'] as $path) {
            $this->postJson($path, [], $headers)->assertForbidden();
        }
        $this->deleteJson('/api/estimates/'.$estimateId, [], $headers)->assertForbidden();
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()
            ->assertViewHas('tripCount', $r->json('data.tripCount'))
            ->assertViewHas('totalMoneyIn', $r->json('data.totalMoneyIn'))
            ->assertViewHas('totalOutstanding', $r->json('data.totalOutstanding'));
    }
}
