<?php

namespace Tests\Feature;

use App\Models\AdminNotification;
use App\Models\ApiToken;
use App\Models\SosAlert;
use App\Models\TourLeaderLocation;
use App\Models\Trip;
use App\Models\TripExpense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Role tour leader + owner (OwnerBarokah pantau semua):
 * laporan pengeluaran mandiri tanpa kategori/penugasan,
 * sharelock ala WhatsApp, SOS, foto bukti opsional.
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

    public function test_sharelock_dan_sos_masuk_notifikasi_tiga_pemantau(): void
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
                'start' => true,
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
        // Zahran (marketing) ikut memantau: SOS sampai ke dia juga.
        $this->assertSame(1, AdminNotification::where('type', 'sos')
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

    public function test_pengeluaran_lama_tanpa_kategori_foto_bukti_opsional(): void
    {
        $leader = User::factory()->tourLeader()->create();
        $trip = $this->trip();
        $trip->tourLeaders()->attach($leader->id);

        $this->actingAs($leader)->post(route('tour-leader.expenses.store', $trip), [
            'description' => 'tol Jagorawi',
            'amount' => 150000,
            'expense_date' => now()->format('Y-m-d'),
            'receipt' => UploadedFile::fake()->image('struk.jpg', 400, 300),
        ])->assertRedirect();
        // Tanpa foto bukti tetap tersimpan (opsional).
        $this->actingAs($leader)->post(route('tour-leader.expenses.store', $trip), [
            'description' => 'parkir bus',
            'amount' => 500000,
            'expense_date' => now()->format('Y-m-d'),
        ])->assertRedirect();

        $this->assertSame(650000, (int) TripExpense::sum('amount'));
        $withReceipt = TripExpense::whereNotNull('receipt_path')->firstOrFail();
        $this->assertNotNull($withReceipt->receiptUrl());
        $withReceipt->deleteReceiptFile();

        // Endpoint lama per trip tetap assignment-bound;
        // alur utama sekarang laporan mandiri (tes terpisah).
        $other = $this->trip('Bukan Trip Saya');
        $this->actingAs($leader)->post(route('tour-leader.expenses.store', $other), [
            'description' => 'tol', 'amount' => 1,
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

        // Akun permanen dibuat admin dari Pantau: username +
        // password awal, tanpa email, wajib ganti login pertama.
        $this->actingAs($owner)->post(route('pantau.accounts.store'), [
            'username' => 'risman', 'use_initial_password' => 1,
        ])->assertRedirect();
        $leader = User::where('username', 'Risman')->firstOrFail();
        $this->assertSame('Risman', $leader->name);
        $this->assertTrue($leader->isTourLeader());
        $this->assertTrue($leader->must_change_password);
        $this->assertNull($leader->displayEmail());

        // Username permanen role-nya terkunci: OwnerBarokah
        // selalu owner walau form mengirim role tour_leader.
        $this->actingAs($owner)->post(route('pantau.accounts.store'), [
            'username' => 'ownerbarokah', 'role' => 'tour_leader',
            'use_initial_password' => 1,
        ])->assertRedirect();
        $rizal = User::where('username', 'OwnerBarokah')->firstOrFail();
        $this->assertSame('Owner Barokah', $rizal->name);
        $this->assertTrue($rizal->isOwner());

        // Akun yang sudah ada tidak ditimpa; owner bebas selain
        // OwnerBarokah ditolak; tidak ada pendaftaran undangan lagi.
        $this->actingAs($owner)->post(route('pantau.accounts.store'), [
            'username' => 'RISMAN',
            'password' => 'password-lain-123',
            'password_confirmation' => 'password-lain-123',
        ])->assertSessionHasErrors('username');
        $this->actingAs($owner)->post(route('pantau.accounts.store'), [
            'name' => 'Owner Lain', 'username' => 'ownerlain',
            'role' => 'owner',
            'password' => 'password-awal-123',
            'password_confirmation' => 'password-awal-123',
        ])->assertStatus(422);
        $this->get('/daftar-tour-leader')->assertNotFound();

        $this->actingAs($owner)->post(route('pantau.assign'), [
            'trip_id' => $trip->id, 'user_id' => $leader->id,
        ])->assertRedirect();
        $this->assertTrue($trip->tourLeaders()->where('users.id', $leader->id)->exists());
    }

    public function test_profil_tour_leader_foto_nama_wa_pengalaman_tanpa_email_di_pantau(): void
    {
        $leader = User::factory()->tourLeader()->create(['name' => 'Kang Profil', 'email' => 'kang-profil@barokah.local']);
        $owner = User::factory()->owner()->create();

        // Tour leader mengisi profilnya sendiri.
        $this->actingAs($leader)->get(route('tour-leader.profile'))->assertOk();
        $this->actingAs($leader)->post(route('tour-leader.profile.update'), [
            'name' => 'Kang Profil Baru',
            'whatsapp' => '+62 812-3456-7890',
            'experience' => '5 tahun Pangalengan dan Lembang',
            'photo' => UploadedFile::fake()->image('foto.jpg', 300, 300),
        ])->assertRedirect();
        $leader->refresh();
        $this->assertSame('Kang Profil Baru', $leader->name);
        $this->assertSame('081234567890', $leader->whatsapp);
        $this->assertNull($leader->displayEmail());
        $this->assertSame('5 tahun Pangalengan dan Lembang', $leader->experience);
        $this->assertNotNull($leader->profilePhotoUrl());
        $photoPath = $leader->photo_path;

        // Tampil lengkap di Pantau Pak Rizal.
        $this->actingAs($owner)->get(route('pantau.index'))->assertOk()
            ->assertSee('Profil Tour Leader')
            ->assertSee('Kang Profil Baru')
            ->assertSee('081234567890')
            ->assertSee('5 tahun Pangalengan dan Lembang');

        // Pak Rizal bisa mengubah profil dari Pantau.
        $this->actingAs($owner)->post(route('pantau.profile.update', $leader), [
            'name' => 'Kang Profil Baru',
            'whatsapp' => '081298765432',
            'experience' => '6 tahun, spesialis rafting',
        ])->assertRedirect();
        $this->assertSame('081298765432', $leader->fresh()->whatsapp);

        // WA tidak valid ditolak; profil tanpa email.
        $this->actingAs($leader)->post(route('tour-leader.profile.update'), [
            'name' => 'X', 'whatsapp' => '123',
        ])->assertSessionHasErrors(['whatsapp']);

        @unlink(public_path($photoPath));
    }

    public function test_peta_2d_pantau_posisi_owner_dan_tour_leader(): void
    {
        $leader = User::factory()->tourLeader()->create(['name' => 'Kang Peta']);
        $owner = User::factory()->owner()->create(['name' => 'Pak Rizal']);
        $trip = $this->trip();
        $trip->tourLeaders()->attach($leader->id);

        // Pak Rizal sharelock sendiri (tanpa trip).
        $this->actingAs($owner)->postJson(route('pantau.location'), [
            'latitude' => -6.9, 'longitude' => 106.9,
            'start' => true,
        ])->assertOk();
        $this->actingAs($leader)->postJson(route('tour-leader.location', $trip), [
            'latitude' => -7.1, 'longitude' => 107.6,
            'start' => true,
        ])->assertOk();

        // Peta Pantau 2D ringan mirip Google Maps: bilah cari,
        // chip filter, kontrol kanan, bottom-sheet daftar.
        $this->actingAs($owner)->get(route('pantau.index'))->assertOk()
            ->assertSee('Pantau Tour Leader')
            ->assertSee('pantau-map', false)
            ->assertSee('maplibre-gl', false)
            ->assertSee('Cari orang')
            ->assertSee('Satelit')
            ->assertDontSee('Satelit 3D')
            ->assertDontSee('terrain', false)
            ->assertSee('id="pantau-map-zoom-in"', false)
            ->assertSee('aria-label="Peta 2D sharelock semua orang"', false)
            ->assertDontSee('google.com/maps?saddr', false)
            ->assertDontSee('<iframe', false);

        // Berhenti berbagi menyembunyikan posisi Pak Rizal.
        $this->actingAs($owner)->postJson(route('pantau.location.stop'))->assertOk();
        $this->assertFalse(TourLeaderLocation::where('user_id', $owner->id)
            ->whereNull('trip_id')->firstOrFail()->sharing);
        // Tour leader tidak bisa sharelock sebagai pemantau.
        $this->actingAs($leader)->postJson(route('pantau.location'), [
            'latitude' => -7, 'longitude' => 107,
        ])->assertForbidden();
    }

    public function test_owner_dan_operasional_sama_sama_lihat_lokasi_tour_leader(): void
    {
        // Pak Rizal punya role sendiri (owner); Teh Syifa
        // (operasional) juga bisa melihat di mana tour leader.
        $leader = User::factory()->tourLeader()->create(['name' => 'Asep']);
        $owner = User::factory()->owner()->create(['name' => 'Pak Rizal']);
        $ops = User::factory()->operasional()->create(['name' => 'Teh Syifa']);
        $marketing = User::factory()->marketing()->create();
        $trip = $this->trip('Trip Pantau Bersama');
        $trip->tourLeaders()->attach($leader->id);

        $this->actingAs($leader)->postJson(route('tour-leader.location', $trip), [
            'latitude' => -7.1, 'longitude' => 107.6,
            'start' => true,
        ])->assertOk();
        // Kedua pemantau ikut berbagi posisi.
        $this->actingAs($owner)->postJson(route('pantau.location'), [
            'latitude' => -6.9, 'longitude' => 106.9,
            'start' => true,
        ])->assertOk();
        $this->actingAs($ops)->postJson(route('pantau.location'), [
            'latitude' => -6.95, 'longitude' => 106.95,
            'start' => true,
        ])->assertOk();

        foreach ([$owner, $ops] as $monitor) {
            $this->actingAs($monitor)->get(route('pantau.index'))->assertOk()
                ->assertSee('Pantau Tour Leader')
                ->assertSee('Asep')
                ->assertSee('Pak Rizal')
                ->assertSee('Teh Syifa')
                ->assertSee('role', false)
                ->assertSee('World_Imagery', false);
            // Data live polling: TL + kedua pemantau terbedakan.
            $this->actingAs($monitor)->getJson(route('pantau.data'))->assertOk()
                ->assertJsonFragment([
                    'name' => 'Asep', 'is_tour_leader' => true,
                    'is_monitor' => false,
                ])
                ->assertJsonFragment([
                    'name' => 'Pak Rizal', 'role' => 'Owner', 'is_monitor' => true,
                    'is_tour_leader' => false,
                ])
                ->assertJsonFragment([
                    'name' => 'Teh Syifa', 'role' => 'Admin', 'is_monitor' => true,
                    'is_tour_leader' => false,
                ]);
        }

        // Zahran (marketing) ikut memantau lokasi yang sama,
        // tapi hanya melihat: mengelola lapangan ditolak.
        $this->actingAs($marketing)->get(route('pantau.index'))->assertOk()
            ->assertSee('Asep')->assertSee('World_Imagery', false);
        $this->actingAs($marketing)->getJson(route('pantau.data'))->assertOk()
            ->assertJsonFragment(['name' => 'Asep', 'is_tour_leader' => true]);
        $this->actingAs($marketing)->post(route('pantau.assign'), [
            'trip_id' => $trip->id, 'user_id' => $leader->id,
        ])->assertForbidden();
        $this->actingAs($marketing)->post(route('pantau.accounts.reset-password', $leader), [
            'password' => 'password-awal-123',
            'password_confirmation' => 'password-awal-123',
        ])->assertForbidden();
        $this->actingAs($marketing)->post(route('pantau.accounts.store'), [
            'name' => 'X', 'username' => 'xowner', 'role' => 'owner',
            'password' => 'password-uji-123',
            'password_confirmation' => 'password-uji-123',
        ])->assertForbidden();
    }

    public function test_sharelock_ala_whatsapp_durasi_expiry_dan_perpanjang(): void
    {
        $leader = User::factory()->tourLeader()->create(['name' => 'Asep']);
        $owner = User::factory()->owner()->create();

        // Pilih 15 menit ala WhatsApp, tanpa penugasan trip.
        $this->actingAs($leader)->postJson(route('tour-leader.location.own'), [
            'latitude' => -7.1, 'longitude' => 107.6, 'start' => true,
            'duration_minutes' => 15,
        ])->assertOk()->assertJsonPath('duration_minutes', 15);
        $loc = TourLeaderLocation::firstOrFail();
        $this->assertEqualsWithDelta(
            now()->addMinutes(15)->timestamp,
            $loc->sharing_until->timestamp, 120);
        // Notifikasi mulai berbagi sekali ke pemantau.
        $this->assertSame(1, AdminNotification::where(
            'type', 'sharelock_started')
            ->where('user_id', $owner->id)->count());

        // Ping berkala TIDAK memperpanjang expiry.
        $this->travel(10)->minutes();
        $this->actingAs($leader)->postJson(route('tour-leader.location.own'), [
            'latitude' => -7.2, 'longitude' => 107.7,
        ])->assertOk();
        $this->assertEqualsWithDelta(
            now()->addMinutes(5)->timestamp,
            $loc->fresh()->sharing_until->timestamp, 120);
        $this->assertSame(1, AdminNotification::where(
            'type', 'sharelock_started')
            ->where('user_id', $owner->id)->count());

        // Perpanjang tambah 1 jam dari sisa, tanpa notif baru.
        $this->actingAs($leader)->postJson(
            route('tour-leader.location.own.extend'),
            ['duration_minutes' => 60, 'extend_mode' => 'add']
        )->assertOk();
        $this->assertEqualsWithDelta(
            now()->addMinutes(65)->timestamp,
            $loc->fresh()->sharing_until->timestamp, 120);
        $this->assertSame(1, AdminNotification::where(
            'type', 'sharelock_started')
            ->where('user_id', $owner->id)->count());

        // Ubah durasi set 8 jam dari sekarang.
        $this->actingAs($leader)->postJson(
            route('tour-leader.location.own.extend'),
            ['duration_minutes' => 480, 'extend_mode' => 'set']
        )->assertOk();
        $this->assertEqualsWithDelta(
            now()->addHours(8)->timestamp,
            $loc->fresh()->sharing_until->timestamp, 120);

        // Durasi ngawur ditolak.
        $this->actingAs($leader)->postJson(
            route('tour-leader.location.own.extend'),
            ['duration_minutes' => 30, 'extend_mode' => 'set']
        )->assertStatus(422);

        // Lewat expiry: ping ditolak, status mati otomatis.
        $this->travel(9)->hours();
        $this->actingAs($leader)->postJson(route('tour-leader.location.own'), [
            'latitude' => -7.3, 'longitude' => 107.8,
        ])->assertStatus(422)->assertJsonPath('expired', true);
        $this->assertFalse($loc->fresh()->isSharingActive());

        // Sampai saya matikan = maksimal 3 hari; berhenti
        // berbagi menyembunyikan koordinat.
        $this->actingAs($leader)->postJson(route('tour-leader.location.own'), [
            'latitude' => -7.4, 'longitude' => 107.9, 'start' => true,
            'duration_minutes' => 4320,
        ])->assertOk();
        $this->assertEqualsWithDelta(
            now()->addHours(72)->timestamp,
            $loc->fresh()->sharing_until->timestamp, 120);
        $this->actingAs($leader)
            ->postJson(route('tour-leader.location.own.stop'))->assertOk();
        $this->assertSame(0, TourLeaderLocation::where('user_id', $leader->id)
            ->where('sharing', true)->count());
    }

    public function test_akun_permanen_wajib_ganti_password_login_pertama(): void
    {
        $ops = User::factory()->operasional()->create();
        foreach (['OwnerBarokah', 'Risman', 'Asep', 'Sahrul'] as $username) {
            $this->actingAs($ops)->post(route('pantau.accounts.store'), [
                'username' => $username, 'use_initial_password' => 1,
            ])->assertRedirect();
        }
        $this->assertTrue(User::where('username', 'OwnerBarokah')
            ->firstOrFail()->isOwner());
        foreach (['Risman', 'Asep', 'Sahrul'] as $username) {
            $user = User::where('username', $username)->firstOrFail();
            $this->assertTrue($user->isTourLeader());
            $this->assertTrue($user->must_change_password);
            $this->assertNull($user->displayEmail());
        }

        // Login pertama diarahkan ganti password dan halaman
        // lain tertutup sampai password diganti.
        auth()->logout();
        // Login case-insensitive dengan password awal resmi.
        $this->post(route('login'), [
            'username' => 'ASEP',
            'password' => User::allowedInitialPassword('Asep'),
        ])->assertRedirect(route('password.edit'));
        $this->get(route('tour-leader.index'))
            ->assertRedirect(route('password.edit'));
        $this->put(route('password.update'), [
            'current_password' => User::allowedInitialPassword('Asep'),
            'password' => 'password-baru-asep-1',
            'password_confirmation' => 'password-baru-asep-1',
        ])->assertRedirect(route('password.edit'));
        $this->assertFalse(User::where('username', 'Asep')
            ->firstOrFail()->must_change_password);
        $this->get(route('tour-leader.index'))->assertOk()
            ->assertSee('Bagikan Lokasi Langsung')
            ->assertSee('Buat Laporan');

        // Reset password awal oleh admin: wajib ganti lagi,
        // password lama tidak berlaku.
        $asep = User::where('username', 'Asep')->firstOrFail();
        $this->actingAs($ops)->post(route('pantau.accounts.reset-password', $asep), [
            'password' => 'password-reset-123',
            'password_confirmation' => 'password-reset-123',
        ])->assertRedirect();
        $this->assertTrue($asep->fresh()->must_change_password);
        auth()->logout();
        $this->post(route('login'), [
            'username' => 'asep', 'password' => 'password-baru-asep-1',
        ])->assertSessionHasErrors('username');
        $this->post(route('login'), [
            'username' => 'asep', 'password' => 'password-reset-123',
        ])->assertRedirect(route('password.edit'));
    }

    public function test_semua_akun_login_lihat_peta_sharelock_koordinat_nyala_basi_saja(): void
    {
        $leader = User::factory()->tourLeader()->create(['name' => 'Risman']);
        $other = User::factory()->tourLeader()->create(['name' => 'Sahrul']);
        $stale = User::factory()->tourLeader()->create(['name' => 'Asep']);
        $owner = User::factory()->owner()->create(['name' => 'Rizal']);
        $ops = User::factory()->operasional()->create();
        $marketing = User::factory()->marketing()->create();
        $trip = $this->trip('Trip Status');
        $trip->tourLeaders()->attach($leader->id);
        $this->actingAs($leader)->postJson(route('tour-leader.location', $trip), [
            'latitude' => -7.1234567, 'longitude' => 107.654321,
            'accuracy' => 12, 'heading' => 90, 'speed' => 8.5,
            'client_timestamp' => now()->getTimestampMs(),
            'start' => true,
        ])->assertOk();
        // Asep berbagi tapi basi (>5 menit tanpa kabar): pinnya
        // tetap tampil di peta dengan koordinat.
        TourLeaderLocation::create([
            'user_id' => $stale->id, 'trip_id' => $trip->id,
            'latitude' => -6.9876543, 'longitude' => 106.876543,
            'accuracy' => 800,
            'sharing' => true,
            'sharing_until' => now()->addDays(2),
            'recorded_at' => now()->subMinutes(30),
        ]);
        SosAlert::create([
            'user_id' => $other->id, 'trip_id' => $trip->id,
            'status' => 'aktif', 'message' => 'butuh bantuan',
        ]);

        // Tamu tidak bisa; semua role login bisa, termasuk TL lain.
        auth()->logout();
        $this->get(route('sharelock.index'))->assertRedirect(route('login'));
        $this->getJson(route('sharelock.data'))->assertUnauthorized();
        foreach ([$leader, $other, $stale, $owner, $ops, $marketing] as $viewer) {
            $this->actingAs($viewer)->get(route('sharelock.index'))->assertOk()
                ->assertSee('Siapa yang Berbagi Lokasi?')
                ->assertSee('sharelock-map', false)
                ->assertSee('maplibre-gl', false)
                ->assertSee('tile.openstreetmap.org', false)
                ->assertSee('Cari orang')
                ->assertDontSee('Satelit 3D')
                ->assertSee('GPS tidak akurat')
                ->assertSee('Risman')->assertSee('Berbagi lokasi langsung')
                ->assertSee('Asep')->assertSee('Basi')
                ->assertSee('Sahrul')->assertSee('Tidak berbagi')
                ->assertSee('SOS');
            $this->actingAs($viewer)->getJson(route('sharelock.data'))->assertOk()
                // Yang nyala dan basi: koordinat ikut untuk pin peta.
                ->assertJsonFragment([
                    'name' => 'Risman', 'state' => 'nyala',
                    'lat' => -7.1234567, 'lng' => 107.654321,
                    'accuracy' => 12, 'heading' => 90,
                    'speed' => 8.5, 'inaccurate' => false,
                ])
                // Basi + akurasi >500 m: ditandai tidak akurat.
                ->assertJsonFragment([
                    'name' => 'Asep', 'state' => 'basi',
                    'lat' => -6.9876543, 'lng' => 106.876543,
                    'accuracy' => 800, 'inaccurate' => true,
                ])
                // Yang mati: koordinat + akurasi + foto null.
                ->assertJsonFragment([
                    'name' => 'Sahrul', 'state' => 'mati', 'sos' => true,
                    'lat' => null, 'lng' => null, 'accuracy' => null,
                    'heading' => null, 'speed' => null, 'photo' => null,
                ]);
        }

        // TL tetap tidak bisa membuka Pantau (kelola lapangan) dan
        // halaman operasional.
        $this->actingAs($other)->get(route('pantau.index'))
            ->assertRedirect(route('tour-leader.index'));
        $this->actingAs($other)->get(route('dashboard'))
            ->assertRedirect(route('tour-leader.index'));
    }

    public function test_label_admin_bukan_operasional_di_semua_ui(): void
    {
        $ops = User::factory()->operasional()
            ->create(['name' => 'Teh Syifa', 'username' => 'adminsyifa']);
        // Role internal tetap operasional, label tampil Admin.
        $this->assertSame('operasional', $ops->normalizedRole());
        $this->assertSame('Admin', $ops->roleLabel());

        $this->actingAs($ops)->get(route('dashboard'))->assertOk()
            ->assertSee('Ringkasan Admin keseluruhan')
            ->assertDontSee('Operasional');
        foreach (['keuangan.index', 'packages.index', 'guidebooks.index'] as $route) {
            $this->actingAs($ops)->get(route($route))->assertOk()
                ->assertSee('<span class="eyebrow">Admin</span>', false)
                ->assertDontSee('<span class="eyebrow">Operasional</span>', false);
        }
        $this->actingAs($ops)->get(route('pantau.index'))->assertOk()
            ->assertSee('Teh Syifa (Admin)')
            ->assertDontSee('(Operasional)');
        $this->actingAs($ops)->getJson(route('sharelock.data'))->assertOk()
            ->assertJsonFragment(['name' => 'Teh Syifa', 'role' => 'Admin']);
    }

    public function test_akurasi_heading_speed_tersimpan_dan_tervalidasi(): void
    {
        $leader = User::factory()->tourLeader()->create();
        $clientMs = now()->subSeconds(5)->getTimestampMs();

        $this->actingAs($leader)->postJson(route('tour-leader.location.own'), [
            'latitude' => -6.92, 'longitude' => 106.93,
            'accuracy' => 9.5, 'heading' => 123.4, 'speed' => 11.1,
            'client_timestamp' => $clientMs, 'start' => true,
        ])->assertOk()->assertJsonPath('inaccurate', false);
        $loc = TourLeaderLocation::where('user_id', $leader->id)->firstOrFail();
        $this->assertEqualsWithDelta(9.5, $loc->accuracy, 0.001);
        $this->assertEqualsWithDelta(123.4, $loc->heading, 0.001);
        $this->assertEqualsWithDelta(11.1, $loc->speed, 0.001);
        $this->assertEqualsWithDelta(
            $clientMs, $loc->client_recorded_at->getTimestampMs(), 1000);

        // Di luar rentang: 422 dan posisi lama tidak tertimpa.
        foreach ([
            ['accuracy' => 10001], ['accuracy' => -1],
            ['heading' => 361], ['heading' => -5],
            ['speed' => 201], ['speed' => -1],
            ['client_timestamp' => 'bukan-angka'],
        ] as $bad) {
            $this->actingAs($leader)->postJson(route('tour-leader.location.own'),
                $bad + ['latitude' => -6.92, 'longitude' => 106.93])
                ->assertUnprocessable();
        }
        $this->assertEqualsWithDelta(9.5, $loc->fresh()->accuracy, 0.001);

        // Timestamp jauh di masa depan tidak memperbarui fix sebelumnya.
        $this->actingAs($leader)->postJson(route('tour-leader.location.own'), [
            'latitude' => -6.92, 'longitude' => 106.93, 'accuracy' => 15,
            'client_timestamp' => now()->addDays(2)->getTimestampMs(),
        ])->assertOk()->assertJsonPath('position_accepted', false);
        $this->assertEqualsWithDelta($clientMs, $loc->fresh()->client_recorded_at->getTimestampMs(), 1000);

        // Akurasi >500 m: tetap disimpan, state basi/tidak
        // akurat (pin kuning), bukan tampil seolah persis.
        $this->actingAs($leader)->postJson(route('tour-leader.location.own'), [
            'latitude' => -6.92, 'longitude' => 106.93, 'accuracy' => 750,
        ])->assertOk()->assertJsonPath('inaccurate', true);
        $this->actingAs($leader)->getJson(route('sharelock.data'))->assertOk()
            ->assertJsonFragment([
                'user_id' => $leader->id, 'state' => 'basi',
                'accuracy' => 750.0, 'inaccurate' => true,
            ]);
    }

    public function test_api_sharelock_menerima_timestamp_apk_lama_tanpa_melemahkan_validasi(): void
    {
        $leader = User::factory()->tourLeader()->create();
        [, $token] = ApiToken::issue($leader);
        $headers = ['Authorization' => 'Bearer '.$token];
        $client = now()->subSeconds(5)->utc();

        // Flutter versi APK lama: ISO UTC, hingga presisi mikrodetik.
        foreach (['Y-m-d\\TH:i:s.v\\Z', 'Y-m-d\\TH:i:s.u\\Z'] as $format) {
            $this->postJson('/api/sharelock/location', [
                'latitude' => -6.92, 'longitude' => 106.93,
                'accuracy' => 17, 'client_timestamp' => $client->format($format),
                'start' => true, 'duration_minutes' => 15,
            ], $headers)->assertOk()->assertJsonPath('ok', true);
            $loc = TourLeaderLocation::where('user_id', $leader->id)->firstOrFail();
            $this->assertEqualsWithDelta(
                $client->getTimestampMs(), $loc->client_recorded_at->getTimestampMs(), 1000);
        }
        $this->getJson('/api/sharelock/status', $headers)->assertOk()
            ->assertJsonFragment(['user_id' => $leader->id, 'state' => 'nyala', 'accuracy' => 17.0]);

        foreach ([
            'bukan-angka', '2027-02-30T00:00:00.000Z', '2027-01-01T25:00:00.000Z',
            '2027-01-01T00:00:00.000+07:00', '2101-01-01T00:00:00.000Z',
        ] as $bad) {
            $this->postJson('/api/sharelock/location', [
                'latitude' => 0, 'longitude' => 0,
                'client_timestamp' => $bad,
            ], $headers)->assertUnprocessable()->assertJsonValidationErrors('client_timestamp');
        }
        $this->assertEqualsWithDelta(-6.92, $loc->fresh()->latitude, 0.000001);

        // ISO UTC valid namun terlalu jauh di masa depan tidak
        // menggantikan posisi yang dipercaya.
        $this->postJson('/api/sharelock/location', [
            'latitude' => -6.92, 'longitude' => 106.93,
            'client_timestamp' => now()->addDays(2)->utc()->format('Y-m-d\\TH:i:s.v\\Z'),
        ], $headers)->assertOk()->assertJsonPath('position_accepted', false);
        $this->assertEqualsWithDelta($client->getTimestampMs(), $loc->fresh()->client_recorded_at->getTimestampMs(), 1000);

        // Klien baru dan web mengirim angka epoch milidetik.
        $this->postJson('/api/sharelock/location', [
            'latitude' => -6.92, 'longitude' => 106.93,
            'client_timestamp' => $client->getTimestampMs(),
        ], $headers)->assertOk();
        $this->assertNotNull($loc->fresh()->client_recorded_at);
    }

    public function test_api_sharelock_semua_role_valid_tamu_ditolak(): void
    {
        $users = [
            User::factory()->tourLeader()->create(['name' => 'TL Api']),
            User::factory()->owner()->create(['name' => 'Owner Api']),
            User::factory()->operasional()->create(['name' => 'Teh Syifa']),
            User::factory()->marketing()->create(['name' => 'Marketing Api']),
        ];

        // Tamu tanpa token: 401 di semua endpoint.
        $this->getJson('/api/sharelock/status')->assertUnauthorized();
        $this->postJson('/api/sharelock/location', [
            'latitude' => -6.9, 'longitude' => 106.9, 'start' => true,
        ])->assertUnauthorized();
        $this->postJson('/api/sharelock/stop')->assertUnauthorized();

        foreach ($users as $user) {
            [, $token] = ApiToken::issue($user);
            $headers = ['Authorization' => 'Bearer '.$token];
            // Kirim posisi sendiri (TL + pemantau sama-sama bisa).
            $this->postJson('/api/sharelock/location', [
                'latitude' => -6.92, 'longitude' => 106.93,
                'accuracy' => 10, 'heading' => 45, 'speed' => 5,
                'client_timestamp' => now()->getTimestampMs(),
                'start' => true,
            ], $headers)->assertOk()->assertJsonPath('ok', true);
            $this->getJson('/api/sharelock/status', $headers)->assertOk()
                ->assertJsonFragment([
                    'user_id' => $user->id, 'state' => 'nyala',
                    'accuracy' => 10.0,
                ]);
            // Matikan: status mati, koordinat + akurasi null.
            $this->postJson('/api/sharelock/stop', [], $headers)
                ->assertOk()->assertJsonPath('ok', true);
            $this->getJson('/api/sharelock/status', $headers)->assertOk()
                ->assertJsonFragment([
                    'user_id' => $user->id, 'state' => 'mati',
                    'lat' => null, 'lng' => null, 'accuracy' => null,
                    'photo' => null,
                ]);
        }
        // Label Admin ikut di payload API.
        [, $tokenOps] = ApiToken::issue($users[2]);
        $this->getJson('/api/sharelock/status',
            ['Authorization' => 'Bearer '.$tokenOps])->assertOk()
            ->assertJsonFragment(['name' => 'Teh Syifa', 'role' => 'Admin']);
    }

    public function test_sos_darurat_api_web_semua_role_ack_dan_cancel(): void
    {
        $leader = User::factory()->tourLeader()->create(['name' => 'Asep SOS']);
        $otherLeader = User::factory()->tourLeader()->create(['name' => 'TL Lain']);
        $owner = User::factory()->owner()->create(['name' => 'Pak Rizal']);
        $ops = User::factory()->operasional()->create(['name' => 'Teh Syifa']);
        $marketing = User::factory()->marketing()->create(['name' => 'Zahran']);
        $tokens = [];
        foreach ([$leader, $otherLeader, $owner, $ops, $marketing] as $user) {
            [, $tokens[$user->id]] = ApiToken::issue($user);
        }
        $auth = fn (User $user) => ['Authorization' => 'Bearer '.$tokens[$user->id]];

        // Tamu ditolak di semua endpoint SOS API + web.
        $this->getJson('/api/sos/active')->assertUnauthorized();
        $this->postJson('/api/sos', ['message' => 'tolong'])->assertUnauthorized();
        $this->postJson('/api/sos/1/ack')->assertUnauthorized();
        $this->postJson('/api/sos/1/cancel')->assertUnauthorized();
        $this->get(route('sharelock.index'))->assertRedirect(route('login'));

        // TL kirim SOS global + akurasi; kirim lagi memperbarui
        // SOS yang sama (anti duplikat), bukan baris baru.
        $this->postJson('/api/sos', [
            'latitude' => -7.1, 'longitude' => 107.6, 'accuracy' => 14,
            'message' => 'bus mogok',
        ], $auth($leader))->assertCreated()
            ->assertJsonPath('created', true)
            ->assertJsonPath('sos.status', 'aktif')
            ->assertJsonPath('sos.accuracy', fn ($value) => is_numeric($value) && (float) $value === 14.0);
        $sos = SosAlert::firstOrFail();
        $this->postJson('/api/sos', [
            'latitude' => -7.11, 'longitude' => 107.61, 'accuracy' => 9,
            'message' => 'bus mogok, butuh derek',
        ], $auth($leader))->assertOk()->assertJsonPath('created', false);
        $this->assertSame(1, SosAlert::count());
        $this->assertSame('bus mogok, butuh derek', $sos->fresh()->message);
        $this->assertEqualsWithDelta(9, $sos->fresh()->accuracy, 0.001);

        // Semua role login melihat SOS aktif via API + web data
        // + banner darurat yang tidak bisa ditutup.
        foreach ([$leader, $otherLeader, $owner, $ops, $marketing] as $viewer) {
            $this->getJson('/api/sos/active', $auth($viewer))->assertOk()
                ->assertJsonFragment([
                    'id' => $sos->id, 'name' => 'Asep SOS',
                    'role' => 'Tour Leader', 'status' => 'aktif',
                    'accuracy' => 9,
                ]);
            $this->actingAs($viewer)->getJson(route('sharelock.data'))
                ->assertOk()->assertJsonFragment([
                    'id' => $sos->id, 'name' => 'Asep SOS',
                    'status' => 'aktif',
                ]);
            $this->actingAs($viewer)->get(route('sharelock.index'))->assertOk()
                ->assertSee('sos-banner', false)
                ->assertSee('SOS AKTIF')
                ->assertSee('Asep SOS')
                ->assertSee('Aktifkan bunyi SOS')
                ->assertSee('tidak bisa ditutup');
        }
        // Tombol Tangani hanya owner/Admin di banner web.
        $this->actingAs($owner)->get(route('sharelock.index'))
            ->assertSee('var ackTemplate = '.json_encode(route('pantau.sos.ack', '__ID__')).';', false);
        $this->actingAs($marketing)->get(route('sharelock.index'))
            ->assertSee('var ackTemplate = null;', false);

        // Ack hanya owner + Admin; marketing/TL (termasuk
        // pengirim) 403.
        $this->postJson("/api/sos/{$sos->id}/ack", [], $auth($marketing))
            ->assertForbidden();
        $this->postJson("/api/sos/{$sos->id}/ack", [], $auth($otherLeader))
            ->assertForbidden();
        $this->postJson("/api/sos/{$sos->id}/ack", [], $auth($leader))
            ->assertForbidden();
        $this->assertSame('aktif', $sos->fresh()->status);
        $this->postJson("/api/sos/{$sos->id}/ack", [], $auth($owner))
            ->assertOk()->assertJsonPath('sos.status', 'ditangani');
        $this->assertSame($owner->id, $sos->fresh()->acknowledged_by);

        // Pengirim kirim lagi sesudah ditangani: menyala ulang
        // aktif pada baris yang sama.
        $this->postJson('/api/sos', ['message' => 'masih darurat'],
            $auth($leader))->assertOk()
            ->assertJsonPath('sos.status', 'aktif');
        $this->assertSame(1, SosAlert::count());
        $this->assertNull($sos->fresh()->acknowledged_by);

        // Cancel: TL lain/marketing tidak bisa membatalkan SOS
        // orang; pengirim bisa membatalkan SOS-nya sendiri.
        $this->postJson("/api/sos/{$sos->id}/cancel", [], $auth($otherLeader))
            ->assertForbidden();
        $this->postJson("/api/sos/{$sos->id}/cancel", [], $auth($marketing))
            ->assertForbidden();
        $this->assertSame('aktif', $sos->fresh()->status);
        $this->postJson("/api/sos/{$sos->id}/cancel", [], $auth($leader))
            ->assertOk()->assertJsonPath('sos.status', 'selesai');
        $this->getJson('/api/sos/active', $auth($owner))->assertOk()
            ->assertJsonCount(0, 'sos');

        // Admin juga boleh menyelesaikan SOS orang lain, dan
        // SOS web per trip tetap jalan + anti duplikat.
        $trip = $this->trip('Trip SOS Web');
        $trip->tourLeaders()->attach($leader->id);
        $this->actingAs($leader)->postJson(route('tour-leader.sos', $trip), [
            'latitude' => -7.2, 'longitude' => 107.7, 'accuracy' => 20,
            'message' => 'peserta sakit',
        ])->assertOk();
        $this->actingAs($leader)->postJson(route('tour-leader.sos', $trip), [
            'latitude' => -7.21, 'longitude' => 107.71, 'accuracy' => 18,
        ])->assertOk();
        $webSos = SosAlert::where('status', 'aktif')->firstOrFail();
        $this->assertSame($trip->id, $webSos->trip_id);
        $this->assertEqualsWithDelta(18, $webSos->accuracy, 0.001);
        $this->postJson("/api/sos/{$webSos->id}/cancel", [], $auth($ops))
            ->assertOk()->assertJsonPath('sos.status', 'selesai');
    }

    public function test_mode_hemat_baterai_client_mode_dan_ambang_basi(): void
    {
        $leader = User::factory()->tourLeader()->create(['name' => 'Hemat']);
        $viewer = User::factory()->owner()->create();

        // Heartbeat hemat 90 detik lalu: tetap nyala (ambang
        // basi 5 menit), mode tampil di status JSON.
        $this->actingAs($leader)->postJson(route('tour-leader.location.own'), [
            'latitude' => -6.92, 'longitude' => 106.93, 'accuracy' => 12,
            'client_mode' => 'hemat', 'start' => true,
        ])->assertOk()->assertJsonPath('client_mode', 'hemat')
            ->assertJsonPath('sos_active', false);
        TourLeaderLocation::where('user_id', $leader->id)
            ->update(['recorded_at' => now()->subSeconds(90)]);
        $this->actingAs($viewer)->getJson(route('sharelock.data'))->assertOk()
            ->assertJsonFragment([
                'user_id' => $leader->id, 'state' => 'nyala',
                'client_mode' => 'hemat',
            ]);
        $this->actingAs($viewer)->get(route('sharelock.index'))->assertOk()
            ->assertSee('Hemat baterai, diam');

        // >5 menit tanpa kabar: basi.
        TourLeaderLocation::where('user_id', $leader->id)
            ->update(['recorded_at' => now()->subMinutes(6)]);
        $this->actingAs($viewer)->getJson(route('sharelock.data'))->assertOk()
            ->assertJsonFragment([
                'user_id' => $leader->id, 'state' => 'basi',
                'client_mode' => 'hemat',
            ]);

        // client_mode ngawur ditolak; mode live tersimpan dan
        // sos_active memberi tahu klien mengabaikan hemat.
        $this->actingAs($leader)->postJson(route('tour-leader.location.own'), [
            'latitude' => -6.92, 'longitude' => 106.93,
            'client_mode' => 'turbo',
        ])->assertUnprocessable();
        SosAlert::create([
            'user_id' => $leader->id, 'status' => 'aktif',
            'message' => 'darurat',
        ]);
        $this->actingAs($leader)->postJson(route('tour-leader.location.own'), [
            'latitude' => -6.92, 'longitude' => 106.93,
            'client_mode' => 'live',
        ])->assertOk()->assertJsonPath('client_mode', 'live')
            ->assertJsonPath('sos_active', true);

        // Mati: client_mode null di payload.
        $this->actingAs($leader)
            ->postJson(route('tour-leader.location.own.stop'))->assertOk();
        $this->actingAs($viewer)->getJson(route('sharelock.data'))->assertOk()
            ->assertJsonFragment([
                'user_id' => $leader->id, 'state' => 'mati',
                'client_mode' => null,
            ]);
    }
}
