<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Estimate;
use App\Models\InvoiceSigner;
use App\Models\ManualInvoice;
use App\Models\Receipt;
use App\Models\Trip;
use App\Models\User;
use App\Support\DatabaseBackup;
use App\Support\FinanceDashboard;
use App\Support\Idempotency;
use App\Support\ManifestRules;
use App\Support\ManualInvoices;
use App\Support\MarketingReport;
use App\Support\TempleModules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Perbaikan subset backend 26 Des 2026: refund bulanan per tanggal
 * aktual, throttle ganti password per user, backup foto hilang/
 * subfolder, fingerprint idempotency web ber-file, kwitansi sampah
 * vs invoice hapus permanen, badge token lama, WA 0062, estimate
 * kedaluwarsa di ringkasan.
 */
class BackendSubsetFixes20261226Test extends TestCase
{
    use RefreshDatabase;

    private function trip(array $extra = []): Trip
    {
        return Trip::create(array_merge([
            'name' => 'Open Trip Uji Subset',
            'departure_date' => now()->addMonth()->toDateString(),
            'price_per_person' => 1000000,
            'seat_quota' => 50,
        ], $extra));
    }

    public function test_refund_bulanan_per_tanggal_aktual_bukan_kumulatif_di_bulan_terakhir(): void
    {
        $trip = $this->trip();
        $bulanA = now()->startOfMonth()->subMonths(2);
        $bulanB = now()->startOfMonth()->subMonth();

        // Bayar 1jt, refund 400rb bulan A, refund lagi 300rb bulan B:
        // refund_amount kumulatif 700rb, refunded_at = bulan B.
        $p = $trip->participants()->create([
            'name' => 'Refund Dua Kali', 'whatsapp' => '081200000101', 'pax' => 1,
            'lead_source' => 'Instagram', 'booking_status' => 'refund',
            'refund_amount' => 700000, 'refunded_at' => $bulanB->copy()->addDays(9),
        ]);
        $p->payments()->create([
            'amount' => 1000000, 'paid_at' => $bulanA->toDateString(), 'method' => 'Transfer',
        ]);
        foreach ([[$bulanA, 400000], [$bulanB, 300000]] as [$bulan, $nominal]) {
            $history = $p->histories()->create([
                'type' => 'refund', 'from_trip_id' => $trip->id, 'amount' => $nominal,
            ]);
            $history->forceFill([
                'created_at' => $bulan->copy()->addDays(9),
                'updated_at' => $bulan->copy()->addDays(9),
            ])->save();
        }

        // Refund lama tanpa history tetap terhitung di bulan
        // refunded_at-nya (residual), tidak hilang dan tidak dobel.
        $lama = $trip->participants()->create([
            'name' => 'Refund Lama', 'whatsapp' => '081200000102', 'pax' => 1,
            'lead_source' => 'WhatsApp', 'booking_status' => 'refund',
            'refund_amount' => 100000, 'refunded_at' => $bulanB->copy()->addDays(10),
        ]);
        $lama->payments()->create([
            'amount' => 100000, 'paid_at' => $bulanA->toDateString(), 'method' => 'Tunai',
        ]);

        $bulanan = collect(FinanceDashboard::data()['bulanan'])->keyBy('bulan');
        $this->assertSame(400000, $bulanan[$bulanA->format('Y-m')]['refund']);
        // 300rb refund kedua + 100rb refund lama, BUKAN 700rb kumulatif.
        $this->assertSame(400000, $bulanan[$bulanB->format('Y-m')]['refund']);

        $laporanA = MarketingReport::build($bulanA->format('Y-m'));
        $this->assertSame(400000, $laporanA['digital_refunds']);
        $this->assertSame(600000, $laporanA['digital_money_in']);
        $laporanB = MarketingReport::build($bulanB->format('Y-m'));
        $this->assertSame(300000, $laporanB['digital_refunds']);
        $this->assertSame(-300000, $laporanB['digital_money_in']);
        $perSourceB = collect($laporanB['per_source'])->keyBy('source');
        $this->assertSame(300000, $perSourceB['Instagram']['refunds']);
    }

