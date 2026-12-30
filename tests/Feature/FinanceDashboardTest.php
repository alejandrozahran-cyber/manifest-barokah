<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Trip;
use App\Models\User;
use App\Support\FinanceDashboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Dashboard keuangan: halaman/menu sendiri, khusus operasional. */
class FinanceDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function buatData(): Trip
    {
        $trip = Trip::create([
            'name' => 'Open Trip Dufan', 'departure_date' => now()->addMonth()->toDateString(),
            'price_per_person' => 300000, 'seat_quota' => 50,
        ]);
        // Sudah DP: bayar 100rb dari 300rb via transfer.
        $dp = $trip->participants()->create([
            'name' => 'Sinta DP', 'whatsapp' => '081200000001', 'pax' => 1, 'lead_source' => 'Instagram',
        ]);
        $dp->payments()->create(['amount' => 100000, 'paid_at' => now()->toDateString(), 'method' => 'Transfer Bank']);
        // Lunas: 2 orang x 300rb via QRIS.
        $lunas = $trip->participants()->create([
            'name' => 'Budi Lunas', 'whatsapp' => '081200000002', 'pax' => 2, 'lead_source' => 'TikTok',
        ]);
        $lunas->payments()->create(['amount' => 600000, 'paid_at' => now()->toDateString(), 'method' => 'qris']);
        // Belum DP.
        $trip->participants()->create([
            'name' => 'Ani Belum', 'whatsapp' => '081200000003', 'pax' => 1, 'lead_source' => 'WhatsApp',
        ]);
        // Refund bulan ini: bayar 300rb tunai lalu refund 300rb.
        $refund = $trip->participants()->create([
            'name' => 'Rudi Refund', 'whatsapp' => '081200000004', 'pax' => 1, 'lead_source' => 'Lainnya',
            'booking_status' => 'refund', 'refund_amount' => 300000, 'refunded_at' => now(),
        ]);
        $refund->payments()->create(['amount' => 300000, 'paid_at' => now()->toDateString(), 'method' => 'Tunai']);
        // Pembayaran tanpa metode tercatat.
        $dp->payments()->create(['amount' => 50000, 'paid_at' => now()->subMonthNoOverflow()->toDateString(), 'method' => null]);

        return $trip;
    }

    public function test_angka_dashboard_dihitung_dari_data_asli(): void
    {
        $this->buatData();
        $data = FinanceDashboard::data();

        // Masuk bersih: 100+600+300+50 - refund 300 = 750rb.
        $this->assertSame(750000, $data['ringkasan']['uang_masuk']);
        // Belum lunas: Sinta 300-150=150rb + Ani 300rb = 450rb.
        $this->assertSame(450000, $data['ringkasan']['belum_lunas']);
        $this->assertSame(1, $data['peserta']['sudah_dp']['nama']);
        $this->assertSame(1, $data['peserta']['lunas']['nama']);
        $this->assertSame(2, $data['peserta']['lunas']['orang']);
        $this->assertSame(1, $data['peserta']['belum_dp']['nama']);
        $this->assertSame(1, $data['peserta']['refund']['nama']);

        $this->assertCount(12, $data['bulanan']);
        $bulanIni = $data['bulanan'][11];
        $this->assertSame(now()->format('Y-m'), $bulanIni['bulan']);
        // Bulan ini: 100+600+300 - refund 300 = 700rb.
        $this->assertSame(700000, $bulanIni['uang_masuk']);
        $this->assertSame(50000, $data['bulanan'][10]['uang_masuk']);

        $this->assertCount(1, $data['per_trip']);
        $this->assertSame(450000, $data['per_trip'][0]['belum_lunas']);
        $this->assertSame(1, $data['per_trip'][0]['sudah_dp']);

        $metode = collect($data['metode'])->keyBy('metode');
        $this->assertSame(600000, $metode['QRIS']['total']);
        $this->assertSame(100000, $metode['Transfer']['total']);
        $this->assertSame(300000, $metode['Tunai']['total']);
        $this->assertSame(50000, $metode['Tidak tercatat']['total']);
    }

    public function test_halaman_keuangan_operasional_saja_dan_daftar_trip_tetap(): void
    {
        $this->buatData();
        $operasional = User::factory()->operasional()->create();
        $this->actingAs($operasional)->get(route('keuangan.index'))
            ->assertOk()
            ->assertSee('Keuangan')
            ->assertSee('Uang Masuk per Bulan')
            ->assertSee('Belum Lunas per Trip')
            ->assertSee('Rekap per Metode Bayar')
            ->assertSee('Rp750.000');
        // Menu Keuangan tampil di navigasi operasional.
        $this->actingAs($operasional)->get(route('trips.index'))
            ->assertOk()->assertSee(route('keuangan.index'));

        $marketing = User::factory()->marketing()->create();
        $this->actingAs($marketing)->get(route('keuangan.index'))
            ->assertRedirect(route('marketing.index'));
    }

    public function test_api_keuangan_operasional_saja(): void
    {
        $this->buatData();
        [, $tokenOp] = ApiToken::issue(User::factory()->operasional()->create());
        $this->getJson('/api/keuangan', ['Authorization' => 'Bearer '.$tokenOp])
            ->assertOk()
            ->assertJsonPath('data.ringkasan.uang_masuk', 750000)
            ->assertJsonPath('data.peserta.lunas.nama', 1);

        [, $tokenMk] = ApiToken::issue(User::factory()->marketing()->create());
        $this->getJson('/api/keuangan', ['Authorization' => 'Bearer '.$tokenMk])
            ->assertForbidden();
    }
}
