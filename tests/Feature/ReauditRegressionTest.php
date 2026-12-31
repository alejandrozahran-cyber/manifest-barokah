<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\ContentItem;
use App\Models\Trip;
use App\Models\TripExpense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ReauditRegressionTest extends TestCase
{
    use RefreshDatabase;

    private function failAudit(string $action): void
    {
        $quoted = DB::getPdo()->quote($action);
        DB::unprepared("CREATE TEMP TRIGGER reaudit_failure BEFORE INSERT ON audit_logs WHEN NEW.action = {$quoted} BEGIN SELECT RAISE(ABORT, 'synthetic audit log insert failure'); END");
    }

    private function tripData(): array
    {
        return ['name' => 'AUDIT-RECHECK trip', 'departure_date' => now()->addDays(10)->toDateString(), 'price_per_person' => 100000, 'seat_quota' => 20];
    }

    public function test_trip_web_audit_failure_rolls_back_and_retry_blocked(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u);
        $this->failAudit('trip.created');
        $p = $this->tripData() + ['_idem' => 'reaudit-trip-one'];
        try {
            $this->post(route('trips.store'), $p)->assertStatus(500);
            $this->assertSame(0, Trip::where('name', $p['name'])->count());
            $this->post(route('trips.store'), $p)->assertRedirect()->assertSessionHas('error');
            $this->assertSame(0, Trip::where('name', $p['name'])->count());
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS reaudit_failure');
        }
    }

    public function test_trip_api_audit_failure_no_key_rolls_back(): void
    {
        $u = User::factory()->create();
        [, $token] = ApiToken::issue($u);
        $this->failAudit('trip.created');
        $p = $this->tripData();
        $h = ['Authorization' => 'Bearer '.$token];
        try {
            $this->postJson('/api/trips', $p, $h)->assertStatus(500);
            $this->assertSame(0, Trip::where('name', $p['name'])->count());
            $this->postJson('/api/trips', $p, $h)->assertStatus(500);
            $this->assertSame(0, Trip::where('name', $p['name'])->count());
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS reaudit_failure');
        }
    }

    public function test_marketing_web_audit_failure_rolls_back_and_retry_blocked(): void
    {
        $u = User::factory()->marketing()->create();
        $this->actingAs($u);
        $this->failAudit('marketing.content_created');
        $p = ['title' => 'AUDIT-RECHECK content', 'platform' => 'Instagram', 'format' => 'Carousel', 'status' => 'draft', '_idem' => 'reaudit-content-one'];
        try {
            $this->post(route('marketing.contents.store'), $p)->assertStatus(500);
            $this->assertSame(0, ContentItem::where('title', $p['title'])->count());
            $this->post(route('marketing.contents.store'), $p)->assertRedirect()->assertSessionHas('error');
            $this->assertSame(0, ContentItem::where('title', $p['title'])->count());
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS reaudit_failure');
        }
    }

    public function test_password_change_api_failure_rolls_back(): void
    {
        $u = User::factory()->create(['password' => Hash::make('SyntheticOldPass123')]);
        [, $token] = ApiToken::issue($u);
        $this->failAudit('password.changed');
        try {
            $this->postJson('/api/change-password', ['current_password' => 'SyntheticOldPass123', 'password' => 'SyntheticNewPass123', 'password_confirmation' => 'SyntheticNewPass123'], ['Authorization' => 'Bearer '.$token])->assertStatus(500);
            $this->assertTrue(Hash::check('SyntheticOldPass123', $u->fresh()->password));
            $this->assertSame(1, $u->apiTokens()->count());
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS reaudit_failure');
        }
    }

    public function test_legacy_trip_expense_double_submit_once(): void
    {
        $u = User::factory()->tourLeader()->create();
        $trip = Trip::create($this->tripData());
        $trip->tourLeaders()->attach($u->id);
        $this->actingAs($u);
        $p = ['description' => 'AUDIT-RECHECK legacy toll', 'amount' => 10000, 'expense_date' => now()->toDateString(), '_idem' => 'reaudit-legacy-expense'];
        $url = route('tour-leader.expenses.store', $trip);
        $this->post($url, $p)->assertRedirect();
        $this->post($url, $p)->assertRedirect();
        $this->assertSame(1, TripExpense::where('trip_id', $trip->id)->count());
        $this->assertSame(10000, (int) TripExpense::where('trip_id', $trip->id)->sum('amount'));
    }

    public function test_legacy_receipt_survives_database_delete_failure(): void
    {
        $u = User::factory()->tourLeader()->create();
        $trip = Trip::create($this->tripData());
        $trip->tourLeaders()->attach($u->id);
        $this->actingAs($u);
        $receipt = TripExpense::storeReceipt(UploadedFile::fake()->image('audit-recheck.png', 20, 20));
        $expense = TripExpense::create(['trip_id' => $trip->id, 'user_id' => $u->id, 'category' => 'Lainnya', 'description' => 'AUDIT-RECHECK legacy proof', 'amount' => 10000, 'expense_date' => now()->toDateString(), 'receipt_path' => $receipt]);
        $this->assertNotNull(TripExpense::receiptFileFor($receipt));
        DB::unprepared("CREATE TEMP TRIGGER reaudit_delete_failure BEFORE DELETE ON trip_expenses BEGIN SELECT RAISE(ABORT, 'synthetic delete failure'); END");
        try {
            $this->delete(route('tour-leader.expenses.destroy', $expense))->assertStatus(500);
            $this->assertDatabaseHas('trip_expenses', ['id' => $expense->id, 'receipt_path' => $receipt]);
            $this->assertNotNull(TripExpense::receiptFileFor($receipt));
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS reaudit_delete_failure');
            $expense->deleteReceiptFile();
        }
    }

    public function test_legacy_trip_coleader_does_not_see_receipt_link(): void
    {
        $u = User::factory()->tourLeader()->create();
        $v = User::factory()->tourLeader()->create();
        $trip = Trip::create($this->tripData());
        $trip->tourLeaders()->attach([$u->id, $v->id]);
        $receipt = TripExpense::storeReceipt(UploadedFile::fake()->image('audit-recheck.png', 20, 20));
        $e = TripExpense::create(['trip_id' => $trip->id, 'user_id' => $u->id, 'category' => 'Lainnya', 'description' => 'AUDIT-RECHECK coworker proof', 'amount' => 10000, 'expense_date' => now()->toDateString(), 'receipt_path' => $receipt]);
        try {
            $this->actingAs($v)->get(route('tour-leader.show', $trip))->assertOk()->assertDontSee(route('expenses.receipt', $e), false)->assertSee('Bukti hanya dapat dilihat pemilik.');
            $this->get(route('expenses.receipt', $e))->assertForbidden();
        } finally {
            $e->deleteReceiptFile();
        }
    }

    public function test_submission_status_is_owned_and_returns_only_safe_metadata(): void
    {
        $u = User::factory()->tourLeader()->create();
        $v = User::factory()->tourLeader()->create();
        $admin = User::factory()->create();
        [, $token] = ApiToken::issue($u);
        [, $other] = ApiToken::issue($v);
        [, $ops] = ApiToken::issue($admin);
        $h = ['Authorization' => 'Bearer '.$token];
        $path = '/api/tour-leader-reports/submission-status';
        $this->getJson($path.'?operation=report&key=absent', $h)->assertOk()->assertExactJson(['data' => ['status' => 'missing', 'resource_id' => null]]);
        $id = $this->postJson('/api/tour-leader-reports', ['report_date' => now()->toDateString(), 'trip_name' => 'AUDIT-TEST status'], $h + ['Idempotency-Key' => 'status-test-report'])->assertCreated()->json('data.id');
        $this->getJson($path.'?operation=report&key=status-test-report', $h)->assertOk()->assertExactJson(['data' => ['status' => 'completed', 'resource_id' => $id]]);
        $this->getJson($path.'?operation=report&key=status-test-report', ['Authorization' => 'Bearer '.$other])->assertOk()->assertExactJson(['data' => ['status' => 'missing', 'resource_id' => null]]);
        $this->getJson($path.'?operation=report&key=status-test-report', ['Authorization' => 'Bearer '.$ops])->assertForbidden();
        $this->getJson($path.'?operation=expense&key=status-test-expense', $h)->assertUnprocessable();
        $eid = $this->postJson("/api/tour-leader-reports/{$id}/expenses", ['description' => 'AUDIT-TEST biaya', 'amount' => 2000, 'expense_date' => now()->toDateString()], $h + ['Idempotency-Key' => 'status-test-expense'])->assertCreated()->json('data.id');
        $this->getJson($path."?operation=expense&report_id={$id}&key=status-test-expense", $h)->assertOk()->assertExactJson(['data' => ['status' => 'completed', 'resource_id' => $eid]]);
        $this->getJson($path."?operation=expense&report_id={$id}&key=status-test-expense", ['Authorization' => 'Bearer '.$other])->assertForbidden();
        $this->getJson($path.'?operation=report&key=x')->assertUnauthorized();
        $this->actingAs($u)->delete(route('tour-leader.expenses.destroy', $eid))->assertNotFound();
        $this->assertDatabaseHas('trip_expenses', ['id' => $eid, 'report_id' => $id]);
    }
}
