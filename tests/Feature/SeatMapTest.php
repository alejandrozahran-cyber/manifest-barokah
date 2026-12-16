<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\SeatMap;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeatMapTest extends TestCase
{
    use RefreshDatabase;

    private function scenario(): array
    {
        $admin = User::factory()->create();
        $trip = Trip::create([
            'name' => 'Open Trip Ancol – Dufan',
            'departure_date' => '2026-12-20',
            'price_per_person' => 335000,
            'seat_quota' => 50,
            'meeting_points' => 'Alun-alun Cisaat',
        ]);
        $zahran = $trip->participants()->create([
            'name' => 'Zahran', 'whatsapp' => '081200000000', 'pax' => 3,
            'meeting_point' => 'Alun-alun Cisaat', 'lead_source' => 'Instagram',
        ]);
        $pesertaB = $trip->participants()->create([
            'name' => 'Peserta B', 'whatsapp' => '081200000001', 'pax' => 2,
            'meeting_point' => 'Alun-alun Cisaat', 'lead_source' => 'TikTok',
        ]);

        return [$admin, $trip, $zahran, $pesertaB];
    }

    public function test_bus_besar_50_layout_matches_example_photo(): void
    {
        [, $trip] = $this->scenario();
        $map = SeatMap::forTrip($trip);

        $this->assertSame(50, $map->total_seats);
        $rows = $map->rows();
        $this->assertCount(12, $rows); // 11 baris reguler + baris belakang
        $this->assertSame(['back' => false, 'left' => [4, 3], 'right' => [2, 1]], $rows[0]);
        $this->assertSame(['back' => false, 'left' => [44, 43], 'right' => [42, 41]], $rows[10]);
        $this->assertSame(['back' => true, 'left' => [50, 49, 48, 47, 46, 45], 'right' => []], $rows[11]);
        $this->assertSame(['AC', 'TV LCD', 'Karaoke', 'Reclining Seat', 'Charger HP'], $map->facilityList());
    }

    public function test_presets_hiace_medium_and_custom_1_to_100(): void
    {
        [$admin, $trip] = $this->scenario();

        $this->actingAs($admin)->put(route('seat-maps.update', $trip), ['preset' => 'hiace'])
            ->assertRedirect()->assertSessionHas('success');
        $map = SeatMap::forTrip($trip)->fresh();
        $this->assertSame([15, 2, 1, 3], [$map->total_seats, $map->seats_left, $map->seats_right, $map->back_row_seats]);
        $rows = $map->rows();
        $this->assertSame(['back' => false, 'left' => [3, 2], 'right' => [1]], $rows[0]);
        $this->assertSame([15, 14, 13], $rows[array_key_last($rows)]['left']);

        $this->actingAs($admin)->put(route('seat-maps.update', $trip), ['preset' => 'bus_medium'])
            ->assertRedirect();
        $this->assertSame(33, SeatMap::forTrip($trip)->fresh()->total_seats);

        // Custom bebas sampai 100 kursi, susunan 3-2 + belakang 10.
        $this->actingAs($admin)->put(route('seat-maps.update', $trip), [
            'preset' => 'custom', 'total_seats' => 100,
            'seats_left' => 3, 'seats_right' => 2, 'back_row_seats' => 10,
            'facilities' => "AC\nToilet",
        ])->assertRedirect();
        $map = SeatMap::forTrip($trip)->fresh();
        $this->assertSame(100, $map->total_seats);
        $rows = $map->rows();
        $this->assertSame([5, 4, 3], $rows[0]['left']);
        $this->assertSame([100, 99, 98, 97, 96, 95, 94, 93, 92, 91], $rows[array_key_last($rows)]['left']);

        // Di luar 1-100 ditolak.
        $this->actingAs($admin)->put(route('seat-maps.update', $trip), [
            'preset' => 'custom', 'total_seats' => 101,
        ])->assertSessionHasErrors('total_seats');
    }

    public function test_assign_participant_manual_name_label_color_swap_and_clear(): void
    {
        [$admin, $trip, $zahran] = $this->scenario();
        $map = SeatMap::forTrip($trip);

        // Klik kursi -> pilih peserta manifest, warna rombongan + label custom.
        $this->actingAs($admin)->put(route('seat-maps.assign', [$trip, 3]), [
            'participant_id' => $zahran->id, 'color' => '#FFE699', 'label' => '3A',
        ])->assertRedirect();
        $seat = $map->fresh('assignments.participant')->assignmentFor(3);
        $this->assertSame('Zahran', $seat->displayName());
        $this->assertSame('3A', $seat->displayLabel());
        $this->assertSame('#FFE699', $seat->color);
        $this->assertSame('3A', $zahran->fresh()->seatNumbers());

        // Nama manual tanpa peserta + warna diterapkan ke rombongan peserta.
        $map->assignSeat(4, ['participant_id' => $zahran->id, 'occupant_name' => 'Anggota Rombongan']);
        $this->actingAs($admin)->put(route('seat-maps.assign', [$trip, 3]), [
            'participant_id' => $zahran->id, 'color' => '#F8BBD0', 'label' => '3A',
            'apply_color_to_group' => 1,
        ])->assertRedirect();
        $map->load('assignments');
        $this->assertSame('#F8BBD0', $map->assignmentFor(4)->color);
        $this->assertSame('Anggota Rombongan', $map->assignmentFor(4)->displayName());

        // Tukar kursi 3 <-> 10 (pindah), label nomor tetap di kursinya.
        $this->actingAs($admin)->post(route('seat-maps.swap', $trip), ['seat_a' => 3, 'seat_b' => 10])
            ->assertRedirect();
        $map->load('assignments.participant');
        $this->assertSame('Zahran', $map->assignmentFor(10)->displayName());
        $this->assertNull($map->assignmentFor(3)->displayName());
        $this->assertSame('3A', $map->assignmentFor(3)->displayLabel());

        // Kosongkan kursi.
        $this->actingAs($admin)->delete(route('seat-maps.clear', [$trip, 10]))->assertRedirect();
        $this->assertNull($map->fresh('assignments')->assignmentFor(10));

        // Peserta trip lain tidak bisa ditempatkan.
        $other = Trip::create(['name' => 'Lain', 'departure_date' => '2027-01-01', 'price_per_person' => 1, 'seat_quota' => 10]);
        $outsider = $other->participants()->create(['name' => 'Luar', 'whatsapp' => '0812', 'pax' => 1]);
        $this->actingAs($admin)->put(route('seat-maps.assign', [$trip, 5]), [
            'participant_id' => $outsider->id,
        ])->assertStatus(422);
    }

    public function test_auto_fill_from_manifest_and_shrink_cleans_seats(): void
    {
        [$admin, $trip, $zahran, $pesertaB] = $this->scenario();
        $map = SeatMap::forTrip($trip);

        $this->actingAs($admin)->post(route('seat-maps.autoFill', $trip))->assertRedirect();
        $map->load('assignments.participant');
        $this->assertSame(5, $map->occupiedCount()); // Zahran 3 + Peserta B 2
        $this->assertSame('Zahran', $map->assignmentFor(1)->displayName());
        $this->assertSame('Zahran (2)', $map->assignmentFor(2)->displayName());
        $this->assertSame('Peserta B', $map->assignmentFor(4)->displayName());
        // Satu rombongan satu warna.
        $this->assertSame($map->assignmentFor(1)->color, $map->assignmentFor(3)->color);
        $this->assertNotSame($map->assignmentFor(1)->color, $map->assignmentFor(4)->color);
        $this->assertTrue($map->unseatedParticipants()->isEmpty());

        // Isi otomatis kedua tidak menggandakan.
        $this->assertSame(0, $map->autoFill());

        // Mengecilkan denah membersihkan penempatan di luar jumlah baru.
        $map->assignSeat(50, ['occupant_name' => 'Paling Belakang']);
        $this->actingAs($admin)->put(route('seat-maps.update', $trip), ['preset' => 'hiace'])->assertRedirect();
        $this->assertNull($map->fresh('assignments')->assignmentFor(50));
    }

    public function test_editor_page_public_share_link_and_wa_text(): void
    {
        [$admin, $trip, $zahran] = $this->scenario();
        $map = SeatMap::forTrip($trip);
        $map->assignSeat(1, ['participant_id' => $zahran->id]);

        $this->get(route('seat-maps.show', $trip))->assertRedirect('/login');
        $this->actingAs($admin)->get(route('seat-maps.show', $trip))
            ->assertOk()
            ->assertSee('DENAH DUDUK')->assertSee('DASHBOARD')
            ->assertSee('CO DRIVER')->assertSee('TL')->assertSee('DRIVER')
            ->assertSee('FASILITAS BUS')->assertDontSee('PANDAWA')
            ->assertSee('Zahran')->assertSee('Isi Otomatis dari Manifest')
            ->assertSee('Preset kendaraan')->assertSee('Bagikan via WA');
        $this->actingAs($admin)->get(route('trips.show', $trip))
            ->assertOk()->assertSee('Denah Duduk')->assertSee('Kursi 1');

        // Link publik tanpa login, read-only.
        $this->get($map->shareUrl())->assertOk()
            ->assertSee('DENAH DUDUK')->assertSee('Zahran')
            ->assertDontSee('Isi Otomatis dari Manifest');
        $this->get('/denah/token-salah')->assertNotFound();

        $text = $map->shareText();
        $this->assertStringContainsString('DENAH DUDUK', $text);
        $this->assertStringContainsString('Kursi 1: Zahran', $text);
        $this->assertStringContainsString($map->shareUrl(), $text);
        $this->assertStringStartsWith('https://wa.me/?text=', $map->shareWaLink());
    }

    public function test_api_seat_map_for_flutter(): void
    {
        [$admin, $trip, $zahran] = $this->scenario();
        [, $token] = ApiToken::issue($admin);
        $headers = ['Authorization' => 'Bearer '.$token];
        $this->getJson('/api/trips/'.$trip->id.'/seat-map')->assertUnauthorized();

        $this->withHeaders($headers)->getJson('/api/trips/'.$trip->id.'/seat-map')
            ->assertOk()
            ->assertJsonPath('data.total_seats', 50)
            ->assertJsonPath('data.rows.0.left', [4, 3])
            ->assertJsonPath('data.rows.0.right', [2, 1])
            ->assertJsonPath('data.presets.hiace.total_seats', 15);

        $this->withHeaders($headers)->putJson('/api/trips/'.$trip->id.'/seat-map', ['preset' => 'hiace'])
            ->assertOk()->assertJsonPath('data.total_seats', 15);

        $this->withHeaders($headers)->putJson('/api/trips/'.$trip->id.'/seat-map/seats/2', [
            'participant_id' => $zahran->id, 'color' => '#C6EFCE',
        ])->assertOk()
            ->assertJsonPath('data.occupied_count', 1)
            ->assertJsonPath('data.seats.0.occupant_name', 'Zahran');

        $this->withHeaders($headers)->postJson('/api/trips/'.$trip->id.'/seat-map/swap', [
            'seat_a' => 2, 'seat_b' => 7,
        ])->assertOk()->assertJsonPath('data.seats.0.seat_number', 7);

        $this->withHeaders($headers)->postJson('/api/trips/'.$trip->id.'/seat-map/auto-fill')
            ->assertOk()->assertJsonPath('filled', 4); // Zahran sisa 2 + Peserta B 2

        $this->withHeaders($headers)->deleteJson('/api/trips/'.$trip->id.'/seat-map/seats/7')
            ->assertOk()->assertJsonPath('data.occupied_count', 4);

    }
    public function test_tata_letak_halaman_bisa_di_custom(): void
    {
        [$admin, $trip] = $this->scenario();
        $this->actingAs($admin)->put(route('seat-maps.update', $trip), [
            'preset' => 'bus_besar',
            'custom_title' => 'DENAH ROMBONGAN',
            'table_position' => 'below',
            'show_facilities' => 0,
            'dashboard_label' => 'DASHBOARD BUS',
        ])->assertRedirect();

        $map = SeatMap::forTrip($trip->fresh());
        $this->assertSame('DENAH ROMBONGAN', $map->custom_title);
        $this->assertSame('below', $map->table_position);
        $this->assertFalse((bool) $map->show_facilities);
        $this->assertSame('DASHBOARD BUS', $map->dashboard_label);

        $this->actingAs($admin)->get(route('seat-maps.show', $trip))
            ->assertOk()
            ->assertSee('DENAH ROMBONGAN')
            ->assertSee('main below', false)
            ->assertSee('DASHBOARD BUS')
            ->assertDontSee('FASILITAS BUS')
            ->assertDontSee('PANDAWA');
    }

    public function test_judul_trip_tanggal_dan_fasilitas_bisa_di_custom_bebas(): void
    {
        [$admin, $trip] = $this->scenario();

        // Default: judul dari nama trip, tanggal dari keberangkatan.
        $map = SeatMap::forTrip($trip);
        $this->assertSame('Open Trip', $map->tripTitleLine1());
        $this->assertSame('Ancol – Dufan', $map->tripTitleLine2());
        $this->assertStringContainsString('20 Desember 2026', $map->tripDateText());

        // Custom bebas per denah + fasilitas tambah/hapus baris.
        $this->actingAs($admin)->put(route('seat-maps.update', $trip), [
            'preset' => 'bus_besar',
            'custom_trip_title' => 'Family Gathering',
            'custom_trip_subtitle' => 'Kecamatan Sukaraja',
            'custom_date_text' => 'Sabtu–Minggu, 19–20 Des 2026 • Berangkat 04.00',
            'facilities' => "AC\nWiFi\nUSB Charger tiap kursi\nSelimut + Bantal",
        ])->assertRedirect();

        $map = $map->fresh();
        $this->assertSame('Family Gathering', $map->tripTitleLine1());
        $this->assertSame('Kecamatan Sukaraja', $map->tripTitleLine2());
        $this->assertSame('Sabtu–Minggu, 19–20 Des 2026 • Berangkat 04.00', $map->tripDateText());
        $this->assertSame(['AC', 'WiFi', 'USB Charger tiap kursi', 'Selimut + Bantal'], $map->facilityList());
        // Nama/tanggal trip di manifest tidak ikut berubah.
        $this->assertSame('Open Trip Ancol – Dufan', $trip->fresh()->name);

        // Tampil di lembar denah admin + link publik + teks WA.
        $this->actingAs($admin)->get(route('seat-maps.show', $trip))
            ->assertOk()->assertSee('Family Gathering')->assertSee('Kecamatan Sukaraja')
            ->assertSee('Berangkat 04.00')->assertSee('USB Charger tiap kursi')
            ->assertDontSee('Karaoke');
        $this->get(route('seat-maps.public', $map->ensureShareToken()))
            ->assertOk()->assertSee('Family Gathering')->assertSee('Selimut + Bantal');
        $this->assertStringContainsString('Family Gathering Kecamatan Sukaraja', $map->shareText());

        // API: fasilitas sebagai array + kosongkan custom balik ke default.
        [, $token] = ApiToken::issue($admin);
        $headers = ['Authorization' => 'Bearer '.$token];
        $this->withHeaders($headers)->putJson('/api/trips/'.$trip->id.'/seat-map', [
            'facilities' => ['AC', 'Toilet', 'Dispenser'],
        ])->assertOk()->assertJsonPath('data.facilities', ['AC', 'Toilet', 'Dispenser'])
            ->assertJsonPath('data.trip_title_line1', 'Family Gathering');
        $this->withHeaders($headers)->putJson('/api/trips/'.$trip->id.'/seat-map', [
            'custom_trip_title' => '', 'custom_trip_subtitle' => '', 'custom_date_text' => '',
        ])->assertOk()->assertJsonPath('data.trip_title_line1', 'Open Trip')
            ->assertJsonPath('data.custom_trip_title', null);
    }
}
