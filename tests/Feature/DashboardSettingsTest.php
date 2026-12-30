<?php

namespace Tests\Feature;

use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function operasional(): User
    {
        return User::create(['name' => 'Teh Syifa', 'username' => 'adminsyifa',
            'email' => 'syifa@example.test', 'password' => bcrypt('rahasia-uji'), 'role' => 'operasional']);
    }

    public function test_login_operasional_masuk_dashboard_dulu_bukan_daftar_trip(): void
    {
        $user = $this->operasional();
        $this->assertSame('dashboard', $user->homeRouteName());

        $this->actingAs($user)->get('/')->assertOk()
            ->assertSee('Dashboard')
            ->assertSee('Menu Utama')
            ->assertSee(route('trips.index'), false)
            ->assertSee(route('guidebooks.index'), false)
            ->assertSee(route('packages.index'), false)
            ->assertSee(route('keuangan.index'), false)
            ->assertSee(route('invoices.dashboard'), false)
            ->assertSee(route('notifications.index'), false)
            ->assertSee(route('invoices.advance.estimates.index'), false)
            ->assertSee(route('trash.index'), false)
            ->assertSee(route('settings.index'), false)
            ->assertSee('header-search', false);
    }

    public function test_daftar_trip_punya_halaman_sendiri(): void
    {
        $this->actingAs($this->operasional())->get('/daftar-trip')->assertOk()
            ->assertSee('Daftar Trip');
    }

    public function test_menu_settings_hanya_di_settings_bukan_di_lainnya(): void
    {
        $user = $this->operasional();
        $response = $this->actingAs($user)->get('/');
        $response->assertOk()
            ->assertSee('Settings')
            ->assertDontSee('Audit Log')
            ->assertDontSee('Cadangan Data')
            ->assertDontSee('Sesi Perangkat')
            ->assertDontSee('Reminder H-5')
            ->assertDontSee('Ganti Password');

        $this->actingAs($user)->get('/settings')->assertOk()
            ->assertSee('Audit Log')
            ->assertSee('Cadangan Data')
            ->assertSee('Sesi Perangkat')
            ->assertSee('Reminder H-5')
            ->assertSee('Ganti Password');
    }

    public function test_beranda_punya_grafik_keuangan_dari_data_nyata(): void
    {
        $trip = Trip::create([
            'name' => 'Open Trip Dufan', 'departure_date' => now()->addMonth()->toDateString(),
            'price_per_person' => 300000, 'seat_quota' => 50,
        ]);
        $dp = $trip->participants()->create([
            'name' => 'Sinta DP', 'whatsapp' => '081200000001', 'pax' => 1, 'lead_source' => 'Instagram',
        ]);
        $dp->payments()->create(['amount' => 100000, 'paid_at' => now()->toDateString(), 'method' => 'Transfer']);
        $lunas = $trip->participants()->create([
            'name' => 'Budi Lunas', 'whatsapp' => '081200000002', 'pax' => 2, 'lead_source' => 'TikTok',
        ]);
        $lunas->payments()->create(['amount' => 600000, 'paid_at' => now()->toDateString(), 'method' => 'QRIS']);
        $trip->participants()->create([
            'name' => 'Ani Belum', 'whatsapp' => '081200000003', 'pax' => 1, 'lead_source' => 'WhatsApp',
        ]);

        // Masuk 700rb, belum lunas 200rb (Sinta) + 300rb (Ani) = 500rb,
        // terkumpul 700/1200 = 58%. Angka grafik = angka server.
        $this->actingAs($this->operasional())->get('/')->assertOk()
            ->assertSee('Grafik Keuangan')
            ->assertSee('DASH-FIN v1', false)
            ->assertSee('dash-fin-donut', false)
            ->assertSee('58%')
            ->assertSee('Rp700.000')
            ->assertSee('Rp500.000')
            ->assertSee('Uang masuk bersih per bulan, 12 bulan terakhir')
            ->assertSee(route('keuangan.index'), false);
    }
}
