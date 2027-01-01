<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Trip;
use App\Models\TripExpense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ApiAssignedTripTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $user): array
    {
        [, $token] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_only_assigned_leader_reads_minimal_trip_and_can_manage_own_legacy_expense(): void
    {
        $a = User::factory()->tourLeader()->create();
        $b = User::factory()->tourLeader()->create();
        $outsider = User::factory()->tourLeader()->create();
        $trip = Trip::create(['name' => 'Trip A', 'departure_date' => '2027-01-19', 'price_per_person' => 100000, 'seat_quota' => 10]);
        $other = Trip::create(['name' => 'Trip B', 'departure_date' => '2027-01-20', 'price_per_person' => 200000, 'seat_quota' => 10]);
        $trip->tourLeaders()->attach([$a->id, $b->id]);
        $other->tourLeaders()->attach($outsider->id);
        $trip->participants()->create(['name' => 'Uji', 'whatsapp' => '081234567890', 'pax' => 2]);
        $co = TripExpense::create(['trip_id' => $trip->id, 'user_id' => $b->id, 'category' => 'Lainnya', 'description' => 'Biaya rekan', 'amount' => 10000, 'expense_date' => '2027-01-01']);
        $headers = $this->headers($a);
        $base = '/api/assigned-trips/'.$trip->id;
        $this->getJson('/api/assigned-trips', $headers)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $trip->id);
        $this->getJson($base, $headers)->assertOk()->assertJsonPath('data.participants.0.name', 'Uji')
            ->assertJsonMissingPath('data.participants.0.total_paid')->assertJsonMissingPath('data.participants.0.invoice_number')
            ->assertJsonPath('data.expenses.0.can_delete', false)->assertJsonPath('data.expenses.0.receipt_url', null);
        $this->getJson($base, $this->headers($outsider))->assertForbidden();
        foreach ([User::factory()->owner()->create(), User::factory()->marketing()->create(), User::factory()->operasional()->create()] as $user) {
            $this->getJson($base, $this->headers($user))->assertForbidden();
        }
        $body = ['description' => 'Tol uji', 'amount' => 15000, 'expense_date' => '2027-01-01'];
        $idem = $headers + ['Idempotency-Key' => 'assigned-test-idem'];
        $created = $this->postJson($base.'/expenses', $body, $idem)->assertCreated()->json('data.id');
        $this->postJson($base.'/expenses', $body, $idem)->assertCreated()->assertJsonPath('data.id', $created);
        $this->getJson($base.'/submission-status?key=assigned-test-idem', $headers)->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.resource_id', $created);
        $this->getJson($base, $headers)->assertOk()->assertJsonPath('data.total', 25000)->assertJsonCount(2, 'data.expenses');
        $this->deleteJson($base.'/expenses/'.$co->id, [], $headers)->assertForbidden();
        $this->deleteJson($base.'/expenses/'.$created, [], $headers)->assertOk();
        $this->getJson($base, $headers)->assertOk()->assertJsonPath('data.total', 10000);
        $trip->tourLeaders()->detach($a->id);
        $this->getJson($base, $headers)->assertForbidden();
        $this->postJson($base.'/expenses', $body, $headers)->assertForbidden();
    }

    public function test_camera_receipt_only_owner_can_fetch_or_delete_and_report_rows_not_legacy(): void
    {
        $a = User::factory()->tourLeader()->create();
        $b = User::factory()->tourLeader()->create();
        $trip = Trip::create(['name' => 'Trip Struk', 'departure_date' => '2027-01-19', 'price_per_person' => 100000, 'seat_quota' => 10]);
        $trip->tourLeaders()->attach([$a->id, $b->id]);
        $ha = $this->headers($a);
        $hb = $this->headers($b);
        $base = '/api/assigned-trips/'.$trip->id;
        $body = ['description' => 'Struk kamera', 'amount' => 20000, 'expense_date' => '2027-01-01',
            'receipt' => UploadedFile::fake()->image('struk.jpg', 20, 20)];
        $id = $this->withHeaders($ha + ['Accept' => 'application/json', 'Idempotency-Key' => 'receipt-synthetic'])->post($base.'/expenses', $body)->assertCreated()->json('data.id');
        $row = TripExpense::findOrFail($id);
        $this->assertNotNull($row->receiptApiUrl());
        $this->getJson($base, $ha)->assertOk()->assertJsonPath('data.expenses.0.can_delete', true)->assertJsonPath('data.expenses.0.receipt_url', $row->receiptApiUrl());
        $this->getJson($base, $hb)->assertOk()->assertJsonPath('data.expenses.0.receipt_url', null)->assertJsonPath('data.expenses.0.receipt_private', true);
        $this->get('/api/expenses/'.$id.'/receipt', $ha)->assertOk();
        $this->getJson('/api/expenses/'.$id.'/receipt', $hb)->assertForbidden();
        $this->deleteJson($base.'/expenses/'.$id, [], $hb)->assertForbidden();
        $this->deleteJson($base.'/expenses/'.$id, [], $ha)->assertOk();
        $this->assertNull(TripExpense::receiptFileFor($row->receipt_path));
    }

    public function test_owner_read_endpoints_remain_read_only_and_marketing_not_operational(): void
    {
        $owner = $this->headers(User::factory()->owner()->create());
        $marketing = $this->headers(User::factory()->marketing()->create());
        $trip = Trip::create(['name' => 'Owner trip', 'departure_date' => '2027-01-19', 'price_per_person' => 100000, 'seat_quota' => 10]);
        foreach (['/api/trips', '/api/trips/'.$trip->id.'/participants', '/api/manual-invoices', '/api/marketing/contents', '/api/marketing/ideas', '/api/marketing/report', '/api/keuangan', '/api/audit-log'] as $path) {
            $this->getJson($path, $owner)->assertOk();
        }
        $this->deleteJson('/api/trips/'.$trip->id, [], $owner)->assertForbidden();
        $this->getJson('/api/trips', $marketing)->assertForbidden();
        $this->assertNotNull(Trip::find($trip->id));
    }
}
