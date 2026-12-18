<?php

namespace Tests\Feature;

use App\Models\InvoiceSigner;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Rekonsiliasi endpoint Flutter <-> API Laravel: endpoint yang dulu
 * hanya diasumsikan aplikasi (foto trip, custom invoice, share-link
 * denah, follower per platform, laporan refund/reschedule,
 * remove_signature, field pembayaran pelunasan) kini nyata di backend.
 */
class ApiReconciliationTest extends TestCase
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

    private function headers(): array
    {
        $token = $this->postJson('/api/login', [
            'email' => 'admin@barokah.test',
            'password' => 'password-admin-uji',
        ])->assertOk()->json('token');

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

    public function test_endpoint_rekonsiliasi_wajib_token(): void
    {
        $trip = $this->trip();
        $p = $trip->participants()->create(['name' => 'Peserta Uji', 'whatsapp' => '081234567890', 'pax' => 1]);

        $this->postJson("/api/trips/{$trip->id}/photo")->assertUnauthorized();
        $this->deleteJson("/api/trips/{$trip->id}/photo")->assertUnauthorized();
        $this->putJson("/api/participants/{$p->id}/invoice/custom", [])->assertUnauthorized();
        $this->getJson("/api/trips/{$trip->id}/seat-map/share-link")->assertUnauthorized();
        $this->postJson('/api/marketing/followers', [])->assertUnauthorized();
        $this->getJson('/api/reports/refund-reschedule')->assertUnauthorized();
    }

    public function test_upload_dan_hapus_foto_trip_via_api(): void
    {
        $headers = $this->headers();
        $trip = $this->trip();

        $r = $this->withHeaders($headers)->post("/api/trips/{$trip->id}/photo", [
            'photo' => UploadedFile::fake()->image('dufan.jpg', 800, 500),
        ], ['Accept' => 'application/json'])->assertOk();
        $path = $r->json('data.photo_path');
        $this->assertNotEmpty($path);
        $this->assertFileExists(public_path($path));
        $this->assertDatabaseHas('audit_logs', ['action' => 'trip.photo_updated']);

        $this->withHeaders($headers)
            ->deleteJson("/api/trips/{$trip->id}/photo")
            ->assertOk()->assertJsonPath('data.photo_path', null);
        $this->assertFileDoesNotExist(public_path($path));
    }

    public function test_custom_invoice_peserta_tersimpan_dan_tampil(): void
    {
        $headers = $this->headers();
        $trip = $this->trip();
        $p = $trip->participants()->create(['name' => 'Peserta Uji', 'whatsapp' => '081234567890', 'pax' => 2]);

        $this->withHeaders($headers)->putJson("/api/participants/{$p->id}/invoice/custom", [
            'description' => 'Paket rombongan sekolah',
            'due_date' => '2027-01-10',
            'terms' => 'Pelunasan H-7.',
            'note' => 'Catatan internal admin',
        ])->assertOk()
            ->assertJsonPath('data.invoice_custom_description', 'Paket rombongan sekolah')
            ->assertJsonPath('data.invoice_due_date', '2027-01-10');

        // Custom tidak menerbitkan invoice.
        $this->assertNull($p->fresh()->invoice_no);

        $this->withHeaders($headers)->getJson("/api/trips/{$trip->id}/participants")
            ->assertOk()
            ->assertJsonPath('data.0.invoice_custom_terms', 'Pelunasan H-7.')
            ->assertJsonPath('data.0.invoice_custom_description', 'Paket rombongan sekolah');

        // Kosongkan kembali.
        $this->withHeaders($headers)->putJson("/api/participants/{$p->id}/invoice/custom", [
            'description' => null, 'due_date' => null, 'terms' => null, 'note' => null,
        ])->assertOk()->assertJsonPath('data.invoice_custom_description', null);
    }

    public function test_share_link_denah(): void
    {
        $headers = $this->headers();
        $trip = $this->trip();

        $r = $this->withHeaders($headers)
            ->getJson("/api/trips/{$trip->id}/seat-map/share-link")
            ->assertOk();
        $this->assertNotEmpty($r->json('data.share_url'));
        $this->assertSame($r->json('data.share_url'), $r->json('data.url'));
    }

    public function test_catat_follower_per_platform(): void
    {
        // Follower adalah Digital Marketing: token role marketing.
        [, $plain] = \App\Models\ApiToken::issue(User::factory()->marketing()->create());
        $headers = ['Authorization' => 'Bearer '.$plain];

        $this->withHeaders($headers)->postJson('/api/marketing/followers', [
            'platform' => 'Instagram', 'followers' => 12500, 'recorded_at' => now()->toDateString(),
        ])->assertCreated()->assertJsonPath('data.followers', 12500);

        // Kiriman ulang platform+tanggal sama memperbarui, bukan menggandakan.
        $this->withHeaders($headers)->postJson('/api/marketing/followers', [
            'platform' => 'Instagram', 'followers' => 12600, 'recorded_at' => now()->toDateString(),
        ])->assertCreated();
        $this->assertDatabaseCount('marketing_follower_snapshots', 1);
        $this->assertDatabaseHas('marketing_follower_snapshots', ['platform' => 'Instagram', 'followers' => 12600]);

        $this->withHeaders($headers)->postJson('/api/marketing/followers', [
            'platform' => 'PlatformNgawur', 'followers' => 1,
        ])->assertUnprocessable();

        $this->withHeaders($headers)->getJson('/api/marketing/report')
            ->assertOk()
            ->assertJsonPath('followers_by_platform.0.platform', 'Instagram')
            ->assertJsonPath('followers_by_platform.0.followers', 12600);
    }

    public function test_laporan_refund_reschedule(): void
    {
        $headers = $this->headers();
        $tripA = $this->trip();
        $tripB = $this->trip(['name' => 'Trip Tujuan', 'departure_date' => '2027-02-01']);
        $p = $tripA->participants()->create(['name' => 'Peserta Uji', 'whatsapp' => '081234567890', 'pax' => 1]);
        $p->payments()->create(['amount' => 50000, 'paid_at' => '2026-12-01']);

        $this->withHeaders($headers)->postJson("/api/participants/{$p->id}/reschedule", [
            'to_trip_id' => $tripB->id, 'note' => 'Pindah jadwal',
        ])->assertOk();
        $this->withHeaders($headers)->postJson("/api/participants/{$p->id}/refund", [
            'refund_amount' => 50000, 'refund_note' => 'Batal ikut',
        ])->assertOk();

        $r = $this->withHeaders($headers)->getJson('/api/reports/refund-reschedule')->assertOk();
        $this->assertSame('refund', $r->json('data.0.type'));
        $this->assertSame('Peserta Uji', $r->json('data.0.participant_name'));
        $this->assertSame(50000, $r->json('data.0.amount'));
        $this->assertSame('reschedule', $r->json('data.1.type'));
        $this->assertSame('Trip Tujuan', $r->json('data.1.to_trip'));
    }

    public function test_remove_signature_signer(): void
    {
        $headers = $this->headers();
        $signer = InvoiceSigner::create(['name' => 'Penanda Uji', 'signature_path' => 'private/signatures/contoh.png']);

        $this->withHeaders($headers)->putJson("/api/invoice-signers/{$signer->id}", [
            'name' => 'Penanda Uji', 'remove_signature' => true,
        ])->assertOk()->assertJsonPath('data.signature_url', null);
        $this->assertNull($signer->fresh()->signature_path);
    }

    public function test_pay_off_menyimpan_metode_tanggal_catatan_dan_idempotent(): void
    {
        $headers = $this->headers();
        $trip = $this->trip();
        $p = $trip->participants()->create(['name' => 'Peserta Uji', 'whatsapp' => '081234567890', 'pax' => 1]);

        $body = [
            'method' => 'QRIS',
            'paid_at' => now()->subDay()->toDateString(),
            'note' => 'Pelunasan via QRIS',
            'idempotency_key' => 'uji-lunas-1',
        ];
        $this->withHeaders($headers + ['Idempotency-Key' => 'uji-lunas-1'])
            ->postJson("/api/participants/{$p->id}/pay-off", $body)->assertCreated();
        // Kiriman ulang kunci sama = replay, tidak ada pembayaran kedua.
        $this->withHeaders($headers + ['Idempotency-Key' => 'uji-lunas-1'])
            ->postJson("/api/participants/{$p->id}/pay-off", $body)->assertCreated();

        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('payments', [
            'participant_id' => $p->id, 'amount' => 100000,
            'method' => 'QRIS', 'note' => 'Pelunasan via QRIS',
        ]);
    }

    public function test_invoice_limit_offset_dan_total(): void
    {
        $headers = $this->headers();
        $trip = $this->trip();
        foreach (['Satu', 'Dua', 'Tiga'] as $nama) {
            $trip->participants()->create(['name' => $nama, 'whatsapp' => '081234567890', 'pax' => 1]);
        }

        $r = $this->withHeaders($headers)->getJson('/api/invoices?limit=2&offset=0')->assertOk();
        $this->assertSame(3, $r->json('data.total'));
        $this->assertCount(2, $r->json('data.invoices'));
        $r2 = $this->withHeaders($headers)->getJson('/api/invoices?limit=2&offset=2')->assertOk();
        $this->assertCount(1, $r2->json('data.invoices'));
    }
}
