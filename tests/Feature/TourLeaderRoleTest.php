<?php

namespace Tests\Feature;

use App\Models\AdminNotification;
use App\Models\SosAlert;
use App\Models\TourLeaderLocation;
use App\Models\Trip;
use App\Models\TripExpense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Role tour leader + owner (Pak Rizal pantau semua):
 * tour leader hanya trip yang ditugaskan, sharelock live,
 * SOS, laporan biaya per kategori + foto struk.
 */
class TourLeaderRoleTest extends TestCase
{
    use RefreshDatabase;

    private function trip(string $name = 'Trip Uji'): Trip
    {
        return Trip::create([
            'name' => $name,
            'destination' => 'Pangalengan',
            'departure_date' => now()->addDays(3)->format('Y-m-d'),
            'price_per_person' => 345000,
            'seat_quota' => 50,
        ]);
    }

    public function test_tour_leader_hanya_lihat_trip_yang_ditugaskan(): void
    {
        $leader = User::factory()->tourLeader()->create();
        $mine = $this->trip('Trip Ditugaskan');
        $other = $this->trip('Trip Orang Lain');
        $mine->tourLeaders()->attach($leader->id);

        $this->actingAs($leader)->get(route('tour-leader.index'))
            ->assertOk()->assertSee('Trip Ditugaskan')
            ->assertDontSee('Trip Orang Lain');
        $this->actingAs($leader)->get(route('tour-leader.show', $mine))->assertOk();
        $this->actingAs($leader)->get(route('tour-leader.show', $other))->assertForbidden();
        // Halaman operasional/marketing tertutup, diarahkan ke Trip Saya.
        $this->actingAs($leader)->get(route('dashboard'))
            ->assertRedirect(route('tour-leader.index'));
        $this->actingAs($leader)->get(route('pantau.index'))
            ->assertRedirect(route('tour-leader.index'));
    }

    public function test_sharelock_dan_sos_masuk_notifikasi_owner_operasional(): void
    {
        $leader = User::factory()->tourLeader()->create();
        $owner = User::factory()->owner()->create();
        $ops = User::factory()->operasional()->create();
        $marketing = User::factory()->marketing()->create();
        $trip = $this->trip();
        $trip->tourLeaders()->attach($leader->id);

        $this->actingAs($leader)
            ->postJson(route('tour-leader.location', $trip), [
                'latitude' => -7.1, 'longitude' => 107.6, 'accuracy' => 12,
            ])->assertOk();
        $this->assertDatabaseHas('tour_leader_locations', [
            'user_id' => $leader->id, 'trip_id' => $trip->id, 'sharing' => 1,
        ]);

        $this->actingAs($leader)
            ->postJson(route('tour-leader.sos', $trip), ['message' => 'bus mogok'])
            ->assertOk();
        $sos = SosAlert::firstOrFail();
        $this->assertSame('aktif', $sos->status);
        // Koordinat SOS jatuh ke posisi sharelock terakhir.
        $this->assertEqualsWithDelta(-7.1, (float) $sos->latitude, 0.0001);
        $this->assertSame(1, AdminNotification::where('type', 'sos')
            ->where('user_id', $owner->id)->count());
        $this->assertSame(1, AdminNotification::where('type', 'sos')
            ->where('user_id', $ops->id)->count());
        $this->assertSame(0, AdminNotification::where('type', 'sos')
            ->where('user_id', $marketing->id)->count());

        // Pantau: owner + operasional melihat peta & SOS.
        $this->actingAs($owner)->get(route('pantau.index'))
            ->assertOk()->assertSee('SOS AKTIF')->assertSee($leader->name);
        $this->actingAs($ops)->get(route('pantau.index'))->assertOk();
        $this->actingAs($owner)->post(route('pantau.sos.ack', $sos))
            ->assertRedirect();
        $this->assertSame('ditangani', $sos->fresh()->status);
        $this->actingAs($owner)->post(route('pantau.sos.resolve', $sos));
        $this->assertSame('selesai', $sos->fresh()->status);

        // Berhenti berbagi menyembunyikan dari pantau.
        $this->actingAs($leader)
            ->postJson(route('tour-leader.location.stop', $trip))->assertOk();
        $this->assertFalse(TourLeaderLocation::firstOrFail()->sharing);
    }

    public function test_laporan_biaya_per_kategori_dengan_foto_struk(): void
    {
        $leader = User::factory()->tourLeader()->create();
        $trip = $this->trip();
        $trip->tourLeaders()->attach($leader->id);

        $this->actingAs($leader)->post(route('tour-leader.expenses.store', $trip), [
            'category' => 'Tol & Parkir',
            'description' => 'tol Jagorawi',
            'amount' => 150000,
            'expense_date' => now()->format('Y-m-d'),
            'receipt' => UploadedFile::fake()->image('struk.jpg', 400, 300),
        ])->assertRedirect();
        $this->actingAs($leader)->post(route('tour-leader.expenses.store', $trip), [
            'category' => 'Makan & Minum',
            'description' => 'makan siang rombongan',
            'amount' => 500000,
            'expense_date' => now()->format('Y-m-d'),
        ])->assertRedirect();

        $this->assertSame(
            ['Makan & Minum' => 500000, 'Tol & Parkir' => 150000],
            TripExpense::totalsByCategory($trip->id)
        );
        $withReceipt = TripExpense::whereNotNull('receipt_path')->firstOrFail();
        $this->assertNotNull($withReceipt->receiptUrl());
        @unlink(public_path($withReceipt->receipt_path));

        // Kategori karangan ditolak; trip tak ditugaskan 403.
        $this->actingAs($leader)->post(route('tour-leader.expenses.store', $trip), [
            'category' => 'Ngawur', 'description' => 'x', 'amount' => 1,
            'expense_date' => now()->format('Y-m-d'),
        ])->assertSessionHasErrors('category');
        $other = $this->trip('Bukan Trip Saya');
        $this->actingAs($leader)->post(route('tour-leader.expenses.store', $other), [
            'category' => 'BBM', 'description' => 'x', 'amount' => 1,
            'expense_date' => now()->format('Y-m-d'),
        ])->assertForbidden();
    }

    public function test_owner_pantau_semua_read_only_dan_buat_akun(): void
    {
        $owner = User::factory()->owner()->create();
        $trip = $this->trip();

        // Owner membuka operasional + marketing (pantau).
        $this->actingAs($owner)->get(route('dashboard'))->assertOk();
        $this->actingAs($owner)->get(route('marketing.index'))->assertOk();
        // Tapi mutasi operasional ditolak read-only.
        $this->actingAs($owner)->post(route('trips.store'), [
            'name' => 'Trip Owner', 'departure_date' => now()->format('Y-m-d'),
            'price_per_person' => 1, 'seat_quota' => 1,
        ])->assertForbidden();
        $this->assertDatabaseMissing('trips', ['name' => 'Trip Owner']);

        // Owner membuat akun tour leader lalu menugaskannya.
        $this->actingAs($owner)->post(route('pantau.accounts.store'), [
            'name' => 'Kang Uji', 'username' => 'kanguji',
            'role' => 'tour_leader',
            'password' => 'password-uji-123',
            'password_confirmation' => 'password-uji-123',
        ])->assertRedirect();
        $leader = User::where('username', 'kanguji')->firstOrFail();
        $this->assertTrue($leader->isTourLeader());

        $this->actingAs($owner)->post(route('pantau.assign'), [
            'trip_id' => $trip->id, 'user_id' => $leader->id,
        ])->assertRedirect();
        $this->assertTrue($trip->tourLeaders()->where('users.id', $leader->id)->exists());
    }
}
