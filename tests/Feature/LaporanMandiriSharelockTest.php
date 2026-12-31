<?php

namespace Tests\Feature;

use App\Models\TourLeaderLocation;
use App\Models\TourLeaderReport;
use App\Models\Trip;
use App\Models\TripExpense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Laporan pengeluaran mandiri tour leader (tanpa kategori,
 * tanpa penugasan admin, foto bukti opsional), akun
 * permanen OwnerBarokah/Risman/Asep/Sahrul, dan sharelock
 * ala WhatsApp lewat API.
 */
class LaporanMandiriSharelockTest extends TestCase
{
    use RefreshDatabase;

    private function tokenApi(User $user, string $password): string
    {
        $response = $this->postJson('/api/login', [
            'username' => $user->username,
            'password' => $password,
        ]);
        $response->assertOk();

        return $response->json('token');
    }

    public function test_tl_buat_laporan_mandiri_pengeluaran_tanpa_kategori_dan_tanpa_foto(): void
    {
        $leader = User::factory()->tourLeader()->create(['name' => 'Risman']);
        // Tidak ada penugasan trip sama sekali.
        $this->actingAs($leader)->post(route('tour-leader-reports.store'), [
            'report_date' => '2026-12-28',
            'trip_name' => 'Pangalengan — SDN Suryakencana',
        ])->assertRedirect();
        $report = TourLeaderReport::firstOrFail();
        $this->assertSame($leader->id, $report->user_id);

        // Parkir bus tanpa foto bukti: tersimpan.
        $this->actingAs($leader)->post(
            route('tour-leader-reports.expenses.store', $report), [
                'description' => 'parkir bus',
                'amount' => 50000,
                'expense_date' => '2026-12-28',
            ])->assertRedirect();
        // Tol dengan foto bukti.
        $this->actingAs($leader)->post(
            route('tour-leader-reports.expenses.store', $report), [
                'description' => 'tol',
                'amount' => 75000,
                'expense_date' => '2026-12-28',
                'receipt' => UploadedFile::fake()->image('bukti.jpg', 400, 300),
            ])->assertRedirect();

        $this->assertSame(125000, $report->fresh()->total());
        $tanpaBukti = TripExpense::where('description', 'parkir bus')
            ->firstOrFail();
        $this->assertNull($tanpaBukti->receipt_path);
        $denganBukti = TripExpense::where('description', 'tol')
            ->firstOrFail();
        $this->assertNotNull($denganBukti->receiptUrl());
        $denganBukti->deleteReceiptFile();

        // Detail: total otomatis, badge halus tanpa bukti,
        // tidak ada kategori di UI.
        $this->actingAs($leader)
            ->get(route('tour-leader-reports.show', $report))
            ->assertOk()
            ->assertSee('Tambah Pengeluaran')
            ->assertSee('parkir bus')
            ->assertSee('Tanpa struk')
            ->assertSee('Kalkulator')
            ->assertDontSee('Kategori');
    }

    public function test_kepemilikan_filter_admin_owner_marketing_read_only(): void
    {
        $risman = User::factory()->tourLeader()->create(['name' => 'Risman']);
        $asep = User::factory()->tourLeader()->create(['name' => 'Asep']);
        $owner = User::factory()->owner()->create();
        $ops = User::factory()->operasional()->create();
        $marketing = User::factory()->marketing()->create();

        $laporanRisman = TourLeaderReport::create([
            'user_id' => $risman->id,
            'report_date' => '2026-12-28',
            'trip_name' => 'Pangalengan',
        ]);
        $laporanRisman->expenses()->create([
            'user_id' => $risman->id,
            'category' => 'Lainnya',
            'description' => 'parkir bus',
            'amount' => 50000,
            'expense_date' => '2026-12-28',
        ]);
        TourLeaderReport::create([
            'user_id' => $asep->id,
            'report_date' => '2026-12-20',
            'trip_name' => 'Lembang',
        ]);

        // TL hanya lihat punyanya; punya orang lain 403.
        $this->actingAs($risman)->get(route('tour-leader-reports.index'))
            ->assertOk()->assertSee('Pangalengan')
            ->assertDontSee('Lembang');
        $this->actingAs($asep)
            ->get(route('tour-leader-reports.show', $laporanRisman))
            ->assertForbidden();
        $this->actingAs($asep)->put(
            route('tour-leader-reports.update', $laporanRisman), [
                'report_date' => '2026-12-28', 'trip_name' => 'Diubah',
            ])->assertForbidden();
        $this->actingAs($asep)->delete(
            route('tour-leader-reports.destroy', $laporanRisman))
            ->assertForbidden();
        $this->actingAs($asep)->post(
            route('tour-leader-reports.expenses.store', $laporanRisman), [
                'description' => 'tol', 'amount' => 1000,
                'expense_date' => '2026-12-28',
            ])->assertForbidden();

        // Owner/Admin lihat semua + filter tanggal + cari.
        foreach ([$owner, $ops] as $monitor) {
            $this->actingAs($monitor)
                ->get(route('tour-leader-reports.index'))
                ->assertOk()->assertSee('Pangalengan')
                ->assertSee('Lembang')
                ->assertSee('Total per Tanggal / Trip / Orang');
            $this->actingAs($monitor)->get(route(
                'tour-leader-reports.index',
                ['date_from' => '2026-12-25', 'date_to' => '2026-12-31']))
                ->assertOk()->assertSee('Pangalengan')
                ->assertDontSee('Lembang');
            $this->actingAs($monitor)->get(route(
                'tour-leader-reports.index', ['q' => 'Asep']))
                ->assertOk()->assertSee('Lembang')
                ->assertViewHas('reports', fn ($reports) => $reports->count() === 1 && $reports->first()->trip_name === 'Lembang');
            $this->actingAs($monitor)
                ->get(route('tour-leader-reports.show', $laporanRisman))
                ->assertOk()->assertSee('parkir bus');
        }

        // Marketing read-only: lihat bisa, buat/ubah tidak.
        $this->actingAs($marketing)->get(route('tour-leader-reports.index'))
            ->assertOk()->assertSee('Pangalengan');
        $this->actingAs($marketing)->post(route('tour-leader-reports.store'), [
            'report_date' => '2026-12-28', 'trip_name' => 'Marketing',
        ])->assertForbidden();
        $this->actingAs($marketing)->delete(
            route('tour-leader-reports.destroy', $laporanRisman))
            ->assertForbidden();
    }

