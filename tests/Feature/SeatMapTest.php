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
        // Fasilitas tidak dikarang: denah baru kosong sampai admin mengisi.
        $this->assertSame([], $map->facilityList());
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
        $this->assertSame('Anggota Rombongan (Zahran)', $map->assignmentFor(4)->displayName());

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

public function test_simpan_kursi_tanpa_label_warna_mempertahankan_data_lama(): void
    {
        [$admin, $trip, $zahran, $pesertaB] = $this->scenario();
        $map = SeatMap::forTrip($trip);

        // Data lama: label khusus + warna kustom.
        $map->assignSeat(3, [
            'participant_id' => $zahran->id, 'occupant_name' => 'Putri',
            'label' => '3A', 'color' => '#123456',
        ]);

        // Editor simpel tidak mengirim label/color sama sekali:
        // keduanya dipertahankan, nama tampil Putri (Zahran).
        $this->actingAs($admin)->put(route('seat-maps.assign', [$trip, 3]), [
            'participant_id' => $zahran->id, 'occupant_name' => 'Putri',
        ])->assertRedirect();
        $seat = $map->fresh('assignments.participant')->assignmentFor(3);
        $this->assertSame('3A', $seat->label);
        $this->assertSame('#123456', $seat->color);
        $this->assertSame('Putri (Zahran)', $seat->displayName());

        // Label/color dikirim kosong eksplisit (API lama): label
        // dikosongkan, warna kembali palet otomatis peserta.
        $this->actingAs($admin)->put(route('seat-maps.assign', [$trip, 3]), [
            'participant_id' => $zahran->id, 'occupant_name' => '',
            'label' => '', 'color' => '',
        ])->assertRedirect();
        $seat = $map->fresh('assignments.participant')->assignmentFor(3);
        $this->assertNull($seat->label);
        $this->assertSame(SeatMap::colorForParticipant($zahran->id), $seat->color);
        $this->assertSame('Zahran', $seat->displayName());

        // Peserta beda menimpa tanpa label/color: label kursi tetap,
        // warna kustom penghuni lama tidak ikut terbawa.
        $map->assignSeat(4, [
            'participant_id' => $zahran->id, 'label' => '4A', 'color' => '#123456',
        ]);
        $this->actingAs($admin)->put(route('seat-maps.assign', [$trip, 4]), [
            'participant_id' => $pesertaB->id, 'confirm_overwrite' => 1,
        ])->assertRedirect();
        $seat = $map->fresh('assignments.participant')->assignmentFor(4);
        $this->assertSame('4A', $seat->label);
        $this->assertSame(SeatMap::colorForParticipant($pesertaB->id), $seat->color);
        $this->assertSame('Peserta B', $seat->displayName());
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

        // Mengecilkan denah yang mengosongkan kursi terisi ditolak
        // tanpa konfirmasi, lalu berhasil dengan confirm_shrink.
        $map->assignSeat(50, ['occupant_name' => 'Paling Belakang']);
        $this->actingAs($admin)->put(route('seat-maps.update', $trip), ['preset' => 'hiace'])
            ->assertSessionHasErrors('total_seats');
        $this->assertNotNull($map->fresh('assignments')->assignmentFor(50));
        $this->actingAs($admin)->put(route('seat-maps.update', $trip),
            ['preset' => 'hiace', 'confirm_shrink' => 1])->assertRedirect();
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
            ->assertDontSee('FASILITAS BUS')->assertDontSee('PANDAWA')
            ->assertSee('Zahran')->assertSee('Isi Otomatis dari Manifest')
            ->assertSee('Preset kendaraan')->assertSee('Bagikan via WA')
            // Editor simpel: popup kursi + Pengaturan tertutup,
            // tanpa color picker/label khusus/dropdown tukar lama.
            ->assertSee('Yang bayar')->assertSee('Nama yang duduk')
            ->assertSee('Pindah / Tukar')->assertSee('id="pengaturan-denah"', false)
            ->assertSee('id="settings-toggle"', false)
            ->assertDontSee('Nomor tampil khusus')
            ->assertDontSee('Warna rombongan')
            ->assertDontSee('Tukar / pindah dari kursi');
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

    public function test_pilih_kursi_setelah_deposit_anti_dobel_dan_peringatan_belum_dp(): void
    {
        [$admin, $trip, $zahran, $pesertaB] = $this->scenario();
        // Zahran deposit/DP dulu, baru pilih kursi nomor 5 (+ rombongannya).
        $zahran->payments()->create(['amount' => 500000, 'paid_at' => '2026-12-16', 'method' => 'Transfer']);
        $this->assertSame('Sudah DP', $zahran->fresh()->status());

        // Tombol Pilih Kursi tampil di manifest.
        $this->actingAs($admin)->get(route('trips.show', $trip))
            ->assertOk()->assertSee('Pilih Kursi');

        // Halaman pilih kursi untuk Zahran.
        $this->actingAs($admin)->get(route('participants.seats.pick', $zahran))
            ->assertOk()->assertSee('Pilih Kursi untuk Zahran')->assertSee('Sudah DP');

        // Admin isi denah: Zahran kursi 5, 6, 7 (3 orang).
        $this->actingAs($admin)->post(route('participants.seats.store', $zahran), ['seats' => [5, 6, 7]])
            ->assertRedirect(route('participants.seats.pick', $zahran))
            ->assertSessionHas('success', 'Kursi Zahran tersimpan: nomor 5, 6, 7.');
        $this->assertSame('5, 6, 7', $zahran->fresh()->seatNumbers());
        $map = SeatMap::forTrip($trip);
        $this->assertSame('Zahran', $map->assignmentFor(5)->displayName());
        $this->assertSame('Zahran (2)', $map->assignmentFor(6)->displayName());

        // Nomor kursi tampil di manifest + teks invoice WA.
        $this->actingAs($admin)->get(route('trips.show', $trip))
            ->assertOk()->assertSee('Kursi 5, 6, 7');
        $this->assertStringContainsString('Nomor kursi: 5, 6, 7', $zahran->fresh()->invoiceText());

        // Kursi Zahran tidak bisa dipilih peserta lain (anti dobel).
        $this->actingAs($admin)->post(route('participants.seats.store', $pesertaB), ['seats' => [5]])
            ->assertSessionHasErrors('seats');
        $this->assertSame('', $pesertaB->fresh()->seatNumbers());

        // Melebihi jumlah orang ditolak.
        $this->actingAs($admin)->post(route('participants.seats.store', $zahran), ['seats' => [5, 6, 7, 8]])
            ->assertSessionHasErrors('seats');

        // Ganti kursi: 5,6,7 -> 9 saja, kursi lama lepas.
        $this->actingAs($admin)->post(route('participants.seats.store', $zahran), ['seats' => [9]])
            ->assertSessionHas('success', 'Kursi Zahran tersimpan: nomor 9.');
        $this->assertSame('9', $zahran->fresh()->seatNumbers());
        $this->assertNull(SeatMap::forTrip($trip)->assignmentFor(5)?->displayName());

        // Peserta belum DP: halaman + simpan membawa peringatan deposit dulu.
        $this->actingAs($admin)->get(route('participants.seats.pick', $pesertaB))
            ->assertOk()->assertSee('belum DP');
        $this->actingAs($admin)->post(route('participants.seats.store', $pesertaB), ['seats' => [10, 11]])
            ->assertSessionHas('success', 'Kursi Peserta B tersimpan: nomor 10, 11. Peringatan: Peserta B belum DP — alurnya deposit dulu baru kunci kursi.');

        // API Flutter: pilih kursi + warning + anti dobel 422.
        [, $token] = ApiToken::issue($admin);
        $headers = ['Authorization' => 'Bearer '.$token];
        $this->withHeaders($headers)->postJson('/api/participants/'.$zahran->id.'/seats', ['seat_numbers' => [5]])
            ->assertOk()->assertJsonPath('seat_numbers', '5')
            ->assertJsonPath('data.seat_numbers', '5')
            // Daftar integer nomor asli untuk APK (seat_numbers teks
            // label pernah bikin login operasional APK crash).
            ->assertJsonPath('seat_number_list', [5])
            ->assertJsonPath('data.seat_number_list', [5])
            ->assertJsonPath('warning', null);
        $this->withHeaders($headers)->postJson('/api/participants/'.$pesertaB->id.'/seats', ['seat_numbers' => [5]])
            ->assertStatus(422);
        $this->withHeaders($headers)->postJson('/api/participants/'.$pesertaB->id.'/seats', ['seat_numbers' => [12]])
            ->assertOk()->assertJsonPath('seat_numbers', '12')
            ->assertJsonPath('warning', 'Peserta B belum DP — alurnya deposit dulu baru kunci kursi.');

        // Lepas semua kursi lewat API (array kosong).
        $this->withHeaders($headers)->postJson('/api/participants/'.$zahran->id.'/seats', ['seat_numbers' => []])
            ->assertOk()->assertJsonPath('seat_numbers', '')
            ->assertJsonPath('seat_number_list', [])
            ->assertJsonPath('data.seat_number_list', []);
    }

    public function test_klik_kursi_editor_dan_pilih_kursi_memuat_script_dan_sel_tabel_bisa_diklik(): void
    {
        [$admin, $trip, $zahran] = $this->scenario();
        $map = SeatMap::forTrip($trip);
        $map->assignSeat(1, ['participant_id' => $zahran->id]);

        // Editor: script klik ter-render, sel NO + NAMA tabel punya
        // data-seat yang sama dengan tombol kursi di grid.
        $editor = $this->actingAs($admin)->get(route('seat-maps.show', $trip))
            ->assertOk()
            ->assertSee('const pickMode = false', false)
            ->assertSee("querySelectorAll('button.seat, td.seat-cell')", false)
            ->assertSee('td.seat-cell{cursor:pointer}', false);
        $assertClickableCells = function ($response, int $seat) {
            $dom = new \DOMDocument();
            $dom->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($dom);
            $cells = $xpath->query('//td[contains(concat(" ", normalize-space(@class), " "), " seat-cell ") and @data-seat="'.$seat.'" and @role="button"]');
            $this->assertSame(2, $cells->length);
            $this->assertSame(1, $xpath->query('//td[contains(concat(" ", normalize-space(@class), " "), " no ") and contains(concat(" ", normalize-space(@class), " "), " seat-cell ") and @data-seat="'.$seat.'" and @role="button"]')->length);
        };
        $assertClickableCells($editor, 1);

        // Mode Pilih Kursi: script klik HARUS ikut ter-render (dulu
        // script terjebak di dalam @if editor sehingga klik mati).
        $picker = $this->actingAs($admin)->get(route('participants.seats.pick', $zahran))
            ->assertOk()
            ->assertSee('Pilih Kursi untuk Zahran')
            ->assertSee('const pickMode = true', false)
            ->assertSee('gambarPilihan', false)
            ->assertSee("querySelectorAll('button.seat, td.seat-cell')", false)
            ->assertSee('data-seat="2"', false);
        $assertClickableCells($picker, 2);

        // Publik read-only: tidak ada data-seat / script klik sama sekali.
        $this->get($map->shareUrl())->assertOk()
            ->assertDontSee('data-seat=', false)
            ->assertDontSee('const pickMode', false)
            ->assertDontSee('id="seat-modal"', false)
            ->assertDontSee('id="pengaturan-denah"', false);
    }

    public function test_header_logo_kecil_tanpa_maskot_dan_login_maskot_bergerak(): void
    {
        [$admin, $trip] = $this->scenario();
        $this->actingAs($admin)->get(route('trips.index'))
            ->assertOk()
            ->assertSee('images/logo-barokah.png')
            ->assertSee('header .brand-logo{height:30px', false)
            ->assertDontSee('brand-maskot')
            ->assertDontSee('images/maskot-barokah.png');
        // Logo/maskot asli adalah biner: sumbernya base64 di
        // tool/restore_invoice_images.py (snapshot repo hanya teks),
        // dipulihkan sekali setelah clone dengan
        // `python3 tool/restore_invoice_images.py` (lihat README).
        // Checkout bersih yang belum restore tidak boleh merah,
        // tapi aset WAJIB terdaftar di tool restore itu, dan bila
        // file hasil restore ada, isinya wajib PNG asli non-kosong.
        $toolRestore = file_get_contents(base_path('tool/restore_invoice_images.py'));
        foreach (['public/images/logo-barokah.png', 'public/images/maskot-barokah.png'] as $aset) {
            $this->assertStringContainsString("'".$aset."':", $toolRestore,
                $aset.' harus terdaftar di tool/restore_invoice_images.py');
            $file = public_path(str_replace('public/', '', $aset));
            if (is_file($file)) {
                $this->assertGreaterThan(0, filesize($file), $aset.' hasil restore kosong');
                $this->assertSame("\x89PNG", file_get_contents($file, false, null, 0, 4),
                    $aset.' hasil restore bukan PNG');
            }
        }
        // Tanda tangan pribadi tidak boleh ikut terdaftar di tool
        // restore repo publik.
        $this->assertStringNotContainsString("'resources/private/tanda-tangan-syifa.jpg':", $toolRestore);
        // Login ala onboarding: maskot besar bergerak mengikuti kursor.
        auth()->logout();
        $this->get(route('login'))->assertOk()
            ->assertSee('id="login-maskot"', false)
            ->assertSee('pointermove')
            ->assertSee('Masuk sebagai Admin')
            // Tanpa logo di dekat maskot, tanpa garis border-image di nav,
            // tanpa doodle, tanpa bumi hologram (login ringan RAM 4GB):
            // latar gradasi bersih + maskot mengikuti kursor.
            ->assertDontSee('hero-logo')
            ->assertDontSee('border-image')
            ->assertDontSee('login-doodles')
            ->assertDontSee('hologram-globe')
            ->assertDontSee('bumiPerak')
            ->assertSee('function arahkan', false)
            ->assertSee('eagleJepret', false)
            // Flash kamera singkat (berhasil) + terkunci & sound meme lokal (salah).
            ->assertSee('jepretKamera();', false)
            ->assertSee('window.location.href = tujuanHilang ? dashboardUrl : res.url', false)
            ->assertSee('Terkunci!')
            ->assertSee('bunyiMemeTerkunci', false)
            ->assertSee('AudioContext', false);
    }
}
