<?php

namespace Tests\Feature;

use App\Models\TourLeaderReport;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReceiptCameraTest extends TestCase
{
    use RefreshDatabase;

    public function test_expense_forms_use_camera_only_and_keep_photo_optional(): void
    {
        $leader = User::factory()->tourLeader()->create();
        $report = TourLeaderReport::create([
            'user_id' => $leader->id,
            'report_date' => now()->toDateString(),
            'trip_name' => 'AUDIT-TEST Camera',
        ]);
        $trip = Trip::create([
            'name' => 'AUDIT-TEST Camera Legacy',
            'departure_date' => now()->addDay()->toDateString(),
            'price_per_person' => 100000,
            'seat_quota' => 20,
        ]);
        $trip->tourLeaders()->attach($leader->id);

        foreach ([
            route('tour-leader-reports.show', $report),
            route('tour-leader.show', $trip),
        ] as $url) {
            $response = $this->actingAs($leader)->get($url)->assertOk()
                ->assertSee('data-receipt-camera', false)
                ->assertSee('Ambil Foto Struk')
                ->assertSee('receipt-camera.js')
                ->assertDontSee('Pilih dari galeri');

            preg_match('/<input\b[^>]*\bname="receipt"[^>]*>/s',
                $response->getContent(), $matches);
            $this->assertNotEmpty($matches);
            $this->assertStringContainsString('capture="environment"', $matches[0]);
            $this->assertStringContainsString('hidden', $matches[0]);
            $this->assertDoesNotMatchRegularExpression('/\brequired\b/', $matches[0]);
        }

        $this->actingAs($leader)->post(route('tour-leader-reports.expenses.store', $report), [
            'description' => 'AUDIT-TEST tanpa foto',
            'amount' => 50000,
            'expense_date' => now()->toDateString(),
        ])->assertRedirect();
        $this->assertDatabaseHas('trip_expenses', [
            'report_id' => $report->id,
            'description' => 'AUDIT-TEST tanpa foto',
            'receipt_path' => null,
        ]);
    }
}