    public function test_api_laporan_setara_dan_legacy_terbaca(): void
    {
        $leader = User::factory()->tourLeader()->create([
            'name' => 'Sahrul', 'username' => 'sahruluji',
            'password' => 'password-uji-123',
        ]);
        $other = User::factory()->tourLeader()->create([
            'username' => 'lainuji', 'password' => 'password-uji-123',
        ]);
        $trip = Trip::create([
            'name' => 'Trip Lama', 'destination' => 'Lembang',
            'departure_date' => '2026-12-20',
            'price_per_person' => 1, 'seat_quota' => 10,
        ]);
        TripExpense::create([
            'trip_id' => $trip->id, 'user_id' => $leader->id,
            'category' => 'Lainnya', 'description' => 'tol lama',
            'amount' => 30000, 'expense_date' => '2026-12-20',
        ]);

        $token = $this->tokenApi($leader, 'password-uji-123');
        $auth = ['Authorization' => 'Bearer '.$token];

        $created = $this->withHeaders($auth)->postJson(
            '/api/tour-leader-reports', [
                'report_date' => '2026-12-28',
                'trip_name' => 'Pangalengan',
            ]);
        $created->assertCreated()
            ->assertJsonPath('data.can_edit', true)
            ->assertJsonPath('data.total', 0);
        $id = $created->json('data.id');

        // Pengeluaran tanpa foto lewat API.
        $this->withHeaders($auth)->postJson(
            "/api/tour-leader-reports/{$id}/expenses", [
                'description' => 'parkir bus', 'amount' => 50000,
                'expense_date' => '2026-12-28',
            ])->assertCreated();
        $this->withHeaders($auth)->getJson("/api/tour-leader-reports/{$id}")
            ->assertOk()->assertJsonPath('data.total', 50000)
            ->assertJsonPath('data.expenses.0.description', 'parkir bus')
            ->assertJsonPath('data.expenses.0.receipt_url', null);

        // Daftar: legacy terbaca, saran trip ada.
        $this->withHeaders($auth)->getJson('/api/tour-leader-reports')
            ->assertOk()
            ->assertJsonPath('can_create', true)
            ->assertJsonFragment(['description' => 'tol lama'])
            ->assertJsonFragment(['name' => 'Trip Lama']);

        // TL lain tidak bisa membuka laporan ini lewat API.
        $tokenOther = $this->tokenApi($other, 'password-uji-123');
        $this->withHeaders(['Authorization' => 'Bearer '.$tokenOther])
            ->getJson("/api/tour-leader-reports/{$id}")
            ->assertForbidden();
    }

