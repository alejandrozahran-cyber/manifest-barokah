<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\TourLeaderReport;
use App\Models\TripExpense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NetworkResilienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_report_retry_does_not_create_duplicate_head(): void
    {
        $tl = User::factory()->tourLeader()->create();
        $this->actingAs($tl)->get('/laporan-trip/buat')
            ->assertOk()->assertSee('name="_idem"', false);
        $payload = [
            '_idem' => 'AUDIT-TEST-report-key',
            'trip_name' => 'AUDIT-TEST Report',
            'report_date' => now()->toDateString(),
        ];
        $this->post('/laporan-trip', $payload)->assertRedirect();
        $this->post('/laporan-trip', $payload)->assertRedirect('/laporan-trip')
            ->assertSessionHas('error');
        $this->assertSame(1, TourLeaderReport::where('user_id', $tl->id)->count());
        // New form token deliberately creates another report.
        $this->post('/laporan-trip', array_replace($payload, ['_idem' => 'AUDIT-TEST-second-form']))->assertRedirect();
        $this->assertSame(2, TourLeaderReport::where('user_id', $tl->id)->count());
    }

    public function test_web_expense_retry_and_validation(): void
    {
        $tl = User::factory()->tourLeader()->create();
        $other = User::factory()->tourLeader()->create();
        $report = TourLeaderReport::create([
            'user_id' => $tl->id, 'report_date' => now()->toDateString(), 'trip_name' => 'AUDIT-TEST',
        ]);
        $path = '/laporan-trip/'.$report->id.'/biaya';
        $this->actingAs($tl)->get('/laporan-trip/'.$report->id)
            ->assertOk()->assertSee('name="_idem"', false);
        $payload = [
            '_idem' => 'AUDIT-TEST-expense-key',
            'description' => 'AUDIT-TEST Parkir',
            'amount' => 10000,
            'expense_date' => now()->toDateString(),
        ];
        $this->post($path, $payload)->assertRedirect();
        $this->post($path, $payload)->assertRedirect('/laporan-trip/'.$report->id)
            ->assertSessionHas('error');
        $this->assertSame(1, TripExpense::where('report_id', $report->id)->count());
        $this->assertSame(10000, $report->total());
        $this->actingAs($other)->post($path, $payload)->assertForbidden();
        $this->actingAs($tl)->post($path, array_replace($payload, ['_idem' => 'AUDIT-TEST-retry-validation', 'amount' => 0]))
            ->assertSessionHasErrors('amount');
        $this->post($path, array_replace($payload, ['_idem' => 'AUDIT-TEST-retry-validation']))->assertRedirect();
        $this->assertSame(2, TripExpense::where('report_id', $report->id)->count());
        $this->assertSame(20000, $report->total());
    }

    public function test_api_multipart_receipt_retry_keeps_one_expense(): void
    {
        $tl = User::factory()->tourLeader()->create();
        $report = TourLeaderReport::create([
            'user_id' => $tl->id, 'report_date' => now()->toDateString(), 'trip_name' => 'AUDIT-TEST',
        ]);
        [, $token] = ApiToken::issue($tl);
        $path = '/api/tour-leader-reports/'.$report->id.'/expenses';
        $headers = ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];
        $payload = [
            'idempotency_key' => 'AUDIT-TEST-receipt-retry',
            'description' => 'AUDIT-TEST multipart',
            'amount' => '10000',
            'expense_date' => now()->toDateString(),
        ];
        try {
            $first = $this->post($path, $payload + [
                'receipt' => UploadedFile::fake()->image('receipt-uji.png', 24, 24),
            ], $headers)->assertCreated();
            $this->post($path, $payload + [
                'receipt' => UploadedFile::fake()->image('receipt-uji.png', 24, 24),
            ], $headers)->assertCreated()->assertHeader('Idempotent-Replay', 'true')
                ->assertJsonPath('data.id', $first->json('data.id'));
            $this->assertSame(1, TripExpense::where('report_id', $report->id)->count());
            $expense = TripExpense::where('report_id', $report->id)->firstOrFail();
            $this->assertFileExists(TripExpense::receiptFileFor($expense->receipt_path));
            $this->assertSame(10000, $report->total());
        } finally {
            TripExpense::where('report_id', $report->id)->get()
                ->each(fn (TripExpense $expense) => $expense->deleteReceiptFile());
        }
    }

    public function test_failed_expense_insert_does_not_leave_a_receipt_or_row(): void
    {
        $tl = User::factory()->tourLeader()->create();
        $report = TourLeaderReport::create([
            'user_id' => $tl->id, 'report_date' => now()->toDateString(), 'trip_name' => 'AUDIT-TEST',
        ]);
        [, $token] = ApiToken::issue($tl);
        $before = glob(storage_path('app/private/receipts/*')) ?: [];
        DB::unprepared("CREATE TEMP TRIGGER audit_fail_expense_insert BEFORE INSERT ON trip_expenses WHEN NEW.description = 'AUDIT-TEST fail insert' BEGIN SELECT RAISE(ABORT, 'synthetic insert failure'); END");
        try {
            $this->post('/api/tour-leader-reports/'.$report->id.'/expenses', [
                'description' => 'AUDIT-TEST fail insert', 'amount' => 10000,
                'receipt' => UploadedFile::fake()->image('receipt-uji.png', 24, 24),
            ], ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'])->assertStatus(500);
            $this->assertSame(0, TripExpense::where('report_id', $report->id)->count());
            $this->assertSame($before, glob(storage_path('app/private/receipts/*')) ?: []);
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS audit_fail_expense_insert');
        }
    }

    public function test_failed_replacement_and_delete_preserve_existing_receipt(): void
    {
        $tl = User::factory()->tourLeader()->create();
        $report = TourLeaderReport::create([
            'user_id' => $tl->id, 'report_date' => now()->toDateString(), 'trip_name' => 'AUDIT-TEST',
        ]);
        [, $token] = ApiToken::issue($tl);
        $headers = ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];
        $path = '/api/tour-leader-reports/'.$report->id.'/expenses';
        $this->post($path, [
            'description' => 'AUDIT-TEST old proof', 'amount' => 10000,
            'receipt' => UploadedFile::fake()->image('old-uji.png', 24, 24),
        ], $headers)->assertCreated();
        $expense = TripExpense::where('report_id', $report->id)->firstOrFail();
        $oldPath = $expense->receipt_path;
        $oldFile = TripExpense::receiptFileFor($oldPath);
        $this->assertNotNull($oldFile);
        $oldHash = hash_file('sha256', $oldFile);
        $before = glob(storage_path('app/private/receipts/*')) ?: [];
        $expensePath = $path.'/'.$expense->id;
        DB::unprepared("CREATE TEMP TRIGGER audit_fail_expense_update BEFORE UPDATE ON trip_expenses WHEN NEW.description = 'AUDIT-TEST fail update' BEGIN SELECT RAISE(ABORT, 'synthetic update failure'); END");
        DB::unprepared("CREATE TEMP TRIGGER audit_fail_expense_delete BEFORE DELETE ON trip_expenses WHEN OLD.description = 'AUDIT-TEST old proof' BEGIN SELECT RAISE(ABORT, 'synthetic delete failure'); END");
        try {
            $this->post($expensePath, [
                'description' => 'AUDIT-TEST fail update', 'amount' => 12000,
                'receipt' => UploadedFile::fake()->image('new-uji.png', 32, 32),
            ], $headers)->assertStatus(500);
            $this->assertSame($oldPath, $expense->fresh()->receipt_path);
            $this->assertFileExists($oldFile);
            $this->assertSame($oldHash, hash_file('sha256', $oldFile));
            $this->assertSame($before, glob(storage_path('app/private/receipts/*')) ?: []);
            $this->deleteJson($expensePath, [], $headers)->assertStatus(500);
            $this->assertSame($oldPath, $expense->fresh()->receipt_path);
            $this->assertFileExists($oldFile);

            DB::unprepared('DROP TRIGGER IF EXISTS audit_fail_expense_update');
            DB::unprepared('DROP TRIGGER IF EXISTS audit_fail_expense_delete');
            $this->post($expensePath, [
                'description' => 'AUDIT-TEST replacement', 'amount' => 12000,
                'receipt' => UploadedFile::fake()->image('new-uji.png', 32, 32),
            ], $headers)->assertOk();
            $replacement = $expense->fresh();
            $this->assertNotSame($oldPath, $replacement->receipt_path);
            $this->assertFileExists(TripExpense::receiptFileFor($replacement->receipt_path));
            $this->assertFileDoesNotExist($oldFile);
            $newFile = TripExpense::receiptFileFor($replacement->receipt_path);
            $this->deleteJson($expensePath, [], $headers)->assertOk();
            $this->assertNull($expense->fresh());
            $this->assertFileDoesNotExist($newFile);
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS audit_fail_expense_update');
            DB::unprepared('DROP TRIGGER IF EXISTS audit_fail_expense_delete');
            TripExpense::where('report_id', $report->id)->get()
                ->each(fn (TripExpense $item) => $item->deleteReceiptFile());
        }
    }

    public function test_expired_api_token_never_replays_mutation_and_relogin_can_retry(): void
    {
        $tl = User::factory()->tourLeader()->create();
        [$model, $token] = ApiToken::issue($tl);
        $payload = [
            'idempotency_key' => 'AUDIT-TEST-timeout',
            'trip_name' => 'AUDIT-TEST API',
            'report_date' => now()->toDateString(),
        ];
        $header = ['Authorization' => 'Bearer '.$token];
        $initial = $this->postJson('/api/tour-leader-reports', $payload, $header)->assertCreated();
        $model->update(['expires_at' => now()->subDay()]);
        $this->postJson('/api/tour-leader-reports', $payload, $header)->assertUnauthorized();
        [, $newToken] = ApiToken::issue($tl);
        $this->postJson('/api/tour-leader-reports', $payload, ['Authorization' => 'Bearer '.$newToken])
            ->assertCreated()->assertHeader('Idempotent-Replay', 'true')
            ->assertJsonPath('data.id', $initial->json('data.id'));
        $this->assertSame(1, TourLeaderReport::where('user_id', $tl->id)->count());
    }
}
