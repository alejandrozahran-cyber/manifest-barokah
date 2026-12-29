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

        // Akun permanen dibuat admin dari Pantau: username +
        // password awal, tanpa email, wajib ganti login pertama.
        $this->actingAs($owner)->post(route('pantau.accounts.store'), [
            'username' => 'risman',
            'password' => 'password-awal-123',
            'password_confirmation' => 'password-awal-123',
        ])->assertRedirect();
        $leader = User::where('username', 'risman')->firstOrFail();
        $this->assertSame('Risman', $leader->name);
        $this->assertTrue($leader->isTourLeader());
        $this->assertTrue($leader->must_change_password);
        $this->assertNull($leader->displayEmail());

        // Username permanen role-nya terkunci: pakrizal selalu
        // owner walau form mengirim role tour_leader.
        $this->actingAs($owner)->post(route('pantau.accounts.store'), [
            'username' => 'pakrizal', 'role' => 'tour_leader',
            'password' => 'password-awal-123',
            'password_confirmation' => 'password-awal-123',
        ])->assertRedirect();
        $rizal = User::where('username', 'pakrizal')->firstOrFail();
        $this->assertSame('Rizal', $rizal->name);
        $this->assertTrue($rizal->isOwner());

        // Akun yang sudah ada tidak ditimpa; owner bebas selain
        // pakrizal ditolak; tidak ada pendaftaran undangan lagi.
        $this->actingAs($owner)->post(route('pantau.accounts.store'), [
            'username' => 'risman',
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
        $leader = User::factory()->tourLeader()->create(['name' => 'Kang Profil']);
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

    public function test_peta_pantau_posisi_pak_rizal_dan_tour_leader(): void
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

        // Peta Pantau menampilkan rute posisi Pak Rizal -> TL.
        $this->actingAs($owner)->get(route('pantau.index'))->assertOk()
            ->assertSee('Peta Sharelock Tour Leader')
            ->assertSee('saddr=-6.9', false)
            ->assertSee('daddr=-7.1', false);

        // Berhenti berbagi menyembunyikan posisi Pak Rizal.
        $this->actingAs($owner)->postJson(route('pantau.location.stop'))->assertOk();
        $this->assertFalse(TourLeaderLocation::where('user_id', $owner->id)
            ->whereNull('trip_id')->firstOrFail()->sharing);
        // Tour leader tidak bisa sharelock sebagai pemantau.
        $this->actingAs($leader)->postJson(route('pantau.location'), [
            'latitude' => -7, 'longitude' => 107,
        ])->assertRedirect(route('tour-leader.index'));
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
                ->assertSee('Peta Sharelock Tour Leader')
                ->assertSee('Asep')
                ->assertSee('Pak Rizal (Owner)')
                ->assertSee('Teh Syifa (Operasional)')
                ->assertSee('daddr=-7.1', false);
            // Data live polling: TL + kedua pemantau terbedakan.
            $this->actingAs($monitor)->getJson(route('pantau.data'))->assertOk()
                ->assertJsonFragment([
                    'name' => 'Asep', 'is_tour_leader' => true,
                    'is_monitor' => false,
                ])
                ->assertJsonFragment([
                    'name' => 'Pak Rizal', 'is_monitor' => true,
                    'is_tour_leader' => false,
                ])
                ->assertJsonFragment([
                    'name' => 'Teh Syifa', 'is_monitor' => true,
                    'is_tour_leader' => false,
                ]);
        }

        // Zahran (marketing) ikut memantau lokasi yang sama,
        // tapi hanya melihat: mengelola lapangan ditolak.
        $this->actingAs($marketing)->get(route('pantau.index'))->assertOk()
            ->assertSee('Asep')->assertSee('daddr=-7.1', false);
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

    public function test_sharelock_satu_tombol_tanpa_durasi_pengaman_3_hari(): void
    {
        $leader = User::factory()->tourLeader()->create(['name' => 'Asep']);
        $owner = User::factory()->owner()->create();
        $trip = $this->trip('Trip Sharelock Simpel');
        $trip->tourLeaders()->attach($leader->id);

        // Nyalakan tanpa pilih durasi: langsung jalan,
        // pengaman server 3 hari sejak kiriman terakhir.
        $this->actingAs($leader)->postJson(route('tour-leader.location', $trip), [
            'latitude' => -7.1, 'longitude' => 107.6, 'start' => true,
        ])->assertOk()->assertJsonPath('ok', true);
        $loc = TourLeaderLocation::firstOrFail();
        $this->assertTrue($loc->isSharingActive());
        $this->assertEqualsWithDelta(
            now()->addHours(72)->timestamp, $loc->sharing_until->timestamp, 120);

        // Kiriman berkala memperpanjang pengaman (nyala terus
        // selama halaman terbuka, sampai dimatikan sendiri).
        $this->travel(10)->hours();
        $this->actingAs($leader)->postJson(route('tour-leader.location', $trip), [
            'latitude' => -7.2, 'longitude' => 107.7,
        ])->assertOk();
        $this->assertEqualsWithDelta(
            now()->addHours(72)->timestamp,
            $loc->fresh()->sharing_until->timestamp, 120);

        // Matikan: status mati, kiriman tanpa start ditolak.
        $this->actingAs($leader)
            ->postJson(route('tour-leader.location.stop', $trip))->assertOk();
        $this->assertFalse($loc->fresh()->sharing);
        $this->actingAs($leader)->postJson(route('tour-leader.location', $trip), [
            'latitude' => -7.3, 'longitude' => 107.8,
        ])->assertStatus(422)->assertJsonPath('expired', true);

        // Sharelock global dari beranda TL tanpa membuka trip,
        // satu sesi aktif per orang.
        $this->actingAs($leader)->postJson(route('tour-leader.location.own'), [
            'latitude' => -7.4, 'longitude' => 107.9, 'start' => true,
        ])->assertOk();
        $this->actingAs($owner)->getJson(route('pantau.data'))->assertOk()
            ->assertJsonFragment(['name' => 'Asep', 'is_tour_leader' => true]);
        $this->actingAs($leader)
            ->postJson(route('tour-leader.location.own.stop'))->assertOk();
        $this->assertSame(0, TourLeaderLocation::where('user_id', $leader->id)
            ->where('sharing', true)->count());
    }

    public function test_akun_permanen_wajib_ganti_password_login_pertama(): void
    {
        $ops = User::factory()->operasional()->create();
        foreach (['pakrizal', 'risman', 'asep', 'sahrul'] as $username) {
            $this->actingAs($ops)->post(route('pantau.accounts.store'), [
                'username' => $username,
                'password' => 'password-awal-123',
                'password_confirmation' => 'password-awal-123',
            ])->assertRedirect();
        }
        $this->assertTrue(User::where('username', 'pakrizal')
            ->firstOrFail()->isOwner());
        foreach (['risman', 'asep', 'sahrul'] as $username) {
            $user = User::where('username', $username)->firstOrFail();
            $this->assertTrue($user->isTourLeader());
            $this->assertTrue($user->must_change_password);
            $this->assertNull($user->displayEmail());
        }

        // Login pertama diarahkan ganti password dan halaman
        // lain tertutup sampai password diganti.
        auth()->logout();
        $this->post(route('login'), [
            'username' => 'asep', 'password' => 'password-awal-123',
        ])->assertRedirect(route('password.edit'));
        $this->get(route('tour-leader.index'))
            ->assertRedirect(route('password.edit'));
        $this->put(route('password.update'), [
            'current_password' => 'password-awal-123',
            'password' => 'password-baru-asep-1',
            'password_confirmation' => 'password-baru-asep-1',
        ])->assertRedirect(route('password.edit'));
        $this->assertFalse(User::where('username', 'asep')
            ->firstOrFail()->must_change_password);
        $this->get(route('tour-leader.index'))->assertOk()
            ->assertSee('Nyalakan Sharelock')
            ->assertSee('Siapa yang Sharelock?');

        // Reset password awal oleh admin: wajib ganti lagi,
        // password lama tidak berlaku.
        $asep = User::where('username', 'asep')->firstOrFail();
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
            'start' => true,
        ])->assertOk();
        // Asep berbagi tapi basi (>10 menit tanpa kabar): pinnya
        // tetap tampil di peta dengan koordinat.
        TourLeaderLocation::create([
            'user_id' => $stale->id, 'trip_id' => $trip->id,
            'latitude' => -6.9876543, 'longitude' => 106.876543,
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
                ->assertSee('Siapa yang Sharelock?')
                ->assertSee('sharelock-map', false)
                ->assertSee('Risman')->assertSee('Sharelock nyala')
                ->assertSee('Asep')->assertSee('Basi')
                ->assertSee('Sahrul')->assertSee('Sharelock mati')
                ->assertSee('SOS');
            $this->actingAs($viewer)->getJson(route('sharelock.data'))->assertOk()
                // Yang nyala dan basi: koordinat ikut untuk pin peta.
                ->assertJsonFragment([
                    'name' => 'Risman', 'state' => 'nyala',
                    'lat' => -7.1234567, 'lng' => 107.654321,
                ])
                ->assertJsonFragment([
                    'name' => 'Asep', 'state' => 'basi',
                    'lat' => -6.9876543, 'lng' => 106.876543,
                ])
                // Yang mati: tanpa koordinat.
                ->assertJsonFragment([
                    'name' => 'Sahrul', 'state' => 'mati', 'sos' => true,
                    'lat' => null, 'lng' => null,
                ]);
        }

        // TL tetap tidak bisa membuka Pantau (kelola lapangan) dan
        // halaman operasional.
        $this->actingAs($other)->get(route('pantau.index'))
            ->assertRedirect(route('tour-leader.index'));
        $this->actingAs($other)->get(route('dashboard'))
            ->assertRedirect(route('tour-leader.index'));
    }
}
