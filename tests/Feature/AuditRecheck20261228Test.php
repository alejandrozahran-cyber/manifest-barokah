<?php

namespace Tests\Feature;

use App\Models\MarketingFollowerSnapshot;
use App\Models\Trip;
use App\Models\User;
use App\Support\PackageCalculator;
use App\Support\ParticipantImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Regresi recheck audit eksternal 28 Des 2026. */
class AuditRecheck20261228Test extends TestCase
{
    use RefreshDatabase;

    public function test_trip_baru_tanpa_template_kosong(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin)->get(route('trips.create'))
            ->assertOk()->assertDontSee('value="'.config('trip_templates.0.name').'"', false);
        $this->actingAs($admin)->get(route('trips.create', ['template' => 0]))
            ->assertOk()->assertSee('value="'.config('trip_templates.0.name').'"', false);
    }

    public function test_impor_header_salah_dan_baris_contoh(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, "foo,bar\nA,081200000001\n");
        $this->assertArrayHasKey('error', ParticipantImport::parseCsv($path));

        file_put_contents($path, "nama,whatsapp,jumlah\nContoh Nama,081234567890,2\n");
        $rows = ParticipantImport::parseCsv($path);
        $trip = Trip::create(['name' => 'T', 'departure_date' => '2027-02-01',
            'price_per_person' => 100000, 'seat_quota' => 50]);
        $validated = ParticipantImport::validateRows($trip, $rows);
        $this->assertNotEmpty($validated[0]['errors']);
        @unlink($path);
    }

    public function test_hotel_nol_malam_dan_single_semua_hotel(): void
    {
        $items = [
            ['unit' => 'per_room_night', 'unit_price' => 400000, 'occupancy' => 2, 'multiplier' => 1],
            ['unit' => 'per_room_night', 'unit_price' => 600000, 'occupancy' => 2, 'multiplier' => 2],
        ];
        $nol = PackageCalculator::calculate($items, ['participants' => 10, 'nights' => 0]);
        $this->assertSame(0, $nol['total_cost']);
        $this->assertNotEmpty($nol['input_warnings']);

        $dua = PackageCalculator::calculate($items, ['participants' => 10, 'nights' => 2]);
        // (400rb*1 + 600rb*2) * 2 malam * (1 - 1/2)
        $this->assertSame(1600000, $dua['single_supplement']);
    }

    public function test_snapshot_follower_disaring_akhir_bulan(): void
    {
        MarketingFollowerSnapshot::create(['platform' => 'Instagram', 'followers' => 100, 'recorded_at' => '2026-11-20']);
        MarketingFollowerSnapshot::create(['platform' => 'Instagram', 'followers' => 200, 'recorded_at' => '2026-12-20']);
        $nov = MarketingFollowerSnapshot::latestPerPlatform('2026-11-30');
        $this->assertSame(100, $nov[0]['followers']);
    }

    public function test_konten_terjadwal_wajib_tanggal(): void
    {
        $rules = \App\Http\Controllers\MarketingController::contentRules();
        $validator = \Illuminate\Support\Facades\Validator::make(
            ['title' => 'X', 'platform' => 'Instagram', 'status' => 'scheduled'], $rules);
        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('scheduled_at', $validator->errors()->toArray());
    }
}
