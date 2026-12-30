<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\IdempotencyKey;
use App\Models\SosAlert;
use App\Models\TourLeaderReport;
use App\Models\TripExpense;
use App\Models\User;
use App\Support\DatabaseBackup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuditManifestBackendRegressionTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $user, string $key): array
    {
        [, $token] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$token, 'Idempotency-Key' => $key];
    }

    public function test_report_create_retry_update_and_role_change(): void
    {
        $leader = User::factory()->tourLeader()->create();
        $headers = $this->headers($leader, 'audit-report');
        $payload = ['trip_name' => 'AUDIT-TEST', 'report_date' => now()->toDateString()];
        $first = $this->postJson('/api/tour-leader-reports', $payload, $headers)
            ->assertCreated()->assertJsonPath('data.total', 0);
        $id = $first->json('data.id');
        $this->postJson('/api/tour-leader-reports', $payload, $headers)
            ->assertCreated()->assertHeader('Idempotent-Replay', 'true')
            ->assertJsonPath('data.id', $id);
        $this->assertSame(1, TourLeaderReport::count());

        $this->postJson("/api/tour-leader-reports/{$id}/expenses", [
            'description' => 'AUDIT-TEST', 'amount' => 50000,
        ], $headers)->assertCreated();
        $this->getJson("/api/tour-leader-reports/{$id}", $headers)
            ->assertOk()->assertJsonPath('data.total', 50000);
        $this->putJson("/api/tour-leader-reports/{$id}", $payload + ['total' => 1], $headers)
            ->assertOk()->assertJsonPath('data.total', 50000);
        $leader->update(['role' => 'marketing']);
        $this->postJson('/api/tour-leader-reports', $payload, $headers)->assertForbidden();
        $this->assertSame(1, TourLeaderReport::count());
    }

    public function test_monitor_replay_does_not_bypass_current_role(): void
    {
        $leader = User::factory()->tourLeader()->create();
        $owner = User::factory()->owner()->create();
        $sos = SosAlert::create(['user_id' => $leader->id, 'status' => 'aktif']);
        $headers = $this->headers($owner, 'audit-monitor');
        $path = "/api/pantau/sos/{$sos->id}/ack";
        $this->postJson($path, [], $headers)->assertOk();
        $this->postJson($path, [], $headers)->assertOk()->assertHeader('Idempotent-Replay', 'true');
        $owner->update(['role' => 'marketing']);
        $this->postJson($path, [], $headers)->assertForbidden();
    }

    public function test_password_change_gate_precedes_idempotent_response(): void
    {
        $leader = User::factory()->tourLeader()->create();
        $headers = $this->headers($leader, 'audit-password-replay');
        $payload = ['trip_name' => 'AUDIT-TEST', 'report_date' => now()->toDateString()];
        $this->postJson('/api/tour-leader-reports', $payload, $headers)->assertCreated();
        $leader->update(['must_change_password' => true]);
        $this->postJson('/api/tour-leader-reports', $payload, $headers)
            ->assertForbidden()->assertJsonPath('must_change_password', true);
        $this->assertSame(1, TourLeaderReport::count());
    }

    public function test_stale_claim_is_not_reexecuted(): void
    {
        $leader = User::factory()->tourLeader()->create();
        $headers = $this->headers($leader, 'audit-stale-claim');
        $path = 'api/tour-leader-reports';
        $scope = 'api:POST:api.tour-leader-reports.store';
        $payload = ['report_date' => now()->toDateString(), 'trip_name' => 'AUDIT-TEST'];
        // Old deployment stored a route-only reservation.
        $claim = IdempotencyKey::create([
            'user_id' => $leader->id, 'scope' => $scope, 'key' => 'audit-stale-claim',
            'request_hash' => hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE)),
            'response_status' => 0, 'response_body' => null,
        ]);
        $claim->forceFill(['created_at' => now()->subMinutes(20)])->save();
        $this->postJson('/'.$path, $payload, $headers)
            ->assertStatus(409)->assertJsonPath('message', 'Status permintaan sebelumnya belum dapat dipastikan. Periksa data sebelum mencoba ulang.');
        $this->assertSame(0, TourLeaderReport::count());
        $this->assertDatabaseHas('idempotency_keys', ['id' => $claim->id, 'response_status' => 0]);
    }

    public function test_backup_restores_report_and_private_receipt_and_rejects_incomplete_legacy_archive(): void
    {
        $owner = User::factory()->owner()->create();
        $leader = User::factory()->tourLeader()->create();
        $report = TourLeaderReport::create([
            'user_id' => $leader->id, 'report_date' => now()->toDateString(), 'trip_name' => 'AUDIT-TEST',
        ]);
        $receipt = TripExpense::storeReceipt(UploadedFile::fake()->image('audit-proof.png', 20, 20));
        $expense = TripExpense::create([
            'report_id' => $report->id, 'user_id' => $leader->id, 'category' => 'Lainnya',
            'description' => 'AUDIT-TEST', 'expense_date' => now()->toDateString(),
            'amount' => 50000, 'receipt_path' => $receipt,
        ]);
        $private = TripExpense::receiptFileFor($receipt);
        $this->assertNotNull($private);
        $path = DatabaseBackup::create();
        $oldPath = DatabaseBackup::directory().'/audit-legacy-'.Str::random(12).'.json.enc';
        try {
            $payload = DatabaseBackup::read($path);
            $this->assertCount(1, $payload['data']['tour_leader_reports']);
            $this->assertCount(1, $payload['data']['trip_expenses']);
            $this->assertSame('expense_receipt', collect($payload['files'])->firstWhere('path', $receipt)['kind']);
            $legacy = $payload;
            unset($legacy['data']['tour_leader_reports'], $legacy['data']['trip_expenses']);
            $legacy['files'] = [];
            // Simulate an authenticated legacy archive, not an unauthenticated plaintext import.
            $encrypt = new \ReflectionMethod(DatabaseBackup::class, 'encrypt');
            File::put($oldPath, $encrypt->invoke(null, json_encode($legacy)));
            File::put($oldPath.'.sha256', hash_file('sha256', $oldPath).'  '.basename($oldPath)."\n");
            try {
                DatabaseBackup::restore($oldPath);
                $this->fail('Legacy archive without current expenses must be rejected.');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('Backup lama tidak berisi', $e->getMessage());
            }
            $this->assertSame(50000, $expense->fresh()->amount);

            // Only the isolated fixture is changed to simulate restore.
            $expense->update(['amount' => 1]);
            File::delete($private);
            DatabaseBackup::restore($path);
            $this->assertSame(50000, TripExpense::findOrFail($expense->id)->amount);
            $this->assertSame(50000, TourLeaderReport::findOrFail($report->id)->total());
            $this->assertSame('owner', $owner->fresh()->role);
            $this->assertSame('tour_leader', $leader->fresh()->role);
            $this->assertFileExists(storage_path('app/private/receipts/'.basename($receipt)));
            $this->assertFileDoesNotExist(public_path($receipt));
        } finally {
            File::delete([$path, $path.'.sha256', $path.'.meta.json', $oldPath, $oldPath.'.sha256',
                storage_path('app/private/receipts/'.basename($receipt))]);
        }
    }
}
