<?php

namespace Tests\Feature;

use App\Models\InvoiceSetting;
use App\Models\InvoiceSigner;
use App\Models\Participant;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    use RefreshDatabase;

    private function scenario(): array
    {
        $admin = User::factory()->create();
        $trip = Trip::create([
            'name' => 'Open Trip Dufan Ancol',
            'departure_date' => '2027-01-17',
            'price_per_person' => 345000,
            'seat_quota' => 50,
            'meeting_points' => "Bundaran Sukaraja\nAlun-alun Cisaat",
        ]);
        $participant = $trip->participants()->create([
            'name' => 'Zahran', 'whatsapp' => '081200000000', 'pax' => 3,
            'meeting_point' => 'Alun-alun Cisaat', 'lead_source' => 'Instagram',
        ]);
        $participant->payments()->create(['amount' => 500000, 'paid_at' => '2026-12-16', 'note' => 'DP']);
        $participant->load('trip', 'payments');
        return [$admin, $trip, $participant];
    }

    public function test_invoice_text_and_wa_link_match_dp_simulation(): void
    {
        [, , $p] = $this->scenario();
        $this->assertMatchesRegularExpression('/^\d{11}$/', $p->invoiceNumber());
        $this->assertSame($p->invoiceNumber(), $p->fresh()->invoiceNumber()); // nomor acak tetap sama, tidak berubah tiap dibuka
        $text = $p->invoiceText();
        foreach (['Zahran','Open Trip Dufan Ancol','17 Januari 2027','3 orang','Alun-alun Cisaat','Rp1.035.000','Rp500.000','Rp535.000','SUDAH DP'] as $needle) {
            $this->assertStringContainsString($needle, $text);
        }
        $this->assertStringStartsWith('https://wa.me/6281200000000?text=', $p->invoiceLink());
        $this->assertStringContainsString(urlencode('Rp535.000'), $p->invoiceLink());
    }

    public function test_invoice_page_and_manifest_buttons_for_admin_only(): void
    {
        [$admin, $trip, $p] = $this->scenario();
        $this->get(route('participants.invoice', $p))->assertRedirect('/login');
        // GET tidak menerbitkan nomor; terbitkan lewat POST eksplisit.
        $this->actingAs($admin)->get(route('participants.invoice', $p))
            ->assertOk()->assertSee('BELUM TERBIT');
        $this->assertNull($p->fresh()->invoice_no);
        $this->actingAs($admin)->post(route('participants.invoice.issue', $p))
            ->assertRedirect(route('participants.invoice', $p));
        $this->actingAs($admin)->get(route('participants.invoice', $p))
            ->assertOk()->assertSee($p->invoiceNumber())->assertSee('INVOICE')
            ->assertSee('PT BINA BAROKAH SEJAHTERA')->assertSee('BAROKAH TOUR INDONESIA')
            ->assertSee('Jl. Bhayangkara Gotong Royong, Gg. Kencana No. 30, Sukabumi')
            ->assertSee('085930005544')->assertDontSee('Bandung')
            ->assertSee('Open Trip Dufan Ancol (3 pax) an Zahran')->assertSee('Ditagihkan kepada')
            ->assertSee('Keterangan')->assertSee('345.000,00')->assertSee('1.035.000,00')
            ->assertSee('Petunjuk Pembayaran')->assertSee('BANK MANDIRI 1820001197300')
            ->assertSee('Subtotal')->assertSee('Sisa Tagihan')->assertSee('535.000,00')
            ->assertSee('DP minimal 30')->assertSee('Syifa Indah')
            ->assertSee('Kirim Invoice via WA')->assertSee('Cetak / Simpan PDF')
            ->assertSee('Dibuat oleh: '.$admin->name);
        $this->actingAs($admin)->get(route('trips.show', $trip))
            ->assertOk()->assertSee('Kirim Invoice WA')->assertSee('Invoice');
    }

    public function test_invoice_becomes_lunas_after_pay_off_and_api_exposes_it(): void
    {
        [$admin, , $p] = $this->scenario();
        $p->payments()->create(['amount' => 535000, 'paid_at' => '2027-01-10', 'note' => 'Pelunasan']);
        $p->load('payments');
        $this->assertStringContainsString('LUNAS', $p->invoiceText());
        $this->assertStringContainsString('Sisa pelunasan: Rp0', $p->invoiceText());
        [, $token] = \App\Models\ApiToken::issue($admin);
        // GET invoice tidak menerbitkan; terbitkan eksplisit dulu.
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/participants/'.$p->id.'/invoice')
            ->assertOk()->assertJsonPath('data.invoice_number', null)
            ->assertJsonPath('data.invoice_issued', false);
        $p->issueInvoice($admin->name);
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/participants/'.$p->id.'/invoice')
            ->assertOk()->assertJsonPath('data.invoice_number', $p->fresh()->invoice_no)
            ->assertJsonPath('data.participant.status', 'Lunas');
    }

    public function test_invoice_settings_can_be_customized_by_admin(): void
    {
        [$admin, , $p] = $this->scenario();
        $this->get(route('invoice-settings.edit'))->assertRedirect('/login');
        $this->actingAs($admin)->get(route('invoice-settings.edit'))
            ->assertOk()->assertSee('Pengaturan Invoice')
            ->assertSee('Jl. Bhayangkara Gotong Royong, Gg. Kencana No. 30, Sukabumi')
            ->assertSee('Profil Penanda Tangan');

        $this->actingAs($admin)->put(route('invoice-settings.update'), [
            'company_name' => 'PT BINA BAROKAH SEJAHTERA',
            'brand_name' => 'BAROKAH TOUR INDONESIA',
            'address' => 'Jl. Contoh Custom No. 1, Sukabumi',
            'mobile' => '081200000000', 'telephone' => '', 'email' => 'admin@contoh.id',
            'website' => '', 'bank_name' => 'BANK BRI',
            'bank_account_number' => '1234567890', 'bank_account_name' => 'PT CONTOH',
            'terms' => "- DP minimal 50 %\n- Pelunasan H-3",
            'signer_name' => 'Syifa Indah',
        ])->assertRedirect(route('invoice-settings.edit'));

        $this->actingAs($admin)->get(route('participants.invoice', $p))
            ->assertOk()->assertSee('Jl. Contoh Custom No. 1, Sukabumi')
            ->assertSee('081200000000')->assertSee('BANK BRI 1234567890')
            ->assertSee('a.n PT CONTOH')->assertSee('DP minimal 50')
            ->assertDontSee('www.barokahtour.com');
        $this->assertStringContainsString('BANK BRI 1234567890', $p->fresh()->invoiceText());
    }

    public function test_issued_by_recorded_and_customizable_per_invoice_with_signer_profile(): void
    {
        [$admin, , $p] = $this->scenario();
        $admin->update(['name' => 'Zahran Admin']);
        $syntheticDefault = InvoiceSigner::storeSignature(UploadedFile::fake()->image('ttd-default-uji.png', 30, 30));
        InvoiceSigner::defaultSigner()->update(['signature_path' => $syntheticDefault]);
        // Pertama diterbitkan (POST): pembuat = admin login, penanda tangan default Syifa Indah + TTD.
        $this->actingAs($admin)->post(route('participants.invoice.issue', $p))->assertRedirect();
        $this->actingAs($admin)->get(route('participants.invoice', $p))->assertOk()
            ->assertSee('Dibuat oleh: Zahran Admin')->assertSee('Syifa Indah')
            // TTD default privat lewat signed URL, bukan file publik.
            ->assertSee('tanda-tangan/')->assertDontSee('images/tanda-tangan-syifa.jpg');
        $this->assertSame('Zahran Admin', $p->fresh()->invoice_issued_by);
        @unlink(storage_path('app/'.$syntheticDefault));

        // Upload profil penanda tangan baru (PNG transparan) lalu pilih per invoice.
        $png = UploadedFile::fake()->image('ttd-admin.png', 300, 120);
        $this->actingAs($admin)->post(route('invoice-signers.store'), [
            'name' => 'Admin Lain', 'signature' => $png,
        ])->assertRedirect(route('invoice-settings.edit'));
        $profile = InvoiceSigner::where('name', 'Admin Lain')->firstOrFail();
        $this->assertNotNull($profile->signature_path);
        $this->assertStringStartsWith('private/signatures/', $profile->signature_path);
        $this->assertFileExists(storage_path('app/'.$profile->signature_path));

        $this->actingAs($admin)->put(route('participants.invoice.update', $p), [
            'invoice_issued_by' => 'Teh Syifa',
            'invoice_signer_id' => $profile->id,
            'invoice_signer_name' => '',
        ])->assertRedirect(route('participants.invoice', $p));

        $fresh = $p->fresh();
        $this->assertSame('Teh Syifa', $fresh->invoice_issued_by);
        $this->assertSame('Admin Lain', $fresh->invoiceSigner());
        $this->assertStringContainsString('/tanda-tangan/'.$profile->id, $fresh->invoiceSignatureUrl());
        $this->assertStringContainsString('Dibuat oleh: Teh Syifa', $fresh->invoiceText());
        $this->actingAs($admin)->get(route('participants.invoice', $p))->assertOk()
            ->assertSee('Dibuat oleh: Teh Syifa')->assertSee('Admin Lain')
            ->assertSee('/tanda-tangan/'.$profile->id, false);

        // Nama manual melepas profil (gambar TTD orang lain tidak ikut).
        $this->actingAs($admin)->put(route('participants.invoice.update', $p), [
            'invoice_issued_by' => 'Teh Syifa',
            'invoice_signer_id' => $profile->id,
            'invoice_signer_name' => 'Nama Manual',
        ]);
        $this->assertNull($p->fresh()->invoice_signer_id);
        $this->assertSame('Nama Manual', $p->fresh()->invoiceSigner());
        $this->assertNull($p->fresh()->invoiceSignatureUrl());

        File::delete(storage_path('app/'.$profile->signature_path));
    }

    public function test_api_invoice_settings_signers_and_issuer(): void
    {
        [$admin, , $p] = $this->scenario();
        $admin->update(['name' => 'Admin API']);
        [, $token] = \App\Models\ApiToken::issue($admin);
        $auth = ['Authorization' => 'Bearer '.$token];

        $this->withHeaders($auth)->getJson('/api/invoice-settings')->assertOk()
            ->assertJsonPath('data.address', 'Jl. Bhayangkara Gotong Royong, Gg. Kencana No. 30, Sukabumi')
            ->assertJsonPath('data.mobile', '085930005544');
        $this->withHeaders($auth)->putJson('/api/invoice-settings', ['mobile' => '081299988877'])
            ->assertOk()->assertJsonPath('data.mobile', '081299988877');

        $this->withHeaders($auth)->getJson('/api/invoice-signers')->assertOk()
            ->assertJsonPath('data.0.name', 'Syifa Indah')
            ->assertJsonPath('data.0.is_default', true);

        $this->withHeaders($auth)->getJson('/api/participants/'.$p->id.'/invoice')->assertOk()
            ->assertJsonPath('data.invoice_issued', false)
            ->assertJsonPath('data.invoice_issued_by', null);
        $this->assertNull($p->fresh()->invoice_no);
        $this->assertNull($p->fresh()->invoice_issued_by);
        $this->withHeaders($auth)->postJson('/api/participants/'.$p->id.'/invoice/issue')->assertOk()
            ->assertJsonPath('data.invoice_issued', true)
            ->assertJsonPath('data.invoice_issued_by', 'Admin API');
        $this->withHeaders($auth)->getJson('/api/participants/'.$p->id.'/invoice')->assertOk()
            ->assertJsonPath('data.invoice_issued', true)
            ->assertJsonPath('data.invoice_issued_by', 'Admin API')
            ->assertJsonPath('data.invoice_signer_name', 'Syifa Indah');
    }
    public function test_live_preview_beside_invoice_edit_forms(): void
    {
        [$admin, , $p] = $this->scenario();

        // Pengaturan Invoice: form edit + preview live di sampingnya.
        $this->actingAs($admin)->get(route('invoice-settings.edit'))->assertOk()
            ->assertSee('Pratinjau Invoice (langsung)')
            ->assertSee('data-invoice-sheet', false)
            ->assertSee('data-pv="company_name"', false)
            ->assertSee('data-pv="bank_line"', false)
            ->assertSee('data-pv="terms"', false)
            ->assertSee('data-pv="signer_name"', false)
            ->assertSee('Open Trip Dufan Ancol (3 pax) an Contoh Peserta')
            ->assertSee('berubah langsung mengikuti editan');

        // Custom per invoice: form edit + lembar invoice preview live,
        // opsi profil membawa nama + gambar TTD untuk JS.
        $this->actingAs($admin)->get(route('participants.invoice', $p))->assertOk()
            ->assertSee('Edit / Sesuaikan invoice ini')
            ->assertSee('Pratinjau invoice berubah langsung mengikuti editan')
            ->assertSee('data-invoice-sheet', false)
            ->assertSee('data-name="Syifa Indah"', false)
            ->assertSee('name="invoice_issued_by"', false)
            ->assertSee('name="invoice_signer_name"', false);
    }

    public function test_signer_selection_rule_is_shared_and_sheet_is_tidy(): void
    {
        [$admin, , $p] = $this->scenario();
        $profile = InvoiceSigner::create([
            'name' => 'Admin Lain', 'signature_path' => 'private/signatures/contoh.png',
        ]);

        // Profil menang bila nama manual kosong/sama; nama manual beda
        // melepas profil + TTD-nya; tanpa pilihan = null (lama dipertahankan).
        $this->assertSame($profile->id,
            InvoiceSigner::resolveSelection($profile->id, null)['id']);
        $this->assertSame($profile->id,
            InvoiceSigner::resolveSelection($profile->id, 'Admin Lain')['id']);
        $manual = InvoiceSigner::resolveSelection($profile->id, 'Nama Manual');
        $this->assertNull($manual['id']);
        $this->assertSame('Nama Manual', $manual['name']);
        $this->assertNull($manual['signature_path']);
        $this->assertNull(InvoiceSigner::resolveSelection(null, '  '));

        $this->assertStringNotContainsString('Page 1 of 1', file_get_contents(resource_path('views/invoices/_sheet.blade.php')));
        // Lembar invoice: meta sejajar grid, tanpa hack spasi/nbsp lama.
        $this->actingAs($admin)->get(route('participants.invoice', $p))->assertOk()
            ->assertSee('class="meta-row"', false)
            ->assertSee('Nomor Invoice')
            ->assertDontSee('nolabel', false)
            ->assertDontSee('&nbsp;&nbsp;', false)
            // Kelengkapan invoice profesional di lembar cetak.
            ->assertSee('SUDAH DP')
            ->assertSee('Terbilang')
            ->assertSee('# Satu juta tiga puluh lima ribu Rupiah #')
            ->assertSee('pada berita transfer')
            ->assertSee('Terima kasih atas kepercayaan Anda.')
            ->assertSee('class="sheet-footer"', false)
            // Tampilan premium: pita hero navy + kartu logo asli.
            ->assertSee('class="hero"', false)
            ->assertSee('class="logo-card"', false)
            ->assertSee('Ingat Liburan, Ingat Barokah Tour Indonesia');
    }

    public function test_terbilang_rupiah(): void
    {
        $this->assertSame('Nol Rupiah', \App\Support\Rupiah::terbilang(0));
        $this->assertSame('Sebelas ribu Rupiah', \App\Support\Rupiah::terbilang(11000));
        $this->assertSame('Seratus lima belas ribu Rupiah', \App\Support\Rupiah::terbilang(115000));
        $this->assertSame('Satu juta tiga puluh lima ribu Rupiah', \App\Support\Rupiah::terbilang(1035000));
        $this->assertSame('Dua miliar lima ratus juta Rupiah', \App\Support\Rupiah::terbilang(2500000000));
    }
}
