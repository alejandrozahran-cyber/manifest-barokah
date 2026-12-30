<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\TourLeaderReport;
use App\Models\TripExpense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ExpenseReceiptPrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_receipt_requires_authorized_user_or_token(): void
    {
        $leader = User::factory()->tourLeader()->create();
        $other = User::factory()->tourLeader()->create();
        $owner = User::factory()->owner()->create();
        $ops = User::factory()->operasional()->create();
        $marketing = User::factory()->marketing()->create();
        $report = TourLeaderReport::create([
            'user_id' => $leader->id, 'report_date' => now()->toDateString(),
            'trip_name' => 'AUDIT-TEST',
        ]);
        $logicalPath = TripExpense::storeReceipt(UploadedFile::fake()->image('struk-uji.png', 30, 30));
        $expense = TripExpense::create([
            'report_id' => $report->id, 'user_id' => $leader->id,
            'category' => 'Lainnya', 'description' => 'AUDIT-TEST',
            'amount' => 1000, 'expense_date' => now()->toDateString(),
            'receipt_path' => $logicalPath,
        ]);
        try {
            $this->assertFileDoesNotExist(public_path($logicalPath));
            $this->assertFileExists(storage_path('app/private/receipts/'.basename($logicalPath)));
            $this->get(route('expenses.receipt', $expense))->assertRedirect('/login');
            $this->getJson(route('api.expenses.receipt', $expense))->assertUnauthorized();
            $this->actingAs($other)->get(route('expenses.receipt', $expense))->assertForbidden();

            foreach ([$leader, $owner, $ops, $marketing] as $allowed) {
                $this->actingAs($allowed)->get(route('expenses.receipt', $expense))
                    ->assertOk()->assertHeader('Content-Type', 'image/png');
                [, $token] = ApiToken::issue($allowed);
                $r = $this->get(route('api.expenses.receipt', $expense), ['Authorization' => 'Bearer '.$token]);
                $r->assertOk()->assertHeader('Content-Type', 'image/png');
                $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
            }
            [, $token] = ApiToken::issue($other);
            $this->getJson(route('api.expenses.receipt', $expense), ['Authorization' => 'Bearer '.$token])
                ->assertForbidden();
            $this->assertNull(TripExpense::receiptFileFor('images/struk-biaya/../../.env'));
        } finally {
            $expense->deleteReceiptFile();
        }
    }
}
