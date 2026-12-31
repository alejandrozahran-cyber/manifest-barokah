<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\ContentIdea;
use App\Models\ContentItem;
use App\Models\IdempotencyKey;
use App\Models\Trip;
use App\Models\TripExpense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ReauditExtraRegressionTest extends TestCase
{
    use RefreshDatabase;

    private function failAudit(string $action): void
    {
        $quoted = DB::getPdo()->quote($action);
        DB::unprepared("CREATE TEMP TRIGGER reaudit_failure BEFORE INSERT ON audit_logs WHEN NEW.action = {$quoted} BEGIN SELECT RAISE(ABORT, 'synthetic audit failure'); END");
    }

    private function trip(): Trip
    {
        return Trip::create(['name' => 'AUDIT-TEST trip', 'departure_date' => now()->addDays(10)->toDateString(), 'price_per_person' => 100000, 'seat_quota' => 20]);
    }

    public function test_marketing_api_create_and_convert_roll_back_on_audit_failure(): void
    {
        [, $token] = ApiToken::issue(User::factory()->marketing()->create());
        $h = ['Authorization' => 'Bearer '.$token];
        $this->failAudit('marketing.content_created');
        try {
            $this->postJson('/api/marketing/contents', ['title' => 'AUDIT-TEST', 'platform' => 'Instagram', 'format' => 'Carousel', 'status' => 'draft'], $h)->assertStatus(500);
            $this->assertDatabaseMissing('content_items', ['title' => 'AUDIT-TEST']);
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS reaudit_failure');
        }
        $idea = ContentIdea::create(['title' => 'AUDIT-TEST ide', 'type' => 'hook', 'status' => 'baru']);
        $this->failAudit('marketing.idea_converted');
        try {
            $this->postJson('/api/marketing/ideas/'.$idea->id.'/convert', ['platform' => 'Instagram'], $h)->assertStatus(500);
            $this->assertSame('baru', $idea->fresh()->status);
            $this->assertSame(0, ContentItem::count());
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS reaudit_failure');
        }
    }

    public function test_api_note_creation_rolls_back_on_audit_failure(): void
    {
        [, $token] = ApiToken::issue(User::factory()->create());
        $trip = $this->trip();
        $p = $trip->participants()->create(['name' => 'AUDIT-TEST', 'whatsapp' => '081200000000', 'pax' => 1]);
        $this->failAudit('participant_note.created');
        try {
            $this->postJson("/api/participants/{$p->id}/notes", ['body' => 'AUDIT-TEST note'], ['Authorization' => 'Bearer '.$token])->assertStatus(500);
            $this->assertSame(0, $p->notes()->count());
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS reaudit_failure');
        }
    }

    public function test_web_password_change_rolls_back_on_audit_failure(): void
    {
        $user = User::factory()->create(['password' => Hash::make('SyntheticOldPass123')]);
        ApiToken::issue($user);
        $this->failAudit('password.changed');
        try {
            $this->actingAs($user)->put(route('password.update'), ['current_password' => 'SyntheticOldPass123', 'password' => 'SyntheticNewPass123', 'password_confirmation' => 'SyntheticNewPass123'])->assertStatus(500);
            $this->assertTrue(Hash::check('SyntheticOldPass123', $user->fresh()->password));
            $this->assertSame(1, $user->apiTokens()->count());
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS reaudit_failure');
        }
    }

    public function test_pending_submission_status_never_exposes_cached_body(): void
    {
        $user = User::factory()->tourLeader()->create();
        [, $token] = ApiToken::issue($user);
        IdempotencyKey::create(['user_id' => $user->id, 'scope' => 'api:r:'.substr(hash('sha256', 'api:POST:api.tour-leader-reports.store|api/tour-leader-reports'), 0, 54), 'key' => 'AUDIT-TEST pending', 'request_hash' => str_repeat('a', 64), 'response_status' => 0, 'response_body' => '{"synthetic":"not disclosed"}']);
        $this->getJson('/api/tour-leader-reports/submission-status?operation=report&key=AUDIT-TEST%20pending', ['Authorization' => 'Bearer '.$token])
            ->assertOk()->assertExactJson(['data' => ['status' => 'pending', 'resource_id' => null]]);
    }

    public function test_successful_legacy_delete_cleans_file_after_commit(): void
    {
        $user = User::factory()->tourLeader()->create();
        $trip = $this->trip();
        $trip->tourLeaders()->attach($user->id);
        $path = TripExpense::storeReceipt(UploadedFile::fake()->image('synthetic.png', 20, 20));
        $expense = TripExpense::create(['trip_id' => $trip->id, 'user_id' => $user->id, 'category' => 'Lainnya', 'description' => 'AUDIT-TEST', 'amount' => 10000, 'expense_date' => now()->toDateString(), 'receipt_path' => $path]);
        try {
            $this->actingAs($user)->delete(route('tour-leader.expenses.destroy', $expense))->assertRedirect();
            $this->assertDatabaseMissing('trip_expenses', ['id' => $expense->id]);
            $this->assertNull(TripExpense::receiptFileFor($path));
        } finally {
            $expense->deleteReceiptFile();
        }
    }
}
