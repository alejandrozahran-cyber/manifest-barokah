<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\InvoiceSigner;
use App\Models\Trip;
use App\Models\User;
use App\Support\DatabaseBackup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Tes endpoint API parity web <-> APK (hapus trip/peserta, refund,
 * reschedule, pelunasan, hapus pembayaran, terbitkan invoice, profil
 * penanda tangan, backup list/download, laporan trip, export manifest,
 * template import, audit log, ganti password).
 * Database testing :memory: — tidak menyentuh data utama.
 */
class ApiParityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create([
            'name' => 'Admin Uji',
            'email' => 'admin@barokah.test',
            'password' => Hash::make('password-admin-uji'),
        ]);
    }

    private function token(): string
    {
        return $this->postJson('/api/login', [
            'email' => 'admin@barokah.test',
            'password' => 'password-admin-uji',
        ])->assertOk()->json('token');
    }

    private function auth(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }

    private function trip(array $attrs = []): Trip
    {
        return Trip::create(array_merge([
            'name' => 'Open Trip Dufan Ancol',
            'departure_date' => '2027-01-17',
            'price_per_person' => 100000,
            'seat_quota' => 10,
        ], $attrs));
    }

    public function test_endpoint_baru_wajib_token(): void
    {
        $trip = $this->trip();
        $participant = $trip->participants()->create([
            'name' => 'Peserta Uji', 'whatsapp' => '081234567890', 'pax' => 1,
        ]);

        $this->deleteJson("/api/trips/{$trip->id}")->assertUnauthorized();
        $this->putJson("/api/participants/{$participant->id}", [])->assertUnauthorized();
        $this->deleteJson("/api/participants/{$participant->id}")->assertUnauthorized();
        $this->postJson("/api/participants/{$participant->id}/refund", [])->assertUnauthorized();
        $this->postJson("/api/participants/{$participant->id}/reschedule", [])->assertUnauthorized();
        $this->postJson("/api/participants/{$participant->id}/pay-off")->assertUnauthorized();
        $this->deleteJson('/api/payments/1')->assertUnauthorized();
        $this->postJson("/api/participants/{$participant->id}/invoice/issue")->assertUnauthorized();
        $this->putJson('/api/invoice-signers/1', [])->assertUnauthorized();
        $this->deleteJson('/api/invoice-signers/1')->assertUnauthorized();
        $this->postJson('/api/invoice-signers/1/default')->assertUnauthorized();
        $this->getJson('/api/backups')->assertUnauthorized();
        $this->getJson('/api/backups/apa-saja.json/download')->assertUnauthorized();
        $this->getJson("/api/trips/{$trip->id}/report")->assertUnauthorized();
        $this->getJson("/api/trips/{$trip->id}/manifest.csv")->assertUnauthorized();
        $this->getJson('/api/audit-log')->assertUnauthorized();
        $this->postJson('/api/change-password', [])->assertUnauthorized();
        $this->getJson("/api/trips/{$trip->id}/import/template")->assertUnauthorized();

        $this->assertDatabaseHas('trips', ['id' => $trip->id]);
        $this->assertDatabaseHas('participants', ['id' => $participant->id]);
    }

    public function test_hapus_trip_cascade_dan_audit(): void
    {
        $token = $this->token();
        $trip = $this->trip();
        $participant = $trip->participants()->create([
            'name' => 'Peserta Uji', 'whatsapp' => '081234567890', 'pax' => 2,
        ]);
        $participant->payments()->create(['amount' => 50000, 'paid_at' => '2027-01-01']);

        $this->withHeaders($this->auth($token))
            ->deleteJson("/api/trips/{$trip->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $trip->id)
            ->assertJsonPath('data.participants_count', 1)
            ->assertJsonPath('message', 'Trip dihapus (masuk Sampah, bisa dipulihkan).');

        // Soft-delete: baris tetap ada dengan deleted_at, tidak tampil lagi.
        $this->assertSoftDeleted('trips', ['id' => $trip->id]);
        $this->assertSame(0, Trip::count());
        $this->assertDatabaseHas('participants', ['id' => $participant->id]);
        $this->assertDatabaseHas('payments', ['participant_id' => $participant->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'trip.deleted', 'user_name' => 'Admin Uji',
        ]);

        $this->withHeaders($this->auth($token))
            ->deleteJson('/api/trips/999999')->assertNotFound();
    }

    public function test_edit_dan_hapus_peserta(): void
    {
        $token = $this->token();
        $trip = $this->trip();
        $participant = $trip->participants()->create([
            'name' => 'Nama Lama', 'whatsapp' => '081234567890', 'pax' => 1,
            'lead_source' => 'Instagram',
        ]);

        // Validasi sama web: field wajib tidak boleh kosong, lead_source
        // harus salah satu sumber yang dikenal.
        $this->withHeaders($this->auth($token))
            ->putJson("/api/participants/{$participant->id}", [
                'name' => '', 'whatsapp' => '0812', 'pax' => 0, 'lead_source' => 'Radio',
            ])->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'pax', 'lead_source']);

        $this->withHeaders($this->auth($token))
            ->putJson("/api/participants/{$participant->id}", [
                'name' => 'Nama Baru', 'whatsapp' => '081298765432', 'pax' => 3,
                'meeting_point' => 'Bundaran Sukaraja', 'lead_source' => 'TikTok',
            ])->assertOk()
            ->assertJsonPath('data.name', 'Nama Baru')
            ->assertJsonPath('data.pax', 3)
            ->assertJsonPath('data.total_due', 300000)
            ->assertJsonPath('message', 'Data peserta diperbarui.');
        $this->assertDatabaseHas('audit_logs', ['action' => 'participant.updated']);

        $this->withHeaders($this->auth($token))
            ->deleteJson("/api/participants/{$participant->id}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Nama Baru')
            ->assertJsonPath('message', 'Peserta dihapus dari manifest (masuk Sampah, bisa dipulihkan).');
        $this->assertSoftDeleted('participants', ['id' => $participant->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'participant.deleted']);
    }

    public function test_refund_dan_reschedule(): void
    {
        $token = $this->token();
        $trip = $this->trip();
        $other = $this->trip(['name' => 'Trip Tujuan', 'departure_date' => '2027-02-01']);
        $refund = $trip->participants()->create([
            'name' => 'Batal Ikut', 'whatsapp' => '081200000001', 'pax' => 1,
        ]);
        $refund->payments()->create(['amount' => 100000, 'paid_at' => '2027-01-01']);
        $pindah = $trip->participants()->create([
            'name' => 'Pindah Tanggal', 'whatsapp' => '081200000002', 'pax' => 2,
        ]);

        $this->withHeaders($this->auth($token))
            ->postJson("/api/participants/{$refund->id}/refund", ['refund_amount' => -1])
            ->assertUnprocessable();

        $this->withHeaders($this->auth($token))
            ->postJson("/api/participants/{$refund->id}/refund", [
                'refund_amount' => 80000, 'refund_note' => 'Batal',
            ])->assertOk()
            ->assertJsonPath('data.status', 'Refund')
            ->assertJsonPath('data.booking_status', 'refund')
            ->assertJsonPath('data.refund_amount', 80000)
            ->assertJsonMissingPath('data.checked_in_at')
            ->assertJsonPath('data.balance', 0);
        $this->assertDatabaseHas('participant_histories', [
            'participant_id' => $refund->id, 'type' => 'refund', 'amount' => 80000,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'participant.refund', 'user_name' => 'Admin Uji',
        ]);

        $this->withHeaders($this->auth($token))
            ->postJson("/api/participants/{$pindah->id}/reschedule", ['to_trip_id' => 999999])
            ->assertUnprocessable();

        $this->withHeaders($this->auth($token))
            ->postJson("/api/participants/{$pindah->id}/reschedule", [
                'to_trip_id' => $other->id, 'note' => 'Pindah tanggal',
            ])->assertOk()
            ->assertJsonPath('data.trip_id', $other->id)
            ->assertJsonPath('data.booking_status', 'aktif')
            ->assertJsonMissingPath('data.checked_in_at');
        $this->assertDatabaseHas('participant_histories', [
            'participant_id' => $pindah->id, 'type' => 'reschedule',
            'from_trip_id' => $trip->id, 'to_trip_id' => $other->id,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'participant.reschedule']);
    }

    public function test_pay_off_dan_hapus_pembayaran(): void
    {
        $token = $this->token();
        $trip = $this->trip();
        $participant = $trip->participants()->create([
            'name' => 'Peserta Uji', 'whatsapp' => '081234567890', 'pax' => 2,
        ]);
        $dp = $participant->payments()->create(['amount' => 50000, 'paid_at' => '2027-01-01']);

        $response = $this->withHeaders($this->auth($token))
            ->postJson("/api/participants/{$participant->id}/pay-off")
            ->assertCreated()
            ->assertJsonPath('data.already_paid_off', false)
            ->assertJsonPath('data.payment.amount', 150000)
            ->assertJsonPath('data.payment.note', 'Pelunasan sekaligus')
            ->assertJsonPath('data.participant.status', 'Lunas')
            ->assertJsonPath('message', 'Peserta Uji sekarang LUNAS.');
        $payOffId = $response->json('data.payment.id');
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.pay_off']);

        // Sudah lunas: tidak membuat pembayaran baru.
        $this->withHeaders($this->auth($token))
            ->postJson("/api/participants/{$participant->id}/pay-off")
            ->assertOk()
            ->assertJsonPath('data.already_paid_off', true)
            ->assertJsonPath('data.payment', null)
            ->assertJsonPath('message', 'Peserta Uji sudah lunas.');
        $this->assertSame(2, $participant->payments()->count());

        // Hapus catatan pelunasan: status kembali Sudah DP.
        $this->withHeaders($this->auth($token))
            ->deleteJson("/api/payments/{$payOffId}")
            ->assertOk()
            ->assertJsonPath('data.payment.id', $payOffId)
            ->assertJsonPath('data.participant.status', 'Sudah DP')
            ->assertJsonPath('data.participant.balance', 150000)
            ->assertJsonPath('message', 'Catatan pembayaran dihapus.');
        $this->assertDatabaseMissing('payments', ['id' => $payOffId]);
        $this->assertDatabaseHas('payments', ['id' => $dp->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.deleted']);
    }

    public function test_terbitkan_invoice_idempotent(): void
    {
        $token = $this->token();
        $trip = $this->trip();
        $participant = $trip->participants()->create([
            'name' => 'Peserta Uji', 'whatsapp' => '081234567890', 'pax' => 1,
        ]);
        $this->assertNull($participant->invoice_no);

        $first = $this->withHeaders($this->auth($token))
            ->postJson("/api/participants/{$participant->id}/invoice/issue")
            ->assertOk()
            ->assertJsonPath('data.already_issued', false)
            ->assertJsonPath('data.invoice_issued_by', 'Admin Uji')
            ->assertJsonStructure(['data' => ['invoice_number', 'invoice_text', 'invoice_link', 'participant'], 'message']);
        $number = $first->json('data.invoice_number');
        $this->assertMatchesRegularExpression('/^\d{11}$/', $number);

        $this->withHeaders($this->auth($token))
            ->postJson("/api/participants/{$participant->id}/invoice/issue")
            ->assertOk()
            ->assertJsonPath('data.already_issued', true)
            ->assertJsonPath('data.invoice_number', $number);

        $this->assertSame(1, AuditLog::where('action', 'invoice.issued')->count());
    }

    public function test_profil_penanda_tangan_update_default_delete(): void
    {
        $token = $this->token();

        $a = $this->withHeaders($this->auth($token))->postJson('/api/invoice-signers', [
            'name' => 'Penanda A', 'is_default' => true,
        ])->assertCreated()->json('data.id');
        $b = $this->withHeaders($this->auth($token))->postJson('/api/invoice-signers', [
            'name' => 'Penanda B',
        ])->assertCreated()->json('data.id');

        $this->withHeaders($this->auth($token))
            ->putJson("/api/invoice-signers/{$b}", ['name' => ''])
            ->assertUnprocessable();

        $this->withHeaders($this->auth($token))
            ->putJson("/api/invoice-signers/{$b}", ['name' => 'Penanda B Baru'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Penanda B Baru')
            ->assertJsonPath('data.is_default', false);
        $this->assertDatabaseHas('audit_logs', ['action' => 'invoice_signer.updated']);

        // Ganti gambar TTD lewat multipart POST + _method=PUT.
        $this->withHeaders($this->auth($token))
            ->post("/api/invoice-signers/{$b}", [
                '_method' => 'PUT',
                'name' => 'Penanda B Baru',
                'signature' => UploadedFile::fake()->image('ttd.png', 120, 60),
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.signature_url', fn ($v) => is_string($v) && $v !== '');
        $signaturePath = InvoiceSigner::find($b)->signature_path;
        $this->assertNotNull($signaturePath);

        $this->withHeaders($this->auth($token))
            ->postJson("/api/invoice-signers/{$b}/default")
            ->assertOk()
            ->assertJsonPath('data.is_default', true);
        $this->assertFalse((bool) InvoiceSigner::find($a)->is_default);
        $this->assertDatabaseHas('audit_logs', ['action' => 'invoice_signer.default']);

        // Hapus yang default: profil default bawaan dipastikan ada lagi,
        // file TTD upload-an ikut terhapus.
        $this->withHeaders($this->auth($token))
            ->deleteJson("/api/invoice-signers/{$b}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Penanda B Baru');
        $this->assertDatabaseMissing('invoice_signers', ['id' => $b]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'invoice_signer.deleted']);
        $this->assertNotNull(InvoiceSigner::where('is_default', true)->first());
        $this->assertFileDoesNotExist(storage_path('app/'.$signaturePath));

        $this->withHeaders($this->auth($token))
            ->deleteJson("/api/invoice-signers/{$a}")->assertOk();
        $this->assertDatabaseMissing('invoice_signers', ['id' => $a]);
    }

    public function test_backup_list_download_dan_checksum(): void
    {
        $token = $this->token();
        $created = $this->withHeaders($this->auth($token))
            ->postJson('/api/backups')
            ->assertCreated()
            ->assertJsonStructure(['data' => ['name', 'size', 'sha256'], 'message']);
        $name = $created->json('data.name');
        $path = DatabaseBackup::directory().'/'.$name;

        try {
            $list = $this->withHeaders($this->auth($token))
                ->getJson('/api/backups')->assertOk()
                ->assertJsonStructure(['data', 'message']);
            $row = collect($list->json('data'))->firstWhere('name', $name);
            $this->assertNotNull($row);
            $this->assertArrayHasKey('download_url', $row);
            $this->assertArrayHasKey('modified_at', $row);
            $this->assertSame($created->json('data.sha256'), $row['sha256']);

            $this->withHeaders($this->auth($token))
                ->get('/api/backups/'.rawurlencode($name).'/download')
                ->assertOk()->assertDownload($name);
            $this->assertDatabaseHas('audit_logs', [
                'action' => 'backup.downloaded', 'user_name' => 'Admin Uji',
            ]);

            // File pendamping dan file tidak ada -> 404 JSON.
            $this->withHeaders($this->auth($token))
                ->getJson('/api/backups/'.rawurlencode($name.'.sha256').'/download')
                ->assertNotFound();
            $this->withHeaders($this->auth($token))
                ->getJson('/api/backups/tidak-ada.json/download')
                ->assertNotFound();

            // Checksum rusak -> 422, file tidak dikirim.
            File::append($path, 'rusak');
            $this->withHeaders($this->auth($token))
                ->getJson('/api/backups/'.rawurlencode($name).'/download')
                ->assertStatus(422)
                ->assertJsonPath('message', fn ($v) => str_contains($v, 'TIDAK cocok'));
        } finally {
            File::delete([$path, $path.'.sha256', $path.'.meta.json']);
        }
    }

    public function test_laporan_trip_lengkap_dan_export_manifest(): void
    {
        $token = $this->token();
        $trip = $this->trip();

        $lunas = $trip->participants()->create([
            'name' => 'Sudah Lunas', 'whatsapp' => '081200000001', 'pax' => 2,
            'lead_source' => 'Instagram',
        ]);
        $lunas->payments()->create(['amount' => 200000, 'paid_at' => '2027-01-01']);
        $dp = $trip->participants()->create([
            'name' => '=Rumus', 'whatsapp' => '081200000002', 'pax' => 1,
            'lead_source' => 'TikTok',
        ]);
        $dp->payments()->create(['amount' => 50000, 'paid_at' => '2027-01-01']);
        $trip->participants()->create([
            'name' => 'Belum DP', 'whatsapp' => '081200000003', 'pax' => 3,
            'lead_source' => 'WhatsApp',
        ]);
        $refund = $trip->participants()->create([
            'name' => 'Refund', 'whatsapp' => '081200000004', 'pax' => 1,
            'lead_source' => 'Facebook', 'booking_status' => 'refund',
            'refund_amount' => 80000,
        ]);
        $refund->payments()->create(['amount' => 100000, 'paid_at' => '2027-01-01']);

        $report = $this->withHeaders($this->auth($token))
            ->getJson("/api/trips/{$trip->id}/report")
            ->assertOk()
            ->assertJsonPath('data.summary.participants_count', 4)
            ->assertJsonPath('data.summary.active_participants_count', 3)
            ->assertJsonPath('data.summary.refund_participants_count', 1)
            ->assertJsonPath('data.summary.pax', 6)
            ->assertJsonPath('data.summary.pax_total', 7)
            ->assertJsonPath('data.summary.seats_left', 4)
            ->assertJsonPath('data.summary.total_bill', 600000)
            ->assertJsonPath('data.summary.gross_paid', 350000)
            ->assertJsonPath('data.summary.refund_total', 80000)
            ->assertJsonPath('data.summary.money_in', 270000)
            ->assertJsonPath('data.summary.money_outstanding', 350000)
            ->assertJsonMissingPath('data.summary.checked_in_count')
            ->assertJsonMissingPath('data.summary.not_checked_in_count')
            ->assertJsonMissingPath('data.participants.0.checked_in_at')
            ->assertJsonPath('data.status_counts.Belum DP', 1)
            ->assertJsonPath('data.status_counts.Sudah DP', 1)
            ->assertJsonPath('data.status_counts.Lunas', 1)
            ->assertJsonPath('data.status_counts.Refund', 1)
            ->assertJsonCount(4, 'data.participants');
        $bySource = collect($report->json('data.lead_sources'))->keyBy('source');
        $this->assertSame(200000, $bySource['Instagram']['money_in']);
        $this->assertSame(2, $bySource['Instagram']['pax']);
        $this->assertSame(50000, $bySource['TikTok']['money_in']);
        $this->assertSame(20000, $bySource['Facebook']['money_in']);
        $this->assertSame(0, $bySource['Facebook']['pax']);
        $this->assertStringContainsString('LAPORAN BAROKAH MANIFEST', $report->json('data.report_text'));
        $this->assertStringContainsString('Uang masuk: Rp270.000', $report->json('data.report_text'));
        $this->assertStringNotContainsString('Check-in', $report->json('data.report_text'));

        // Laporan tidak menerbitkan invoice peserta.
        $this->assertSame(0, $trip->participants()->whereNotNull('invoice_no')->count());

        // Export JSON = isi laporan yang sama.
        $this->withHeaders($this->auth($token))
            ->getJson("/api/trips/{$trip->id}/manifest.json")
            ->assertOk()
            ->assertJsonPath('data.summary.money_in', 270000);

        // Export CSV: kolom web + BOM + anti formula-injection.
        $csv = $this->withHeaders($this->auth($token))
            ->get("/api/trips/{$trip->id}/manifest.csv")
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $content = $csv->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString('Nama,WhatsApp,"Jumlah Orang"', $content);
        $this->assertStringContainsString("'=Rumus", $content);
        $this->assertStringNotContainsString('Check-in', $content);
        $this->assertStringContainsString('Refund', $content);
    }

    public function test_template_import_csv(): void
    {
        $token = $this->token();
        $trip = $this->trip();

        $response = $this->withHeaders($this->auth($token))
            ->get("/api/trips/{$trip->id}/import/template")
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertDownload('template-import-peserta.csv');
        $content = $response->streamedContent();
        $this->assertStringContainsString('nama,whatsapp,jumlah,titik_kumpul,sumber_lead', $content);
        $this->assertStringContainsString('"Contoh Nama",081234567890,2,"Bundaran Sukaraja",Instagram', $content);
    }

    public function test_audit_log_list_filter_dan_pagination(): void
    {
        $token = $this->token();
        $trip = $this->trip();
        $participant = $trip->participants()->create([
            'name' => 'Peserta Uji', 'whatsapp' => '081234567890', 'pax' => 1,
        ]);
        $this->withHeaders($this->auth($token))
            ->postJson("/api/participants/{$participant->id}/pay-off")->assertCreated();

        $this->withHeaders($this->auth($token))
            ->getJson('/api/audit-log?action=payment.pay_off')
            ->assertOk()
            ->assertJsonPath('data.0.action', 'payment.pay_off')
            ->assertJsonPath('data.0.user_name', 'Admin Uji')
            ->assertJsonPath('data.0.subject_type', 'Payment')
            ->assertJsonStructure(['data', 'meta' => ['current_page', 'per_page', 'total', 'last_page'], 'message']);

        $this->withHeaders($this->auth($token))
            ->getJson('/api/audit-log?per_page=101')->assertUnprocessable();
        $this->withHeaders($this->auth($token))
            ->getJson('/api/audit-log?action=tidak.ada')
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_ganti_password_mencabut_token(): void
    {
        $token = $this->token();

        $this->withHeaders($this->auth($token))->postJson('/api/change-password', [
            'current_password' => 'password-salah',
            'password' => 'password-baru-uji',
            'password_confirmation' => 'password-baru-uji',
        ])->assertUnprocessable()->assertJsonValidationErrors(['current_password']);

        $this->withHeaders($this->auth($token))->postJson('/api/change-password', [
            'current_password' => 'password-admin-uji',
            'password' => 'password-admin-uji',
            'password_confirmation' => 'password-admin-uji',
        ])->assertUnprocessable()->assertJsonValidationErrors(['password']);

        $this->withHeaders($this->auth($token))->postJson('/api/change-password', [
            'current_password' => 'password-admin-uji',
            'password' => 'pendek',
            'password_confirmation' => 'pendek',
        ])->assertUnprocessable()->assertJsonValidationErrors(['password']);

        $this->withHeaders($this->auth($token))->postJson('/api/change-password', [
            'current_password' => 'password-admin-uji',
            'password' => 'password-baru-uji',
            'password_confirmation' => 'password-baru-uji',
        ])->assertOk()
            ->assertJsonPath('data.email', 'admin@barokah.test')
            ->assertJsonPath('message', fn ($v) => str_contains($v, 'Password berhasil diganti'));

        // Token lama dicabut, password lama tidak bisa login, yang baru bisa.
        $this->withHeaders($this->auth($token))->getJson('/api/me')->assertUnauthorized();
        $this->postJson('/api/login', [
            'email' => 'admin@barokah.test', 'password' => 'password-admin-uji',
        ])->assertUnauthorized();
        $this->postJson('/api/login', [
            'email' => 'admin@barokah.test', 'password' => 'password-baru-uji',
        ])->assertOk();
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'password.changed', 'user_name' => 'Admin Uji',
        ]);
    }
}
