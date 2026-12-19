<?php

namespace Tests\Feature;

use App\Models\AdminNotification;
use App\Models\ApiToken;
use App\Models\ContentIdea;
use App\Models\ContentItem;
use App\Models\ManualInvoice;
use App\Models\Trip;
use App\Models\User;
use App\Support\DatabaseBackup;
use App\Support\MarketingReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Regresi temuan audit backend 19 Des 2026:
 * pencarian invoice bocor soft-delete, laporan ikut trip terhapus,
 * API konten kehilangan draft/overdue/terjadwal dekat, restore
 * backup menukar password + role fail-open, _idem web diabaikan,
 * pick kursi API trip terhapus, reminder H-5 menumpuk basi.
 */
class AuditFix20261219BackendTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-19 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function trip(string $name = 'Open Trip Dufan Ancol', string $departure = '2027-01-17'): Trip
    {
        return Trip::create([
            'name' => $name,
            'departure_date' => $departure,
            'price_per_person' => 345000,
            'seat_quota' => 50,
        ]);
    }

    /** Item 1: orWhere client_whatsapp tidak membocorkan soft-deleted. */
    public function test_search_manual_invoice_tidak_bocor_soft_delete(): void
    {
        $aktif = ManualInvoice::create([
            'client_name' => 'Klien Aktif',
            'client_whatsapp' => '081234567890',
            'category' => 'Lainnya',
            'subtotal' => 100000, 'total' => 100000,
        ]);
        $terhapus = ManualInvoice::create([
            'client_name' => 'Klien Terhapus',
            'client_whatsapp' => '081234567890',
            'category' => 'Sewa Bus',
            'subtotal' => 200000, 'total' => 200000,
        ]);
        $terhapus->delete();

        // Dicari format +62: hanya yang aktif.
        $this->assertSame([$aktif->id],
            ManualInvoice::search('+6281234567890')->pluck('id')->all());
        // Dicari nama umum: yang terhapus tetap tidak tampil.
        $this->assertSame([$aktif->id],
            ManualInvoice::search('Klien')->pluck('id')->all());
        // Dirangkai filter lain: cabang WA tidak boleh lolos dari
        // filter kategori maupun soft-delete.
        $this->assertSame([],
            ManualInvoice::where('category', 'Sewa Bus')
                ->search('081234567890')->pluck('id')->all());
    }

    /** Item 4: laporan marketing + lead-source abaikan trip terhapus. */
    public function test_laporan_dan_lead_source_abaikan_trip_soft_deleted(): void
    {
        $tripAktif = $this->trip('Trip Aktif');
        $p1 = $tripAktif->participants()->create([
            'name' => 'Peserta IG Aktif', 'whatsapp' => '081200000001',
            'pax' => 2, 'lead_source' => 'Instagram',
        ]);
        $p1->payments()->create(['amount' => 200000, 'paid_at' => '2026-12-10']);
        $p2 = $tripAktif->participants()->create([
            'name' => 'Peserta IG Refund', 'whatsapp' => '081200000002',
            'pax' => 1, 'lead_source' => 'Instagram',
            'booking_status' => 'refund',
            'refund_amount' => 50000, 'refunded_at' => '2026-12-11 10:00:00',
        ]);

        $tripTerhapus = $this->trip('Trip Terhapus');
        $p3 = $tripTerhapus->participants()->create([
            'name' => 'Peserta IG Trip Terhapus', 'whatsapp' => '081200000003',
            'pax' => 5, 'lead_source' => 'Instagram',
            'refund_amount' => 111111, 'refunded_at' => '2026-12-11 10:00:00',
        ]);
        $p3->payments()->create(['amount' => 999999, 'paid_at' => '2026-12-10']);
        $tripTerhapus->delete();

        $r = MarketingReport::build('2026-12');
        $this->assertSame(2, $r['digital_participants']);
        $this->assertSame(2, $r['digital_pax']);
        $this->assertSame(150000, $r['digital_money_in']); // 200rb - refund 50rb
        $this->assertSame(50000, $r['digital_refunds']);
        $ig = collect($r['per_source'])->firstWhere('source', 'Instagram');
        $this->assertSame(2, $ig['participants']);
        $this->assertSame(150000, $ig['money_in']);

        $admin = User::factory()->operasional()->create();
        [, $token] = ApiToken::issue($admin);
        $rows = $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->getJson('/api/reports/lead-sources')
            ->assertOk()->json('data');
        $igApi = collect($rows)->firstWhere('source', 'Instagram');
        $this->assertSame(2, $igApi['participants_count']);
        $this->assertSame(2, $igApi['pax']);
        $this->assertSame(150000, $igApi['money_in']);
    }

    /** Item 8: API contents sertakan draft/overdue/+7 hari, tanpa dobel. */
    public function test_api_contents_sertakan_draft_overdue_dan_terjadwal_7_hari(): void
    {
        $admin = User::factory()->marketing()->create();
        [, $token] = ApiToken::issue($admin);
        $headers = ['Authorization' => 'Bearer '.$token];

        $buat = fn (array $attrs) => ContentItem::create(array_merge([
            'title' => 'Konten', 'platform' => 'Instagram', 'status' => 'draft',
        ], $attrs));

        $bulanIni = $buat(['title' => 'Terjadwal Desember', 'status' => 'scheduled',
            'scheduled_at' => '2026-12-20 19:00']);
        $postedBulanIni = $buat(['title' => 'Posted Desember', 'status' => 'posted',
            'posted_at' => '2026-12-10 19:00']);
        $draftTanpaJadwal = $buat(['title' => 'Draft Tanpa Jadwal']);
        $overdue = $buat(['title' => 'Overdue November', 'status' => 'scheduled',
            'scheduled_at' => '2026-11-25 19:00']);
        $overdueDraft = $buat(['title' => 'Draft Overdue Oktober',
            'scheduled_at' => '2026-10-01 19:00']);
        $plusTujuh = $buat(['title' => 'Terjadwal 7 Januari', 'status' => 'scheduled',
            'scheduled_at' => '2027-01-07 19:00']);
        $draftTiktok = $buat(['title' => 'Draft TikTok', 'platform' => 'TikTok']);

        // Yang tidak boleh ikut:
        $buat(['title' => 'Terjadwal 8 Januari', 'status' => 'scheduled',
            'scheduled_at' => '2027-01-08 19:00']);
        $buat(['title' => 'Posted November', 'status' => 'posted',
            'scheduled_at' => '2026-11-20 19:00', 'posted_at' => '2026-11-20 20:00']);
        $buat(['title' => 'Draft Jauh', 'scheduled_at' => '2027-01-20 19:00']);

        $data = $this->withHeaders($headers)
            ->getJson('/api/marketing/contents?month=2026-12')
            ->assertOk()
            ->assertJsonPath('month', '2026-12')
            ->json('data');
        $ids = collect($data)->pluck('id')->all();
        $this->assertSame($ids, array_values(array_unique($ids)), 'tidak boleh dobel');
        sort($ids);
        $expected = [$bulanIni->id, $postedBulanIni->id, $draftTanpaJadwal->id,
            $overdue->id, $overdueDraft->id, $plusTujuh->id, $draftTiktok->id];
        sort($expected);
        $this->assertSame($expected, $ids);

        // Filter platform tetap berlaku untuk cabang tambahan.
        $igIds = collect($this->withHeaders($headers)
            ->getJson('/api/marketing/contents?month=2026-12&platform=Instagram')
            ->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains($draftTanpaJadwal->id, $igIds);
        $this->assertNotContains($draftTiktok->id, $igIds);
    }

    /** Item 2+3: restore cocokkan identitas (bukan ID), role fail-safe. */
    public function test_restore_password_tidak_tertukar_dan_role_tak_dikenal_kosong(): void
    {
        $insert = function (int $id, string $username, string $password, string $role) {
            DB::table('users')->insert([
                'id' => $id,
                'name' => $username,
                'username' => $username,
                'email' => $username.'@barokahtour.local',
                'password' => Hash::make($password),
                'role' => $role,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        };
        // Backup: zahran id 1, syifa id 2, akun aneh role tidak valid.
        $insert(1, 'adminzahran', 'password-zahran', 'marketing');
        $insert(2, 'adminsyifa', 'password-syifa', 'operasional');
        $insert(3, 'akun-aneh', 'password-aneh', 'aneh');

        $path = DatabaseBackup::create();
        try {
            // Instalasi tujuan: urutan ID terbalik.
            DB::table('users')->delete();
            $insert(1, 'adminsyifa', 'password-syifa', 'operasional');
            $insert(2, 'adminzahran', 'password-zahran', 'marketing');
            $insert(3, 'akun-aneh', 'password-aneh', 'aneh');

            DatabaseBackup::restore($path);

            $zahran = User::where('username', 'adminzahran')->firstOrFail();
            $syifa = User::where('username', 'adminsyifa')->firstOrFail();
            $aneh = User::where('username', 'akun-aneh')->firstOrFail();
            $this->assertTrue(Hash::check('password-zahran', $zahran->password));
            $this->assertTrue(Hash::check('password-syifa', $syifa->password));
            $this->assertTrue(Hash::check('password-aneh', $aneh->password));
            $this->assertSame('marketing', $zahran->role);
            $this->assertSame('operasional', $syifa->role);
            // Bukan operasional: kosong = tidak dapat akses apa pun.
            $this->assertSame('', $aneh->role);
            $this->assertNull($aneh->normalizedRole());
        } finally {
            File::delete([$path, $path.'.sha256', $path.'.meta.json']);
        }
    }

    /** Item 3: default kolom role kosong, user lama tidak berubah. */
    public function test_default_role_kosong_dan_user_lama_tidak_berubah(): void
    {
        $lama = User::factory()->operasional()->create();

        $migration = require database_path(
            'migrations/2026_12_19_000001_role_default_fail_safe.php');
        $migration->up();

        $this->assertSame('operasional', $lama->fresh()->role);

        DB::table('users')->insert([
            'name' => 'Tanpa Role',
            'username' => 'tanpa-role',
            'email' => 'tanpa-role@barokahtour.local',
            'password' => Hash::make('password-uji'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $baru = User::where('username', 'tanpa-role')->firstOrFail();
        $this->assertSame('', $baru->role);
        $this->assertFalse($baru->isOperasional());
        $this->assertFalse($baru->isMarketing());
    }

    /** Item 5: _idem web mengabaikan kiriman dobel, kosong tidak memblokir. */
    public function test_idem_web_trip_konten_catatan_dan_convert(): void
    {
        $operasional = User::factory()->operasional()->create();
        $payloadTrip = [
            'name' => 'Trip Idem', 'departure_date' => '2027-02-01',
            'price_per_person' => 100000, 'seat_quota' => 10,
            '_idem' => 'token-trip-1',
        ];
        $this->actingAs($operasional)->post(route('trips.store'), $payloadTrip)
            ->assertRedirect();
        $this->actingAs($operasional)->post(route('trips.store'), $payloadTrip)
            ->assertRedirect();
        $this->assertSame(1, Trip::where('name', 'Trip Idem')->count());
        $trip = Trip::where('name', 'Trip Idem')->firstOrFail();

        // Catatan peserta dobel dengan token sama: satu saja.
        $participant = $trip->participants()->create([
            'name' => 'Peserta Idem', 'whatsapp' => '081200000009', 'pax' => 1,
        ]);
        $payloadNote = ['body' => 'Catatan sekali saja.', '_idem' => 'token-note-1'];
        $this->actingAs($operasional)
            ->post(route('participants.notes.store', $participant), $payloadNote)
            ->assertRedirect();
        $this->actingAs($operasional)
            ->post(route('participants.notes.store', $participant), $payloadNote)
            ->assertRedirect();
        $this->assertSame(1, $participant->notes()->count());

        $marketing = User::factory()->marketing()->create();
        $payloadKonten = [
            'title' => 'Konten Idem', 'platform' => 'Instagram',
            'status' => 'draft', '_idem' => 'token-konten-1',
        ];
        $this->actingAs($marketing)->post(route('marketing.contents.store'), $payloadKonten)
            ->assertRedirect();
        $this->actingAs($marketing)->post(route('marketing.contents.store'), $payloadKonten)
            ->assertRedirect();
        $this->assertSame(1, ContentItem::where('title', 'Konten Idem')->count());

        // Tanpa _idem (form lama) tidak diblokir.
        unset($payloadKonten['_idem']);
        $this->actingAs($marketing)->post(route('marketing.contents.store'), $payloadKonten)
            ->assertRedirect();
        $this->assertSame(2, ContentItem::where('title', 'Konten Idem')->count());

        // Convert ide dobel: satu konten.
        $idea = ContentIdea::create([
            'title' => 'Ide Idem', 'type' => 'ide', 'status' => 'baru',
        ]);
        $payloadConvert = ['platform' => 'Instagram', '_idem' => 'token-convert-1'];
        $this->actingAs($marketing)
            ->post(route('marketing.ideas.convert', $idea), $payloadConvert)
            ->assertRedirect();
        $this->actingAs($marketing)
            ->post(route('marketing.ideas.convert', $idea), $payloadConvert)
            ->assertRedirect();
        $this->assertSame(1, ContentItem::where('content_idea_id', $idea->id)->count());
    }

    /** Item 6: API pick kursi menolak trip trashed seperti web. */
    public function test_api_pick_kursi_trip_terhapus_ditolak(): void
    {
        $admin = User::factory()->operasional()->create();
        [, $token] = ApiToken::issue($admin);
        $headers = ['Authorization' => 'Bearer '.$token];

        $trip = $this->trip();
        $participant = $trip->participants()->create([
            'name' => 'Peserta Kursi', 'whatsapp' => '081200000010', 'pax' => 1,
        ]);

        $this->withHeaders($headers)
            ->postJson("/api/participants/{$participant->id}/seats", ['seat_numbers' => [1]])
            ->assertOk();

        $trip->delete();
        $this->withHeaders($headers)
            ->postJson("/api/participants/{$participant->id}/seats", ['seat_numbers' => [2]])
            ->assertNotFound();
    }

    /** Item 7: pencarian global LIKE ter-escape (SQLite ikut benar). */
    public function test_search_global_wildcard_like_jadi_karakter_biasa(): void
    {
        $admin = User::factory()->operasional()->create();
        $this->trip('Promo 100% Seru');
        $this->trip('Promo 1000 Seru');

        $this->actingAs($admin)->get(route('search.index', ['q' => '100%']))
            ->assertOk()
            ->assertSee('Promo 100% Seru')
            ->assertDontSee('Promo 1000 Seru');
    }

    /** Item 9: satu reminder aktif per peserta, sisa ikut diperbarui. */
    public function test_reminder_h5_satu_aktif_dan_sisa_diperbarui(): void
    {
        $admin = User::factory()->operasional()->create();
        $trip = $this->trip('Trip H-4', now()->addDays(4)->toDateString());
        $participant = $trip->participants()->create([
            'name' => 'Belum Lunas', 'whatsapp' => '081200000011', 'pax' => 1,
        ]);
        $participant->payments()->create([
            'amount' => 100000, 'paid_at' => now()->toDateString(),
        ]);

        // Reminder basi tanggal-tanggal sebelumnya.
        foreach (['2026-12-17', '2026-12-18'] as $tanggal) {
            AdminNotification::create([
                'user_id' => $admin->id,
                'type' => 'reminder_h5',
                'title' => 'Belum lunas H-5: Belum Lunas',
                'body' => 'Sisa lama',
                'url' => route('reminders.index'),
                'trip_id' => $trip->id,
                'participant_id' => $participant->id,
                'dedupe_key' => 'reminder_h5:'.$participant->id.':'.$tanggal.':u'.$admin->id,
            ]);
        }

        AdminNotification::syncReminders(force: true);

        $reminders = AdminNotification::where('type', 'reminder_h5')
            ->where('participant_id', $participant->id)->get();
        $this->assertCount(1, $reminders);
        $this->assertStringContainsString('H-4', $reminders->first()->title);
        $this->assertStringContainsString('Rp245.000', $reminders->first()->body);

        // Pembayaran parsial memperbarui sisa di reminder aktif.
        $participant->payments()->create([
            'amount' => 45000, 'paid_at' => now()->toDateString(),
        ]);
        $reminders = AdminNotification::where('type', 'reminder_h5')
            ->where('participant_id', $participant->id)->get();
        $this->assertCount(1, $reminders);
        $this->assertStringContainsString('Rp200.000', $reminders->first()->body);

        // Sync ulang di hari yang sama tidak menumpuk.
        AdminNotification::syncReminders(force: true);
        $this->assertSame(1, AdminNotification::where('type', 'reminder_h5')
            ->where('participant_id', $participant->id)->count());
    }
}