    public function test_akun_permanen_persis_password_awal_khusus_dan_duplikat(): void
    {
        $ops = User::factory()->operasional()->create();

        foreach (['OwnerBarokah', 'Risman', 'Asep', 'Sahrul'] as $username) {
            $this->actingAs($ops)->post(route('pantau.accounts.store'), [
                'username' => $username, 'use_initial_password' => 1,
            ])->assertRedirect();
            $user = User::where('username', $username)->firstOrFail();
            $this->assertTrue($user->must_change_password);
        }
        $this->assertSame('Owner Barokah',
            User::where('username', 'OwnerBarokah')->firstOrFail()->name);
        $this->assertTrue(User::where('username', 'OwnerBarokah')
            ->firstOrFail()->isOwner());
        foreach (['Risman', 'Asep', 'Sahrul'] as $username) {
            $this->assertTrue(User::where('username', $username)
                ->firstOrFail()->isTourLeader());
        }

        // Duplikat case-insensitive ditolak.
        $this->actingAs($ops)->post(route('pantau.accounts.store'), [
            'username' => 'risman', 'use_initial_password' => 1,
        ])->assertSessionHasErrors('username');
        $this->assertSame(1, User::whereRaw(
            'LOWER(username) = ?', ['risman'])->count());

        // Password awal resmi login (case-insensitive) lalu
        // wajib ganti.
        auth()->logout();
        $this->post(route('login'), [
            'username' => 'ownerbarokah',
            'password' => User::allowedInitialPassword('OwnerBarokah'),
        ])->assertRedirect(route('password.edit'));

        // Pengecualian hanya 4 akun itu: TL lain password
        // sama username / lemah tetap ditolak.
        $this->actingAs($ops)->post(route('pantau.accounts.store'), [
            'name' => 'Budi', 'username' => 'budi',
            'password' => 'budi', 'password_confirmation' => 'budi',
        ])->assertSessionHasErrors('password');
        $this->assertDatabaseMissing('users', ['username' => 'budi']);

        // Reset admin tidak boleh memakai password awal resmi.
        $risman = User::where('username', 'Risman')->firstOrFail();
        $awal = User::allowedInitialPassword('Risman');
        $this->actingAs($ops)->post(
            route('pantau.accounts.reset-password', $risman), [
                'password' => $awal, 'password_confirmation' => $awal,
            ])->assertSessionHasErrors('password');
    }

    public function test_akun_lama_tidak_dobel_dan_bisa_dirapikan(): void
    {
        $ops = User::factory()->operasional()->create();
        $lama = User::factory()->owner()->create([
            'name' => 'Rizal', 'username' => 'pakrizal',
            'email' => 'pakrizal@barokah.local',
        ]);
        $rismanLama = User::factory()->tourLeader()->create([
            'name' => 'Risman', 'username' => 'risman',
            'email' => 'risman@barokah.local',
        ]);

        // Buat OwnerBarokah/Risman saat akun lama ada: ditolak
        // sebagai sudah ada, tidak dobel.
        $this->actingAs($ops)->post(route('pantau.accounts.store'), [
            'username' => 'OwnerBarokah', 'use_initial_password' => 1,
        ])->assertSessionHasErrors('username');
        $this->actingAs($ops)->post(route('pantau.accounts.store'), [
            'username' => 'Risman', 'use_initial_password' => 1,
        ])->assertSessionHasErrors('username');
        $this->assertSame(1, User::whereRaw(
            'LOWER(username) IN (?, ?)', ['pakrizal', 'ownerbarokah'])
            ->count());

        // Rapikan username lama ke bentuk persis.
        $this->actingAs($ops)->post(
            route('pantau.accounts.rename', $lama))->assertRedirect();
        $this->assertSame('OwnerBarokah', $lama->fresh()->username);
        $this->assertSame('Owner Barokah', $lama->fresh()->name);
        $this->actingAs($ops)->post(
            route('pantau.accounts.rename', $rismanLama))->assertRedirect();
        $this->assertSame('Risman', $rismanLama->fresh()->username);
    }

    public function test_api_sharelock_durasi_extend_expiry_sos_mengabaikan(): void
    {
        $leader = User::factory()->tourLeader()->create([
            'username' => 'tluji', 'password' => 'password-uji-123',
        ]);
        $token = $this->tokenApi($leader, 'password-uji-123');
        $auth = ['Authorization' => 'Bearer '.$token];

        $this->withHeaders($auth)->postJson('/api/sharelock/location', [
            'latitude' => -7.1, 'longitude' => 107.6,
            'start' => true, 'duration_minutes' => 60,
        ])->assertOk()->assertJsonPath('duration_minutes', 60)
            ->assertJsonStructure(['expires_at', 'remaining_seconds']);

        $this->withHeaders($auth)->postJson('/api/sharelock/extend', [
            'duration_minutes' => 15, 'extend_mode' => 'add',
        ])->assertOk();
        $loc = TourLeaderLocation::where('user_id', $leader->id)
            ->firstOrFail();
        $this->assertEqualsWithDelta(
            now()->addMinutes(75)->timestamp,
            $loc->sharing_until->timestamp, 120);

        // SOS tanpa penugasan; expiry sharelock diabaikan
        // selama SOS aktif.
        $this->withHeaders($auth)->postJson('/api/sos', [
            'message' => 'bus mogok',
        ])->assertCreated();
        $this->travel(3)->hours();
        $this->withHeaders($auth)->postJson('/api/sharelock/location', [
            'latitude' => -7.2, 'longitude' => 107.7,
        ])->assertOk();
        $this->assertTrue($loc->fresh()->isSharingActive());

        $this->withHeaders($auth)->postJson('/api/sharelock/stop', [])
            ->assertOk();
        $this->assertFalse($loc->fresh()->sharing);
    }
}
