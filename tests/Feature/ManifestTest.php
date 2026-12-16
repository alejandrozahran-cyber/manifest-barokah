<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManifestTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_status_flow_belum_dp_sudah_dp_lunas(): void
    {
        $admin = User::factory()->create();
        $trip = Trip::create([
            'name' => 'Open Trip Dufan Ancol',
            'departure_date' => '2027-01-17',
            'price_per_person' => 345000,
            'seat_quota' => 50,
        ]);
        $participant = $trip->participants()->create([
            'name' => 'Peserta Uji',
            'whatsapp' => '081234567890',
            'pax' => 2,
        ]);

        $this->assertSame('Belum DP', $participant->fresh()->status());
        $this->assertSame(690000, $participant->totalDue());
        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', $participant->billingLink());

        $this->actingAs($admin)->post(route('payments.store', $participant), [
            'amount' => 200000,
            'paid_at' => '2026-12-15',
            'method' => 'Transfer',
        ])->assertRedirect();
        $this->assertSame('Sudah DP', $participant->fresh()->status());
        $this->assertSame(490000, $participant->fresh()->balance());

        $this->actingAs($admin)->post(route('payments.payOff', $participant))->assertRedirect();
        $this->assertSame('Lunas', $participant->fresh()->status());
        $this->assertSame(48, $trip->fresh()->seatsLeft());
        $this->assertSame(690000, $trip->fresh()->moneyIn());
        $this->assertSame(0, $trip->fresh()->moneyOutstanding());

        $this->actingAs($admin)->get(route('trips.report', $trip))
            ->assertOk()
            ->assertSee('Uang masuk: Rp690.000');
        $this->actingAs($admin)->get(route('trips.csv', $trip))->assertOk();
    }
}
