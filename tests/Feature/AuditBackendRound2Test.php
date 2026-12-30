<?php

namespace Tests\Feature;

use App\Models\AdminNotification;
use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\InventoryItem;
use App\Models\InvoiceSigner;
use App\Models\ManualInvoice;
use App\Models\Participant;
use App\Models\SeatMap;
use App\Models\Trip;
use App\Models\User;
use App\Support\DatabaseBackup;
use App\Support\ParticipantImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Regresi audit ulang backend 18 Des 2026: restore backup
 * kosong/plaintext/password payload, expected_paid negatif,
 * login ambigu + lockout, batas token, denah basi, signer manual,
 * dashboard due custom, import duplikat, SKU sampah 50 char.
 * Password default admin TIDAK dirotasi (keputusan Zahran).
 */
class AuditBackendRound2Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Trip $trip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create([
            'name' => 'Admin Uji', 'username' => 'adminuji',
            'email' => 'adminuji@barokahtour.local',
            'password' => Hash::make('rahasia-uji'),
        ]);
        $this->trip = Trip::create([
            'name' => 'Open Trip Uji',
            'departure_date' => now()->addDays(30)->toDateString(),
            'price_per_person' => 100000, 'seat_quota' => 20,
        ]);
    }

    private function headers(array $extra = []): array
    {
        [, $plain] = ApiToken::issue($this->admin);

        return array_merge(['Authorization' => 'Bearer '.$plain], $extra);
    }

    private function participant(array $extra = []): Participant
    {
        return $this->trip->participants()->create(array_merge([
            'name' => 'Peserta Uji', 'whatsapp' => '081234567890', 'pax' => 1,
        ], $extra));
    }

    /** Tulis file backup plaintext + checksum sidecar yang cocok. */
    private function plaintextBackup(array $payload): string
    {
        File::ensureDirectoryExists(DatabaseBackup::directory());
        $path = DatabaseBackup::directory().'/uji-plaintext-'.uniqid().'.json';
        File::put($path, json_encode($payload));
        File::put($path.'.sha256', hash_file('sha256', $path).'  '.basename($path)."\n");

        return $path;
    }

    public function test_restore_backup_kosong_dan_plaintext_ditolak_tanpa_mengosongkan_db(): void
    {
        $p = $this->participant();
        foreach ([
            ['app' => 'Barokah Manifest', 'format' => 'json', 'data' => [], 'files' => []],
            ['app' => 'Barokah Manifest', 'format' => 'json',
                'data' => ['users' => []], 'files' => []],
        ] as $payload) {
            $path = $this->plaintextBackup($payload);
            try {
                DatabaseBackup::restore($path);
                $this->fail('Restore backup kosong/plaintext seharusnya ditolak.');
            } catch (\RuntimeException $e) {
                $this->assertNotSame('', $e->getMessage());
            } finally {
                File::delete([$path, $path.'.sha256']);
            }
        }
        $this->assertSame(1, Participant::count());
        $this->assertSame($p->id, Participant::first()->id);
        $this->assertSame(1, User::count());
    }

    public function test_restore_payload_password_ditolak_dan_password_existing_utuh(): void
    {
        // Backup terenkripsi sah, lalu payload diutak-atik tidak bisa
        // tanpa APP_KEY; jalur password payload diuji lewat validasi
        // internal melalui backup plaintext berpassword: tetap ditolak
        // dan password admin tidak berubah.
        $before = $this->admin->password;
        [$data] = DatabaseBackup::exportTables();
        $data['users'][0]['password'] = Hash::make('password-penyerang');
        $path = $this->plaintextBackup([
            'app' => 'Barokah Manifest', 'format' => 'json',
            'data' => $data, 'files' => [],
        ]);
        try {
            DatabaseBackup::restore($path);
            $this->fail('Restore payload berpassword seharusnya ditolak.');
        } catch (\RuntimeException) {
            $this->assertSame($before, $this->admin->fresh()->password);
        } finally {
            File::delete([$path, $path.'.sha256']);
        }
    }

    public function test_backup_list_mengabaikan_file_tmp(): void
    {
        File::ensureDirectoryExists(DatabaseBackup::directory());
        $tmp = DatabaseBackup::directory().'/barokah-manifest-uji.json.enc.tmp-abc123';
        File::put($tmp, 'setengah');
        try {
            $names = array_column(DatabaseBackup::list(), 'name');
            $this->assertNotContains(basename($tmp), $names);
        } finally {
            File::delete($tmp);
        }
    }

    public function test_expected_paid_menghasilkan_paid_negatif_422(): void
    {
        $headers = $this->headers();
        $id = $this->withHeaders($headers)->postJson('/api/manual-invoices', [
            'client_name' => 'Klien Uji',
            'items' => [['description' => 'Sewa bus', 'qty' => 1, 'rate' => 1000000]],
            'paid' => 100000,
        ])->assertCreated()->json('data.id');

        // expected_paid jauh lebih besar dari paid kiriman + paid
        // terbaru: hasil negatif ditolak 422, bukan tersimpan/500.
        $this->withHeaders($headers)->putJson('/api/manual-invoices/'.$id, [
            'paid' => 0, 'expected_paid' => 999999999,
        ])->assertStatus(422)->assertJsonValidationErrors('expected_paid');
        $this->assertSame(100000, (int) ManualInvoice::findOrFail($id)->paid_amount);
    }

    public function test_partial_update_nominal_discount_mengalahkan_persen_lama(): void
    {
        $headers = $this->headers();
        $id = $this->withHeaders($headers)->postJson('/api/manual-invoices', [
            'client_name' => 'Klien Diskon',
            'items' => [['description' => 'Sewa bus', 'qty' => 1, 'rate' => 1000000]],
            'discount_percent' => 10, 'tax_percent' => 11,
        ])->assertCreated()->json('data.id');
        $this->assertSame(100000, (int) ManualInvoice::findOrFail($id)->discount_amount);

        $this->withHeaders($headers)->putJson('/api/manual-invoices/'.$id, [
            'discount_amount' => 50000, 'tax_amount' => 20000,
        ])->assertOk();
        $invoice = ManualInvoice::findOrFail($id);
        $this->assertNull($invoice->discount_percent);
        $this->assertSame(50000, (int) $invoice->discount_amount);
        $this->assertNull($invoice->tax_percent);
        $this->assertSame(20000, (int) $invoice->tax_amount);
        $this->assertSame(970000, (int) $invoice->total);
    }

    public function test_login_ambigu_ditolak_dan_login_gagal_tanpa_user_id_tebakan(): void
    {
        User::factory()->create([
            'username' => 'lain', 'email' => 'adminuji',
            'password' => Hash::make('rahasia-lain'),
        ]);
        // 'adminuji' = username admin pertama DAN email user kedua.
        $this->postJson('/api/login', [
            'username' => 'adminuji', 'password' => 'rahasia-uji',
        ])->assertStatus(401);
        $log = AuditLog::where('action', 'auth.login_failed')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertNull($log->user_id);
    }

    public function test_token_api_dibatasi_dan_yang_terlama_dicabut(): void
    {
        for ($i = 0; $i < ApiToken::MAX_PER_USER + 3; $i++) {
            ApiToken::issue($this->admin, 'perangkat-'.$i);
        }
        $this->assertSame(ApiToken::MAX_PER_USER, $this->admin->apiTokens()->count());
        $names = $this->admin->apiTokens()->pluck('name')->all();
        $this->assertNotContains('perangkat-0', $names);
        $this->assertContains('perangkat-'.(ApiToken::MAX_PER_USER + 2), $names);
    }

    public function test_peserta_trip_terhapus_tidak_snapshot_nol_dan_payoff_ditolak(): void
    {
        $p = $this->participant();
        $this->trip->delete();
        $p->refresh()->load('trip');
        $this->assertSame(100000, $p->pricePerPerson());
        $this->assertStringContainsString('Sampah', $p->invoiceText());

        $headers = $this->headers();
        $this->withHeaders($headers)
            ->postJson('/api/participants/'.$p->id.'/pay-off')
            ->assertStatus(422);
        $this->assertSame(0, $p->payments()->count());
    }

    public function test_custom_invoice_partial_update_mempertahankan_field_absen(): void
    {
        $p = $this->participant();
        $headers = $this->headers();
        $this->withHeaders($headers)
            ->putJson('/api/participants/'.$p->id.'/invoice/custom', [
                'description' => 'Deskripsi awal', 'due_date' => '2027-01-10',
                'terms' => 'Terms awal', 'note' => 'Catatan awal',
            ])->assertOk();
        $this->withHeaders($headers)
            ->putJson('/api/participants/'.$p->id.'/invoice/custom', [
                'note' => 'Catatan baru',
            ])->assertOk();
        $p->refresh();
        $this->assertSame('Deskripsi awal', $p->invoice_custom_description);
        $this->assertSame('2027-01-10', $p->invoice_due_date->toDateString());
        $this->assertSame('Terms awal', $p->invoice_custom_terms);
        $this->assertSame('Catatan baru', $p->invoice_custom_note);
    }

    public function test_dashboard_menghormati_due_date_custom(): void
    {
        // Berangkat 30 hari lagi (H-5 belum lewat) tapi due custom
        // kemarin: status overdue.
        $p = $this->participant(['invoice_due_date' => now()->subDay()->toDateString()]);
        $p->load('trip', 'payments');
        $this->assertSame('overdue', \App\Support\InvoiceDashboard::statusOf($p));
        $rows = \App\Support\InvoiceDashboard::rows();
        $this->assertSame('overdue', $rows->first()['status']);
        $this->assertSame(now()->subDay()->toDateString(),
            $rows->first()['due_date']->toDateString());
        $this->assertSame(1, \App\Support\InvoiceDashboard::summaryFor()['overdue_count']);
    }

    public function test_reschedule_dan_restore_cek_duplikat_nama_wa(): void
    {
        $target = Trip::create([
            'name' => 'Trip Tujuan',
            'departure_date' => now()->addDays(40)->toDateString(),
            'price_per_person' => 100000, 'seat_quota' => 20,
        ]);
        $target->participants()->create([
            'name' => 'Peserta Uji', 'whatsapp' => '+62 812-3456-7890', 'pax' => 1,
        ]);
        $p = $this->participant();
        $headers = $this->headers();
        $this->withHeaders($headers)
            ->postJson('/api/participants/'.$p->id.'/reschedule', [
                'to_trip_id' => $target->id,
            ])->assertStatus(422);
        $this->assertSame($this->trip->id, $p->fresh()->trip_id);

        // Restore peserta yang duplikat dengan peserta aktif ditolak.
        $dupe = $this->participant(['name' => 'Duplikat', 'whatsapp' => '081299988877']);
        $dupe->delete();
        $this->trip->participants()->create([
            'name' => 'Duplikat', 'whatsapp' => '081299988877', 'pax' => 1,
        ]);
        $this->withHeaders($headers)
            ->postJson('/api/trash/participants/'.$dupe->id.'/restore')
            ->assertStatus(422);
        $this->assertTrue($dupe->fresh()->trashed());
    }

    public function test_swap_api_idempotent_retry_tidak_tukar_balik(): void
    {
        $map = SeatMap::forTrip($this->trip);
        $a = $this->participant(['name' => 'Kursi A', 'whatsapp' => '081200000001']);
        $b = $this->participant(['name' => 'Kursi B', 'whatsapp' => '081200000002']);
        $map->assignSeat(1, ['participant_id' => $a->id]);
        $map->assignSeat(2, ['participant_id' => $b->id]);

        $headers = $this->headers(['Idempotency-Key' => 'swap-uji-1']);
        $url = '/api/trips/'.$this->trip->id.'/seat-map/swap';
        $this->withHeaders($headers)->postJson($url, ['seat_a' => 1, 'seat_b' => 2])->assertOk();
        $this->withHeaders($headers)->postJson($url, ['seat_a' => 1, 'seat_b' => 2])
            ->assertOk()->assertHeader('Idempotent-Replay', 'true');
        $assignments = $map->assignments()->get()->keyBy('seat_number');
        $this->assertSame($b->id, (int) $assignments[1]->participant_id);
        $this->assertSame($a->id, (int) $assignments[2]->participant_id);
    }

    public function test_denah_total_basi_ditolak_dan_publik_trip_terhapus_410(): void
    {
        $map = SeatMap::forTrip($this->trip);
        $map->update(['total_seats' => 5]);
        try {
            $map->swapSeats(1, 9);
            $this->fail('Swap kursi di luar total terbaru seharusnya ditolak.');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->assertTrue(true);
        }
        $token = $map->ensureShareToken();
        $this->trip->delete();
        $this->get('/denah/'.$token)->assertStatus(410);
    }

    public function test_nama_manual_signer_tidak_meminjam_ttd_default(): void
    {
        $default = InvoiceSigner::defaultSigner();
        $this->assertSame('Syifa Indah', $default->name);
        $p = $this->participant();
        $p->setInvoiceSigner(null, 'Syifa Indah');
        $this->assertNull($p->fresh()->invoiceSignatureUrl());

        $headers = $this->headers();
        $id = $this->withHeaders($headers)->postJson('/api/manual-invoices', [
            'client_name' => 'Klien Manual',
            'items' => [['description' => 'Jasa', 'qty' => 1, 'rate' => 100000]],
            'signer_name' => 'Syifa Indah',
        ])->assertCreated()->json('data.id');
        $this->assertNull(ManualInvoice::findOrFail($id)->signatureUrl());
    }

    public function test_import_baris_invalid_tidak_memblokir_baris_valid(): void
    {
        $rows = ParticipantImport::validateRows($this->trip, [
            ['line' => 2, 'name' => 'Sama', 'whatsapp' => '081234567890', 'pax' => '2.9'],
            ['line' => 3, 'name' => 'Sama', 'whatsapp' => '081234567890', 'pax' => 1],
        ]);
        $this->assertNotEmpty($rows[0]['errors']);
        $this->assertSame([], $rows[1]['errors']);
    }

    public function test_sku_sampah_50_char_dibebaskan(): void
    {
        $sku = str_repeat('A', 50);
        $headers = $this->headers();
        $this->withHeaders($headers)->postJson('/api/inventory-items', [
            'name' => 'Item Lama', 'sku' => $sku, 'stock' => 1,
        ])->assertCreated();
        InventoryItem::firstOrFail()->delete();
        $this->withHeaders($headers)->postJson('/api/inventory-items', [
            'name' => 'Item Baru', 'sku' => $sku, 'stock' => 1,
        ])->assertCreated();
        $this->assertSame($sku, InventoryItem::firstOrFail()->sku);
    }

    public function test_notifikasi_trip_terhapus_ditandai_di_api(): void
    {
        $p = $this->participant();
        $notification = AdminNotification::where('participant_id', $p->id)->firstOrFail();
        $this->trip->delete();
        $headers = $this->headers();
        $data = $this->withHeaders($headers)->getJson('/api/notifications')
            ->assertOk()->json('data');
        $row = collect($data)->firstWhere('id', $notification->id);
        $this->assertTrue($row['trip_deleted']);
        $this->assertNull($row['url']);
    }

    public function test_estimate_dan_po_rp0_ditolak_convert_due_tidak_sebelum_invoice(): void
    {
        $headers = $this->headers();
        $this->withHeaders($headers)->postJson('/api/estimates', [
            'client_name' => 'Klien Nol',
            'items' => [['description' => 'Gratis', 'qty' => 1, 'rate' => 0]],
        ])->assertStatus(422);
        $this->withHeaders($headers)->postJson('/api/purchase-orders', [
            'vendor_name' => 'Vendor Nol',
            'items' => [['description' => 'Gratis', 'qty' => 1, 'rate' => 0]],
        ])->assertStatus(422);

        $estimateId = $this->withHeaders($headers)->postJson('/api/estimates', [
            'client_name' => 'Klien Expiry',
            'estimate_date' => now()->subDays(10)->toDateString(),
            'expiry_date' => now()->subDays(5)->toDateString(),
            'items' => [['description' => 'Jasa', 'qty' => 1, 'rate' => 100000]],
        ])->assertCreated()->json('data.id');
        $this->withHeaders($headers)
            ->postJson('/api/estimates/'.$estimateId.'/convert')
            ->assertUnprocessable()->assertJsonValidationErrors('estimate');
        $this->assertDatabaseMissing('manual_invoices', ['source_estimate_id' => $estimateId]);

        $expiry = now()->addDays(5)->toDateString();
        $estimateId = $this->withHeaders($headers)->postJson('/api/estimates', [
            'client_name' => 'Klien Aktif',
            'estimate_date' => now()->toDateString(),
            'expiry_date' => $expiry,
            'items' => [['description' => 'Jasa', 'qty' => 1, 'rate' => 100000]],
        ])->assertCreated()->json('data.id');
        $invoiceId = $this->withHeaders($headers)
            ->postJson('/api/estimates/'.$estimateId.'/convert')
            ->assertOk()->json('data.id');
        $invoice = ManualInvoice::findOrFail($invoiceId);
        $this->assertSame($expiry, $invoice->due_date->toDateString());
        $this->assertTrue($invoice->due_date->toDateString() >= $invoice->invoice_date->toDateString());
    }

    public function test_marketing_partial_update_tidak_mengosongkan_metrik(): void
    {
        [, $plain] = ApiToken::issue(User::factory()->marketing()->create());
        $headers = ['Authorization' => 'Bearer '.$plain];
        $id = $this->withHeaders($headers)->postJson('/api/marketing/contents', [
            'title' => 'Konten Uji', 'platform' => 'Instagram', 'status' => 'posted',
            'views' => 1000, 'likes' => 100,
        ])->assertCreated()->json('data.id');
        $this->withHeaders($headers)->putJson('/api/marketing/contents/'.$id, [
            'title' => 'Konten Uji Revisi',
        ])->assertOk();
        $item = \App\Models\ContentItem::findOrFail($id);
        $this->assertSame(1000, (int) $item->views);
        $this->assertSame(100, (int) $item->likes);
    }
}
