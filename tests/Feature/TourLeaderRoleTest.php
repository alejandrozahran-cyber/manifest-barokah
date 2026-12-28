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
                'start' => true, 'duration_hours' => 72,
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

        // Admin TIDAK membuatkan akun tour leader dari akun lain.
        $this->actingAs($owner)->post(route('pantau.accounts.store'), [
            'name' => 'Kang Uji', 'username' => 'kanguji',
            'role' => 'tour_leader',
            'password' => 'password-uji-123',
            'password_confirmation' => 'password-uji-123',
        ])->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('users', ['username' => 'kanguji']);

        // Tour leader membuat akunnya sendiri pakai kode undangan,
        // tanpa email, username + password pilihannya.
        [, $code] = \App\Models\TourLeaderInvite::issue($owner->id);
        $this->post(route('tour-leader.register.store'), [
            'code' => $code, 'name' => 'Kang Uji', 'username' => 'kanguji',
            'password' => 'password-uji-123',
            'password_confirmation' => 'password-uji-123',
        ])->assertRedirect(route('tour-leader.index'));
        $leader = User::where('username', 'kanguji')->firstOrFail();
        $this->assertTrue($leader->isTourLeader());
        $this->assertNull($leader->displayEmail());

        $this->actingAs($owner)->post(route('pantau.assign'), [
            'trip_id' => $trip->id, 'user_id' => $leader->id,
        ])->assertRedirect();
        $this->assertTrue($trip->tourLeaders()->where('users.id', $leader->id)->exists());
    }

    public function test_profil_tour_leader_foto_nama_wa_email_pengalaman_di_pantau(): void
    {
        $leader = User::factory()->tourLeader()->create(['name' => 'Kang Profil']);
        $owner = User::factory()->owner()->create();

        // Tour leader mengisi profilnya sendiri.
        $this->actingAs($leader)->get(route('tour-leader.profile'))->assertOk();
        $this->actingAs($leader)->post(route('tour-leader.profile.update'), [
            'name' => 'Kang Profil Baru',
            'whatsapp' => '+62 812-3456-7890',
            'email' => 'KangProfil@Email.com',
            'experience' => '5 tahun Pangalengan dan Lembang',
            'photo' => UploadedFile::fake()->image('foto.jpg', 300, 300),
        ])->assertRedirect();
        $leader->refresh();
        $this->assertSame('Kang Profil Baru', $leader->name);
        $this->assertSame('081234567890', $leader->whatsapp);
        $this->assertSame('kangprofil@email.com', $leader->email);
        $this->assertSame('5 tahun Pangalengan dan Lembang', $leader->experience);
        $this->assertNotNull($leader->profilePhotoUrl());
        $photoPath = $leader->photo_path;

        // Tampil lengkap di Pantau Pak Rizal.
        $this->actingAs($owner)->get(route('pantau.index'))->assertOk()
            ->assertSee('Profil Tour Leader')
            ->assertSee('Kang Profil Baru')
            ->assertSee('081234567890')
            ->assertSee('kangprofil@email.com')
            ->assertSee('5 tahun Pangalengan dan Lembang');

        // Pak Rizal bisa mengubah profil dari Pantau.
        $this->actingAs($owner)->post(route('pantau.profile.update', $leader), [
            'name' => 'Kang Profil Baru',
            'whatsapp' => '081298765432',
            'email' => 'kangprofil@email.com',
            'experience' => '6 tahun, spesialis rafting',
        ])->assertRedirect();
        $this->assertSame('081298765432', $leader->fresh()->whatsapp);

        // WA/email tidak valid dan email dobel ditolak.
        $this->actingAs($leader)->post(route('tour-leader.profile.update'), [
            'name' => 'X', 'whatsapp' => '123', 'email' => 'bukan-email',
        ])->assertSessionHasErrors(['whatsapp', 'email']);
        $this->actingAs($leader)->post(route('tour-leader.profile.update'), [
            'name' => 'X', 'email' => $owner->email,
        ])->assertSessionHasErrors('email');

        // Daftar sendiri pakai undangan: tanpa email, WA boleh diisi.
        [, $guideCode] = \App\Models\TourLeaderInvite::issue($owner->id);
        auth()->logout();
        $this->post(route('tour-leader.register.store'), [
            'code' => $guideCode, 'name' => 'Teh Guide', 'username' => 'tehguide',
            'whatsapp' => '085711122233',
            'password' => 'password-uji-123',
            'password_confirmation' => 'password-uji-123',
        ])->assertRedirect(route('tour-leader.index'));
        $guide = User::where('username', 'tehguide')->firstOrFail();
        $this->assertNull($guide->displayEmail());
        $this->assertSame('085711122233', $guide->whatsapp);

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
            'start' => true, 'duration_hours' => 24,
        ])->assertOk();
        $this->actingAs($leader)->postJson(route('tour-leader.location', $trip), [
            'latitude' => -7.1, 'longitude' => 107.6,
            'start' => true, 'duration_hours' => 72,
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
            'start' => true, 'duration_hours' => 72,
        ])->assertOk();
        // Kedua pemantau ikut berbagi posisi.
        $this->actingAs($owner)->postJson(route('pantau.location'), [
            'latitude' => -6.9, 'longitude' => 106.9,
            'start' => true, 'duration_hours' => 24,
        ])->assertOk();
        $this->actingAs($ops)->postJson(route('pantau.location'), [
            'latitude' => -6.95, 'longitude' => 106.95,
            'start' => true, 'duration_hours' => 12,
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
        $this->actingAs($marketing)->post(route('pantau.invites.store'))
            ->assertForbidden();
        $this->actingAs($marketing)->post(route('pantau.accounts.store'), [
            'name' => 'X', 'username' => 'xowner', 'role' => 'owner',
            'password' => 'password-uji-123',
            'password_confirmation' => 'password-uji-123',
        ])->assertForbidden();
    }

    public function test_sharelock_durasi_maksimal_3_hari_dan_kedaluwarsa(): void
    {
        $leader = User::factory()->tourLeader()->create(['name' => 'Asep']);
        $owner = User::factory()->owner()->create();
        $trip = $this->trip('Trip Durasi');
        $trip->tourLeaders()->attach($leader->id);

        // Tanpa durasi / durasi di luar pilihan ditolak.
        $this->actingAs($leader)->postJson(route('tour-leader.location', $trip), [
            'latitude' => -7.1, 'longitude' => 107.6, 'start' => true,
        ])->assertStatus(422);
        $this->actingAs($leader)->postJson(route('tour-leader.location', $trip), [
            'latitude' => -7.1, 'longitude' => 107.6,
            'start' => true, 'duration_hours' => 96,
        ])->assertStatus(422);

        // Aktif 3 hari: sharing_until tersimpan ~72 jam.
        $this->actingAs($leader)->postJson(route('tour-leader.location', $trip), [
            'latitude' => -7.1, 'longitude' => 107.6,
            'start' => true, 'duration_hours' => 72,
        ])->assertOk()->assertJsonPath('ok', true);
        $loc = TourLeaderLocation::firstOrFail();
        $this->assertTrue($loc->isSharingActive());
        $this->assertEqualsWithDelta(
            now()->addHours(72)->timestamp, $loc->sharing_until->timestamp, 120);

        // Kiriman berikutnya tidak memperpanjang durasi.
        $until = $loc->sharing_until;
        $this->travel(1)->hours();
        $this->actingAs($leader)->postJson(route('tour-leader.location', $trip), [
            'latitude' => -7.2, 'longitude' => 107.7,
        ])->assertOk();
        $this->assertSame($until->timestamp,
            $loc->fresh()->sharing_until->timestamp);

        // Lewat kedaluwarsa: kiriman ditolak, Pantau menyembunyikan.
        $this->travel(72)->hours();
        $this->actingAs($leader)->postJson(route('tour-leader.location', $trip), [
            'latitude' => -7.3, 'longitude' => 107.8,
        ])->assertStatus(422)->assertJsonPath('expired', true);
        $this->actingAs($owner)->getJson(route('pantau.data'))->assertOk()
            ->assertJsonMissing(['name' => 'Asep']);
    }

    public function test_undangan_tour_leader_sekali_pakai_akun_sendiri(): void
    {
        $ops = User::factory()->operasional()->create();
        [, $code] = \App\Models\TourLeaderInvite::issue($ops->id);

        // Kode salah ditolak, tidak ada akun tercipta.
        $this->post(route('tour-leader.register.store'), [
            'code' => 'TL-XXXX-XXXX', 'name' => 'Penyusup',
            'username' => 'penyusup',
            'password' => 'password-uji-123',
            'password_confirmation' => 'password-uji-123',
        ])->assertSessionHasErrors('code');
        $this->assertDatabaseMissing('users', ['username' => 'penyusup']);

        // Risman daftar sendiri tanpa email.
        $this->post(route('tour-leader.register.store'), [
            'code' => $code, 'name' => 'Risman', 'username' => 'risman',
            'password' => 'password-risman-1',
            'password_confirmation' => 'password-risman-1',
        ])->assertRedirect(route('tour-leader.index'));
        $risman = User::where('username', 'risman')->firstOrFail();
        $this->assertTrue($risman->isTourLeader());
        $this->assertNull($risman->displayEmail());
        $this->assertAuthenticatedAs($risman);
        auth()->logout();

        // Kode yang sama tidak bisa dipakai orang kedua;
        // tiap TL akun sendiri, kode sendiri.
        $this->post(route('tour-leader.register.store'), [
            'code' => $code, 'name' => 'Asep', 'username' => 'asep',
            'password' => 'password-asep-123',
            'password_confirmation' => 'password-asep-123',
        ])->assertSessionHasErrors('code');
        $this->assertDatabaseMissing('users', ['username' => 'asep']);
    }
}
