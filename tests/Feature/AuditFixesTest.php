<?php

namespace Tests\Feature;

use App\Models\AdminNotification;
use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\Participant;
use App\Models\SeatMap;
use App\Models\Trip;
use App\Models\User;
use App\Support\DatabaseBackup;
use App\Support\InvoiceDashboard;
use App\Support\SecureImageUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Tes perbaikan audit web/API (di luar rotasi password & QR/check-in). */
class AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Trip $trip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['name' => 'Admin Uji']);
        $this->trip = Trip::create([
            'name' => 'Open Trip Uji',
            'departure_date' => now()->addDays(20)->toDateString(),
            'price_per_person' => 100000,
            'seat_quota' => 5,
        ]);
    }

    private function participant(array $extra = []): Participant
    {
        return $this->trip->participants()->create(array_merge([
            'name' => 'Peserta Uji', 'whatsapp' => '081234567890', 'pax' => 2,
        ], $extra));
    }

    private function token(): array
    {
        [, $plain] = ApiToken::issue($this->admin);

        return ['Authorization' => 'Bearer '.$plain];
    }

    public function test_nama_peserta_tidak_bisa_xss_di_manifest(): void
    {
        $evil = $this->participant(['name' => "O'Brien');alert(1);//"]);
        $this->actingAs($this->admin)->get(route('trips.show', $this->trip))
            ->assertOk()
            ->assertSee('data-preview-name="O&#039;Brien&#039;);alert(1);//"', false)
            ->assertDontSee("previewInvoice('", false)
            ->assertDontSee("confirm('Catat refund untuk O'Brien", false);
        $this->assertNotNull($evil);
    }

    public function test_refund_bebaskan_kursi_batas_nominal_dan_tidak_dobel(): void
    {
        $p = $this->participant();
        $p->payments()->create(['amount' => 150000, 'paid_at' => now()->toDateString()]);
        SeatMap::forTrip($this->trip)->pickSeatsForParticipant($p, [1, 2]);
        $this->assertSame('1, 2', $p->fresh()->seatNumbers());

        // Nominal melebihi yang dibayar ditolak.
        $this->actingAs($this->admin)->post(route('participants.refund', $p), [
            'refund_amount' => 150001,
        ])->assertSessionHasErrors('refund_amount');
        $this->assertFalse($p->fresh()->isRefunded());

        $this->actingAs($this->admin)->post(route('participants.refund', $p), [
            'refund_amount' => 100000, 'refund_note' => 'Batal',
        ])->assertRedirect();
        $this->assertTrue($p->fresh()->isRefunded());
        $this->assertSame('', $p->fresh()->seatNumbers()); // kursi bebas

        // Refund kedua tidak menimpa diam-diam.
        $this->actingAs($this->admin)->post(route('participants.refund', $p), [
            'refund_amount' => 50000,
        ])->assertSessionHasErrors('refund_amount');
        $this->assertSame(100000, (int) $p->fresh()->refund_amount);

        // Pembayaran baru untuk peserta refund ditolak (web + API).
        $this->actingAs($this->admin)->post(route('payments.store', $p), [
            'amount' => 1000, 'paid_at' => now()->toDateString(),
        ])->assertSessionHasErrors('amount');
        $this->withHeaders($this->token())
            ->postJson("/api/participants/{$p->id}/pay-off")
            ->assertUnprocessable();
    }

    public function test_reschedule_pertahankan_refund_historis_kursi_dan_validasi(): void
    {
        $p = $this->participant();
        $p->payments()->create(['amount' => 100000, 'paid_at' => now()->toDateString()]);
        SeatMap::forTrip($this->trip)->pickSeatsForParticipant($p, [3, 4]);
        $this->actingAs($this->admin)->post(route('participants.refund', $p), [
            'refund_amount' => 100000,
        ])->assertRedirect();

        $target = Trip::create([
            'name' => 'Trip Tujuan', 'departure_date' => now()->addDays(30)->toDateString(),
            'price_per_person' => 120000, 'seat_quota' => 10,
        ]);
        $past = Trip::create([
            'name' => 'Trip Lewat', 'departure_date' => now()->subDay()->toDateString(),
            'price_per_person' => 100000, 'seat_quota' => 10,
        ]);

        // Trip sama & trip sudah berangkat ditolak.
        $this->actingAs($this->admin)->post(route('participants.reschedule', $p), [
            'to_trip_id' => $this->trip->id,
        ])->assertSessionHasErrors('to_trip_id');
        $this->actingAs($this->admin)->post(route('participants.reschedule', $p), [
            'to_trip_id' => $past->id,
        ])->assertSessionHasErrors('to_trip_id');

        $this->actingAs($this->admin)->post(route('participants.reschedule', $p), [
            'to_trip_id' => $target->id,
        ])->assertRedirect(route('trips.show', $target));
        $fresh = $p->fresh();
        $this->assertSame($target->id, $fresh->trip_id);
        $this->assertFalse($fresh->isRefunded());
        // Refund historis dipertahankan: bayar 100rb sudah direfund
        // penuh, uang bersih 0, 2 pax x Rp120rb belum terbayar.
        $this->assertSame(100000, (int) $fresh->refund_amount);
        $this->assertSame(0, $fresh->netPaid());
        $this->assertSame(240000, $fresh->balance());
        $this->assertSame('Belum DP', $fresh->status());
        $this->assertSame('', $fresh->seatNumbers());
        $this->assertStringNotContainsString('Nomor kursi', $fresh->invoiceText());
        $this->assertSame(0, $target->fresh()->moneyIn());
    }

    public function test_get_api_daftar_peserta_tidak_menerbitkan_invoice(): void
    {
        $this->participant();
        $this->participant(['name' => 'Peserta Dua', 'whatsapp' => '081234567891']);
        $headers = $this->token();

        $this->withHeaders($headers)->getJson("/api/trips/{$this->trip->id}/participants")
            ->assertOk()
            ->assertJsonPath('data.0.invoice_number', null)
            ->assertJsonPath('data.0.invoice_issued', false)
            ->assertJsonPath('meta.total', 2);
        $this->assertSame(0, Participant::whereNotNull('invoice_no')->count());

        // Terbit eksplisit: audit log + pembuat tercatat.
        $p = Participant::first();
        $this->withHeaders($headers)->postJson("/api/participants/{$p->id}/invoice/issue")
            ->assertOk()->assertJsonPath('data.invoice_issued_by', 'Admin Uji');
        $this->assertDatabaseHas('audit_logs', ['action' => 'invoice.issued']);
    }

    public function test_soft_delete_restore_dan_hapus_permanen(): void
    {
        $p = $this->participant();
        $this->actingAs($this->admin)->delete(route('participants.destroy', $p))->assertRedirect();
        $this->assertSoftDeleted('participants', ['id' => $p->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'participant.deleted']);

        $this->actingAs($this->admin)->get(route('trash.index'))
            ->assertOk()->assertSee('Peserta Uji');
        $this->actingAs($this->admin)->post(route('trash.participants.restore', $p->id))
            ->assertRedirect();
        $this->assertNotSoftDeleted('participants', ['id' => $p->id]);

        $this->actingAs($this->admin)->delete(route('trips.destroy', $this->trip))->assertRedirect();
        $this->assertSoftDeleted('trips', ['id' => $this->trip->id]);
        $this->actingAs($this->admin)->post(route('trash.trips.restore', $this->trip->id))
            ->assertRedirect();
        $this->assertNotSoftDeleted('trips', ['id' => $this->trip->id]);

        $this->actingAs($this->admin)->delete(route('participants.destroy', $p))->assertRedirect();
        $this->actingAs($this->admin)->delete(route('trash.participants.forceDelete', $p->id))
            ->assertRedirect();
        $this->assertDatabaseMissing('participants', ['id' => $p->id]);
    }

    public function test_kuota_kursi_ditegakkan_dan_batas_pax(): void
    {
        // Kuota 5: tambah 4 lalu 2 lagi = overbooking ditolak.
        $this->actingAs($this->admin)->post(route('participants.store', $this->trip), [
            'name' => 'Rombongan A', 'whatsapp' => '081200000001', 'pax' => 4,
        ])->assertRedirect();
        $this->actingAs($this->admin)->post(route('participants.store', $this->trip), [
            'name' => 'Rombongan B', 'whatsapp' => '081200000002', 'pax' => 2,
        ])->assertSessionHasErrors('pax');
        $this->assertSame(1, Participant::count());

        // Pax di atas batas atas ditolak; WA tidak valid ditolak.
        $this->actingAs($this->admin)->post(route('participants.store', $this->trip), [
            'name' => 'Terlalu Banyak', 'whatsapp' => '081200000003', 'pax' => 101,
        ])->assertSessionHasErrors('pax');
        $this->actingAs($this->admin)->post(route('participants.store', $this->trip), [
            'name' => 'WA Salah', 'whatsapp' => '12345', 'pax' => 1,
        ])->assertSessionHasErrors('whatsapp');

        // Kuota trip tidak bisa dikecilkan di bawah kursi terpakai.
        $this->actingAs($this->admin)->put(route('trips.update', $this->trip), [
            'name' => $this->trip->name, 'departure_date' => $this->trip->departure_date->toDateString(),
            'price_per_person' => 100000, 'seat_quota' => 3,
        ])->assertSessionHasErrors('seat_quota');
    }

    public function test_batas_uang_snapshot_harga_dan_pax(): void
    {
        $p = $this->participant(); // tagihan 200.000
        // Bayar melebihi sisa & tanggal masa depan ditolak.
        $this->actingAs($this->admin)->post(route('payments.store', $p), [
            'amount' => 200001, 'paid_at' => now()->toDateString(),
        ])->assertSessionHasErrors('amount');
        $this->actingAs($this->admin)->post(route('payments.store', $p), [
            'amount' => 1000, 'paid_at' => now()->addDay()->toDateString(),
        ])->assertSessionHasErrors('paid_at');

        $p->payments()->create(['amount' => 150000, 'paid_at' => now()->toDateString()]);
        // Pax dikecilkan sampai tagihan < terbayar ditolak.
        $this->actingAs($this->admin)->put(route('participants.update', $p), [
            'name' => $p->name, 'whatsapp' => $p->whatsapp, 'pax' => 1,
        ])->assertSessionHasErrors('pax');

        // Snapshot harga invoice: edit harga trip tidak mengubahnya.
        $p->issueInvoice('Admin Uji');
        $this->trip->update(['price_per_person' => 999000]);
        $this->assertSame(200000, $p->fresh()->totalDue());
        $this->assertSame(100000, $p->fresh()->pricePerPerson());
    }

    public function test_denah_guard_pax_refund_timpa_dan_fasilitas_kosong(): void
    {
        $map = SeatMap::forTrip($this->trip);
        $this->assertSame([], $map->facilityList());

        $p = $this->participant(); // pax 2
        $map->assignSeat(1, ['participant_id' => $p->id]);
        $map->assignSeat(2, ['participant_id' => $p->id]);
        // Kursi ketiga melebihi pax ditolak.
        try {
            $map->assignSeat(3, ['participant_id' => $p->id]);
            $this->fail('assign melebihi pax seharusnya ditolak');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->addToAssertionCount(1);
        }
        // Menimpa kursi orang lain tanpa konfirmasi ditolak.
        $other = $this->participant(['name' => 'Orang Lain', 'whatsapp' => '081200000009', 'pax' => 1]);
        try {
            $map->assignSeat(1, ['participant_id' => $other->id]);
            $this->fail('timpa kursi tanpa konfirmasi seharusnya ditolak');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->addToAssertionCount(1);
        }
        $map->assignSeat(1, ['participant_id' => $other->id, 'confirm_overwrite' => true]);
        $this->assertSame('Orang Lain', $map->fresh('assignments.participant')->assignmentFor(1)->displayName());

        // Peserta refund tidak bisa ditempatkan.
        $other->update(['booking_status' => 'refund']);
        try {
            $map->assignSeat(5, ['participant_id' => $other->id]);
            $this->fail('peserta refund seharusnya ditolak di denah');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_dashboard_invoice_harga_nol_dan_uang_masuk_bersih(): void
    {
        $freeTrip = Trip::create([
            'name' => 'Trip Gratis', 'departure_date' => now()->addDays(3)->toDateString(),
            'price_per_person' => 0, 'seat_quota' => 10,
        ]);
        $free = $freeTrip->participants()->create([
            'name' => 'Peserta Gratis', 'whatsapp' => '081200000010', 'pax' => 1,
        ]);
        $this->assertSame('Lunas', $free->fresh()->status());
        $this->assertSame('lunas', InvoiceDashboard::statusOf($free->fresh()));

        $paid = $this->participant();
        $paid->payments()->create(['amount' => 200000, 'paid_at' => now()->toDateString()]);
        $refunded = $this->participant(['name' => 'Refund Saja', 'whatsapp' => '081200000011', 'pax' => 1]);
        $refunded->payments()->create(['amount' => 100000, 'paid_at' => now()->toDateString()]);
        $refunded->update(['booking_status' => 'refund', 'refund_amount' => 80000]);

        $summary = InvoiceDashboard::summaryFor($this->trip->id);
        $this->assertSame(220000, $summary['money_in']); // 300.000 bayar - 80.000 refund
        $paginator = InvoiceDashboard::paginate($this->trip->id, null, null, 1, 1);
        $this->assertSame(1, $paginator->count());
        $this->assertSame(1, $paginator->total()); // refund tidak ikut daftar
    }

    public function test_reminder_dibersihkan_setelah_lunas_dan_per_admin(): void
    {
        $otherAdmin = User::factory()->create(['name' => 'Admin Lain']);
        $soon = Trip::create([
            'name' => 'Trip Dekat', 'departure_date' => now()->addDays(3)->toDateString(),
            'price_per_person' => 100000, 'seat_quota' => 10,
        ]);
        $p = $soon->participants()->create([
            'name' => 'Belum Lunas', 'whatsapp' => '081200000012', 'pax' => 1,
        ]);
        AdminNotification::syncReminders(force: true);
        // Satu reminder per admin.
        $this->assertSame(2, AdminNotification::where('type', 'reminder_h5')
            ->where('participant_id', $p->id)->count());
        $this->assertSame(1, AdminNotification::where('type', 'reminder_h5')
            ->where('user_id', $otherAdmin->id)->count());

        // Lunasi lewat web: reminder dibersihkan.
        $this->actingAs($this->admin)->post(route('payments.payOff', $p))->assertRedirect();
        $this->assertSame(0, AdminNotification::where('type', 'reminder_h5')
            ->where('participant_id', $p->id)->count());
    }

    public function test_import_wa_keluarga_refund_lama_dan_audit(): void
    {
        $refund = $this->participant(['name' => 'Keluarga Satu', 'whatsapp' => '081200000020', 'pax' => 1]);
        $refund->update(['booking_status' => 'refund', 'refund_amount' => 0]);
        $headers = $this->token();

        $response = $this->withHeaders($headers)->postJson('/api/import', [
            'trip_id' => $this->trip->id,
            'rows' => [
                // Daftar ulang setelah refund: boleh.
                ['name' => 'Keluarga Satu', 'whatsapp' => '081200000020', 'pax' => 1],
                // WA sama, nama beda (keluarga): boleh.
                ['name' => 'Keluarga Dua', 'whatsapp' => '081200000020', 'pax' => 1],
                // Duplikat persis di file: dilewati.
                ['name' => 'Keluarga Dua', 'whatsapp' => '+6281200000020', 'pax' => 1],
                // Pax melebihi batas: validasi request menolak seluruhnya,
                // jadi baris ini memakai nama terlalu panjang untuk jalur import.
                ['name' => str_repeat('A', 151), 'whatsapp' => '081200000021', 'pax' => 1],
            ],
        ]);
        // Nama >150 ditolak validasi API (422) — import aman tidak masuk sebagian diam-diam.
        $response->assertUnprocessable();

        $this->withHeaders($headers)->postJson('/api/import', [
            'trip_id' => $this->trip->id,
            'rows' => [
                ['name' => 'Keluarga Satu', 'whatsapp' => '081200000020', 'pax' => 1],
                ['name' => 'Keluarga Dua', 'whatsapp' => '081200000020', 'pax' => 1],
                ['name' => 'Keluarga Dua', 'whatsapp' => '+6281200000020', 'pax' => 1],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.imported', 2)
            ->assertJsonPath('data.skipped', 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'participants.imported']);
    }

    public function test_audit_login_gagal_sukses_dan_pruning(): void
    {
        $this->admin->update(['username' => 'adminuji', 'password' => bcrypt('rahasia-uji')]);
        $this->post('/login', ['username' => 'adminuji', 'password' => 'salah'])
            ->assertSessionHasErrors('username');
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login_failed']);
        $this->post('/login', ['username' => 'adminuji', 'password' => 'rahasia-uji'])
            ->assertRedirect();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login']);

        AuditLog::forceCreate([
            'action' => 'uji.lama', 'summary' => 'lama',
            'created_at' => now()->subDays(AuditLog::RETENTION_DAYS + 1),
        ]);
        $this->assertGreaterThanOrEqual(1, AuditLog::prune());
        $this->assertDatabaseMissing('audit_logs', ['action' => 'uji.lama']);
    }

    public function test_ttd_default_privat_signed_url(): void
    {
        $default = \App\Models\InvoiceSigner::defaultSigner();
        $syntheticPath = \App\Models\InvoiceSigner::storeSignature(\Illuminate\Http\UploadedFile::fake()->image('ttd-uji.png', 30, 30));
        $default->update(['signature_path' => $syntheticPath]);
        $p = $this->participant();
        $p->issueInvoice('Admin Uji');
        $url = $p->fresh()->invoiceSignatureUrl();
        $this->assertNotNull($url);
        $this->assertStringContainsString('/tanda-tangan/', $url);
        $this->assertStringContainsString('signature=', $url);
        $this->assertStringNotContainsString('images/tanda-tangan-syifa.jpg', $url);
        // Tanpa tanda tangan tidak bisa diakses.
        $this->get('/tanda-tangan/'.$p->fresh()->invoice_signer_id)->assertForbidden();
        $this->get($url)->assertOk();
        $this->assertFileDoesNotExist(public_path('images/tanda-tangan-syifa.jpg'));
        @unlink(storage_path('app/'.$syntheticPath));
    }

    public function test_backup_terenkripsi_termasuk_file_dan_restore(): void
    {
        $p = $this->participant();
        $p->payments()->create(['amount' => 50000, 'paid_at' => now()->toDateString()]);
        // Foto trip dummy di lokasi publik upload.
        File::ensureDirectoryExists(public_path('images/trips'));
        $photo = public_path('images/trips/uji-backup.jpg');
        $synthetic = \Illuminate\Http\UploadedFile::fake()->image('uji-backup.jpg', 20, 20);
        File::put($photo, File::get($synthetic->getPathname()));
        $this->trip->update(['photo_path' => 'images/trips/uji-backup.jpg']);

        $path = DatabaseBackup::create();
        try {
            $this->assertTrue(DatabaseBackup::verify($path));
            $payload = DatabaseBackup::read($path);
            $this->assertSame('Peserta Uji', $payload['data']['participants'][0]['name']);
            $this->assertNotEmpty($payload['files']);
            $this->assertSame('images/trips/uji-backup.jpg', $payload['files'][0]['path']);
            if (config('app.key')) {
                $this->assertStringEndsWith('.json.enc', $path);
                $this->assertStringNotContainsString('Peserta Uji', File::get($path));
            }

            $p->update(['name' => 'Berubah']);
            File::delete($photo);
            $result = DatabaseBackup::restore($path);
            $this->assertSame('Peserta Uji', Participant::first()->name);
            $this->assertGreaterThanOrEqual(1, $result['files']);
            $this->assertFileExists($photo);
        } finally {
            @unlink($path);
            @unlink($path.'.sha256');
            @unlink($path.'.meta.json');
            @unlink($photo);
        }
    }

    public function test_idempotency_api_pembayaran_dan_import(): void
    {
        $p = $this->participant();
        $headers = $this->token() + ['Idempotency-Key' => 'bayar-uji-1'];
        $first = $this->withHeaders($headers)->postJson("/api/participants/{$p->id}/payments", [
            'amount' => 50000, 'paid_at' => now()->toDateString(),
        ])->assertCreated();
        $second = $this->withHeaders($headers)->postJson("/api/participants/{$p->id}/payments", [
            'amount' => 50000, 'paid_at' => now()->toDateString(),
        ])->assertCreated()->assertHeader('Idempotent-Replay', 'true');
        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, $p->payments()->count());

        // Kunci sama isi beda ditolak.
        $this->withHeaders($headers)->postJson("/api/participants/{$p->id}/payments", [
            'amount' => 60000, 'paid_at' => now()->toDateString(),
        ])->assertStatus(409);

        $importHeaders = $this->token() + ['Idempotency-Key' => 'import-uji-1'];
        $payload = ['trip_id' => $this->trip->id, 'rows' => [
            ['name' => 'Import Sekali', 'whatsapp' => '081200000030', 'pax' => 1],
        ]];
        $this->withHeaders($importHeaders)->postJson('/api/import', $payload)->assertCreated();
        $this->withHeaders($importHeaders)->postJson('/api/import', $payload)
            ->assertCreated()->assertHeader('Idempotent-Replay', 'true');
        $this->assertSame(1, Participant::where('name', 'Import Sekali')->count());
    }

    public function test_duplikat_manual_dan_exif_dibersihkan(): void
    {
        $this->participant();
        // Nama + WA sama persis ditolak; WA sama nama beda boleh.
        $this->actingAs($this->admin)->post(route('participants.store', $this->trip), [
            'name' => 'Peserta Uji', 'whatsapp' => '+6281234567890', 'pax' => 1,
        ])->assertSessionHasErrors('whatsapp');
        $this->actingAs($this->admin)->post(route('participants.store', $this->trip), [
            'name' => 'Keluarga Peserta', 'whatsapp' => '081234567890', 'pax' => 1,
        ])->assertRedirect();

        // JPEG dengan segmen EXIF: metadata dibuang, struktur tetap.
        $jpeg = "\xFF\xD8\xFF\xE1".pack('n', 10)."Exif\0\0ab"
            ."\xFF\xDA".pack('n', 4)."xy\xFF\xD9";
        $clean = SecureImageUpload::stripMetadata($jpeg, 'image/jpeg');
        $this->assertNotNull($clean);
        $this->assertStringNotContainsString('Exif', $clean);
    }

    public function test_header_keamanan_csp_dan_noindex_login(): void
    {
        $response = $this->get('/login')->assertOk();
        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
        $response->assertSee('name="robots" content="noindex, nofollow"', false);
    }

    public function test_daftar_dan_cabut_token_aktif(): void
    {
        [$tokenModel, $plain] = ApiToken::issue($this->admin, 'HP Uji');
        $headers = ['Authorization' => 'Bearer '.$plain];
        $this->withHeaders($headers)->getJson('/api/tokens')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'HP Uji')
            ->assertJsonPath('data.0.is_current', true);

        [, $plain2] = ApiToken::issue($this->admin, 'HP Kedua');
        $this->withHeaders($headers)->postJson('/api/tokens/revoke-others')
            ->assertOk()->assertJsonPath('data.revoked', 1);
        $this->withHeaders(['Authorization' => 'Bearer '.$plain2])
            ->getJson('/api/me')->assertUnauthorized();

        $this->actingAs($this->admin)->get(route('api-tokens.index'))
            ->assertOk()->assertSee('HP Uji');
        $this->actingAs($this->admin)->delete(route('api-tokens.destroy', $tokenModel->id))
            ->assertRedirect();
        $this->assertDatabaseMissing('api_tokens', ['id' => $tokenModel->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'api_token.revoked']);
    }

    public function test_link_denah_publik_kedaluwarsa(): void
    {
        $map = SeatMap::forTrip($this->trip);
        $this->get($map->shareUrl())->assertOk();
        $map->update(['share_expires_at' => now()->subDay()]);
        $this->get(route('seat-maps.public', $map->share_token))->assertStatus(410);
    }
}