    public function test_throttle_ganti_password_web_per_user_header_acak_tidak_melewati(): void
    {
        $web = User::factory()->create(['password' => Hash::make('password-lama')]);
        $lain = User::factory()->create(['password' => Hash::make('password-lama')]);
        $salah = [
            'current_password' => 'salah-terus',
            'password' => 'password-baru-123',
            'password_confirmation' => 'password-baru-123',
        ];

        // Header Authorization acak tiap request tidak memberi
        // bucket throttle baru untuk user sesi yang sama.
        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($web)
                ->withHeaders(['Authorization' => 'Bearer acak-'.$i])
                ->put(route('password.update'), $salah)
                ->assertSessionHasErrors('current_password');
        }
        $this->actingAs($web)
            ->withHeaders(['Authorization' => 'Bearer acak-baru-lagi'])
            ->put(route('password.update'), $salah)
            ->assertStatus(429);

        // User lain di IP yang sama tidak ikut terkunci.
        $this->actingAs($lain)
            ->withHeaders(['Authorization' => 'Bearer acak-lain'])
            ->put(route('password.update'), $salah)
            ->assertSessionHasErrors('current_password');
    }

    public function test_backup_gagal_jelas_bila_foto_dirujuk_hilang_di_disk(): void
    {
        User::factory()->create();
        $trip = $this->trip(['photo_path' => 'images/trips/uji-subset-hilang.jpg']);

        try {
            DatabaseBackup::create();
            $this->fail('Backup seharusnya ditolak: foto trip hilang di disk.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Backup ditolak', $e->getMessage());
            $this->assertStringContainsString(
                'images/trips/uji-subset-hilang.jpg', $e->getMessage());
        }

        // Path traversal pada referensi juga ditolak, bukan dibaca.
        $trip->update(['photo_path' => 'images/trips/../uji-subset-rahasia.jpg']);
        try {
            DatabaseBackup::create();
            $this->fail('Backup seharusnya ditolak: path foto traversal.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString(
                'images/trips/../uji-subset-rahasia.jpg', $e->getMessage());
        }
    }

    public function test_restore_mempertahankan_subfolder_foto_dan_ttd(): void
    {
        User::factory()->create();
        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8Xw8AAwMCAO+ip1sAAAAASUVORK5CYII=');
        $dir = 'uji-subset-20261226';
        $photoPath = 'images/trips/'.$dir.'/foto.png';
        $signaturePath = 'images/signatures/'.$dir.'/ttd.png';
        $photoFull = public_path($photoPath);
        $signatureFull = public_path($signaturePath);
        $restoredSignature = storage_path('app/private/signatures/'.$dir.'/ttd.png');
        $backup = null;

        try {
            File::ensureDirectoryExists(dirname($photoFull));
            File::ensureDirectoryExists(dirname($signatureFull));
            File::put($photoFull, $png);
            File::put($signatureFull, $png);

            $trip = $this->trip(['photo_path' => $photoPath]);
            $signer = InvoiceSigner::create([
                'name' => 'Penanda Uji', 'signature_path' => $signaturePath,
            ]);
            $participant = $trip->participants()->create([
                'name' => 'Peserta Uji', 'whatsapp' => '081200000103', 'pax' => 1,
                'invoice_signature_path' => $signaturePath,
            ]);

            $backup = DatabaseBackup::create();
            $payload = DatabaseBackup::read($backup);
            $paths = array_column($payload['files'], 'path');
            $this->assertContains($photoPath, $paths);
            $this->assertContains($signaturePath, $paths);

            // File hilang sebelum restore: harus kembali ke
            // subfolder yang sama, bukan diratakan ke folder atas.
            File::delete($photoFull);
            File::delete($signatureFull);
            DatabaseBackup::restore($backup);

            $this->assertFileExists($photoFull);
            $this->assertFileDoesNotExist(public_path('images/trips/foto.png'));
            $this->assertFileExists($restoredSignature);
            $this->assertSame($photoPath, $trip->fresh()->photo_path);
            // Referensi TTD lama ikut pindah ke privat, subfolder utuh.
            $this->assertSame(
                'private/signatures/'.$dir.'/ttd.png', $signer->fresh()->signature_path);
            $this->assertSame(
                'private/signatures/'.$dir.'/ttd.png',
                $participant->fresh()->invoice_signature_path);
        } finally {
            if ($backup) {
                @unlink($backup);
                @unlink($backup.'.sha256');
                @unlink($backup.'.meta.json');
            }
            File::deleteDirectory(public_path('images/trips/'.$dir));
            File::deleteDirectory(public_path('images/signatures/'.$dir));
            File::deleteDirectory(storage_path('app/private/signatures/'.$dir));
        }
    }

    public function test_idempotency_web_ganti_foto_saja_bukan_dobel(): void
    {
        $user = User::factory()->create();
        $buatRequest = function (string $isiFoto) use ($user) {
            $tmp = tempnam(sys_get_temp_dir(), 'idem-uji-');
            file_put_contents($tmp, $isiFoto);
            $request = Request::create('/uji', 'POST',
                ['_idem' => 'token-uji-subset', 'judul' => 'Sama'], [],
                ['photo' => new UploadedFile($tmp, 'foto.jpg', 'image/jpeg', null, true)]);
            $request->setUserResolver(fn () => $user);

            return [$request, $tmp];
        };

        $tmps = [];
        try {
            [$pertama, $tmps[]] = $buatRequest('isi-foto-satu');
            $this->assertFalse(Idempotency::webDuplicate($pertama, 'uji.foto'));

            // Kiriman persis sama (isi foto sama) = dobel.
            [$dobel, $tmps[]] = $buatRequest('isi-foto-satu');
            $this->assertTrue(Idempotency::webDuplicate($dobel, 'uji.foto'));

            // Token + field sama, hanya foto diganti = kiriman baru.
            [$gantiFoto, $tmps[]] = $buatRequest('isi-foto-dua-yang-beda');
            $this->assertFalse(Idempotency::webDuplicate($gantiFoto, 'uji.foto'));
        } finally {
            foreach ($tmps as $tmp) {
                @unlink($tmp);
            }
        }
    }

    public function test_kwitansi_sampah_memblokir_hapus_permanen_invoice(): void
    {
        $invoice = ManualInvoice::create([
            'client_name' => 'PT Uji Kwitansi', 'subtotal' => 500000,
            'total' => 500000, 'paid_amount' => 500000,
        ]);
        $receipt = Receipt::create([
            'manual_invoice_id' => $invoice->id, 'client_name' => 'PT Uji Kwitansi',
            'amount' => 500000, 'method' => 'Transfer',
        ]);

        // Kwitansi masuk Sampah, invoice masuk Sampah.
        TempleModules::deleteReceipt($receipt, '');
        ManualInvoices::delete($invoice, '');

        // Hapus permanen invoice ditolak selama kwitansi sampahnya
        // masih ada; kalau lolos, FK men-null-kan kwitansi itu dan
        // ia hidup lagi sebagai mandiri saat dipulihkan.
        try {
            ManualInvoices::forceDelete($invoice->id, '');
            $this->fail('Hapus permanen invoice seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString(
                'kwitansi', $e->errors()['invoice'][0] ?? '');
        }
        $this->assertNotNull(ManualInvoice::onlyTrashed()->find($invoice->id));
        $this->assertSame(
            $invoice->id,
            (int) Receipt::withTrashed()->find($receipt->id)->manual_invoice_id);
        $this->assertSame(0, TempleModules::receiptSummary()['total_count']);

        // Setelah kwitansi dihapus permanen, invoice boleh menyusul.
        TempleModules::forceDeleteReceipt($receipt->id, '');
        ManualInvoices::forceDelete($invoice->id, '');
        $this->assertNull(ManualInvoice::withTrashed()->find($invoice->id));
    }

    public function test_badge_token_lama_tidak_tampil_aktif(): void
    {
        $user = User::factory()->create();
        $tanpaExpiry = $user->apiTokens()->create([
            'name' => 'Token Lama Tanpa Expiry',
            'token_hash' => hash('sha256', 'lama-1'),
            'abilities' => null, 'expires_at' => null,
        ]);
        $tanpaAbilities = $user->apiTokens()->create([
            'name' => 'Token Tanpa Abilities',
            'token_hash' => hash('sha256', 'lama-2'),
            'abilities' => null, 'expires_at' => now()->addDays(10),
        ]);
        $aktif = $user->apiTokens()->create([
            'name' => 'Token Aktif Uji',
            'token_hash' => hash('sha256', 'baru-1'),
            'abilities' => ApiToken::ABILITIES, 'expires_at' => now()->addDays(10),
        ]);

        $this->assertTrue($tanpaExpiry->isExpired());
        $this->assertFalse($tanpaExpiry->isActive());
        $this->assertFalse($tanpaAbilities->isExpired());
        $this->assertFalse($tanpaAbilities->isActive());
        $this->assertTrue($aktif->isActive());

        $this->actingAs($user)->get(route('api-tokens.index'))
            ->assertOk()
            ->assertSee('Token Lama Tanpa Expiry')
            ->assertSee('Kedaluwarsa')
            ->assertSee('Token Tanpa Abilities')
            ->assertSee('Nonaktif')
            ->assertSee('Token Aktif Uji')
            ->assertSee('Aktif');
    }

    public function test_wa_0062_dinormalisasi_di_form_dan_link(): void
    {
        $this->assertSame('081234567890', ManifestRules::normalizeWhatsapp('0062 812-3456-7890'));
        $this->assertSame('081234567890', ManifestRules::normalizeWhatsapp('+62 812-3456-7890'));
        $this->assertSame('081234567890', ManifestRules::normalizeWhatsapp('0812-3456-7890'));
        $this->assertTrue(ManifestRules::whatsappValid('006281234567890'));
        $this->assertSame('6281234567890', ManifestRules::whatsappInternational('006281234567890'));
        $this->assertSame('6281234567890', ManifestRules::whatsappInternational('081234567890'));

        // Data lama yang tersimpan mentah 0062... link-nya tetap benar.
        $invoice = ManualInvoice::create([
            'client_name' => 'PT Uji WA', 'client_whatsapp' => '006281234567890',
            'subtotal' => 100000, 'total' => 100000, 'paid_amount' => 0,
        ]);
        $this->assertStringStartsWith(
            'https://wa.me/6281234567890?text=', (string) $invoice->invoiceLink());

        $estimate = Estimate::create([
            'client_name' => 'PT Uji WA', 'client_whatsapp' => '006281234567890',
            'subtotal' => 100000, 'total' => 100000, 'status' => 'open',
        ]);
        $this->assertStringStartsWith(
            'https://wa.me/6281234567890?text=', (string) $estimate->estimateLink());

        $receipt = Receipt::create([
            'client_name' => 'PT Uji WA', 'client_whatsapp' => '006281234567890',
            'amount' => 100000, 'method' => 'Transfer',
        ]);
        $this->assertStringStartsWith(
            'https://wa.me/6281234567890?text=', (string) $receipt->receiptLink());

        // Form invoice/estimate/receipt: 0062 diterima dan tersimpan
        // ternormalisasi 08..., bukan mentah.
        $admin = User::factory()->operasional()->create();
        $this->actingAs($admin)->post(route('invoices.advance.store'), [
            'client_name' => 'PT Form WA',
            'client_whatsapp' => '0062 812-3456-7891',
            'items' => [['description' => 'Sewa bus', 'qty' => 1, 'rate' => 100000]],
        ])->assertRedirect();
        $this->assertSame('081234567891',
            ManualInvoice::where('client_name', 'PT Form WA')->firstOrFail()->client_whatsapp);

        $this->actingAs($admin)->post(route('invoices.advance.estimates.store'), [
            'client_name' => 'PT Form WA Estimate',
            'client_whatsapp' => '0062 812-3456-7892',
            'items' => [['description' => 'Sewa bus', 'qty' => 1, 'rate' => 100000]],
        ])->assertRedirect();
        $this->assertSame('081234567892',
            Estimate::where('client_name', 'PT Form WA Estimate')->firstOrFail()->client_whatsapp);

        $this->actingAs($admin)->post(route('invoices.advance.receipts.store'), [
            'client_name' => 'PT Form WA Receipt',
            'client_whatsapp' => '0062 812-3456-7893',
            'amount' => 100000,
        ])->assertRedirect();
        $this->assertSame('081234567893',
            Receipt::where('client_name', 'PT Form WA Receipt')->firstOrFail()->client_whatsapp);
    }

    public function test_estimate_kedaluwarsa_tidak_terhitung_open_di_ringkasan(): void
    {
        $buat = fn (array $extra) => Estimate::create(array_merge([
            'client_name' => 'PT Uji Estimate', 'subtotal' => 100000,
            'total' => 100000, 'status' => 'open',
        ], $extra));
        $buat(['expiry_date' => now()->subDay()->toDateString(), 'total' => 700000, 'subtotal' => 700000]);
        $buat(['expiry_date' => now()->toDateString(), 'total' => 200000, 'subtotal' => 200000]);
        $buat(['expiry_date' => null, 'total' => 300000, 'subtotal' => 300000]);
        $buat(['status' => 'closed', 'expiry_date' => now()->subDay()->toDateString(),
            'total' => 400000, 'subtotal' => 400000]);

        $summary = TempleModules::estimateSummary();
        $this->assertSame(4, $summary['total_count']);
        // Hari terakhir expiry + tanpa expiry = open; kemarin tidak.
        $this->assertSame(2, $summary['open_count']);
        $this->assertSame(500000, $summary['open_amount']);
        $this->assertSame(1, $summary['expired_count']);
        $this->assertSame(700000, $summary['expired_amount']);
        $this->assertSame(1, $summary['closed_count']);
    }
}
