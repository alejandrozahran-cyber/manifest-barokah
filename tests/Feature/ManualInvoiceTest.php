<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\InvoiceSigner;
use App\Models\ManualInvoice;
use App\Models\ManualInvoiceItem;
use App\Models\Participant;
use App\Models\Trip;
use App\Models\User;
use App\Support\DatabaseBackup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Invoice Advance: invoice buatan sendiri satu per satu, bebas
 * untuk apa saja (sewa bus, gathering, study tour, event, dll).
 */
class ManualInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'client_name' => 'PT Maju Bersama',
            'client_whatsapp' => '0812-3456-7890',
            'category' => 'Sewa Bus',
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(3)->toDateString(),
            'items' => [
                ['description' => 'Sewa bus pariwisata 2 hari', 'qty' => 2, 'rate' => 1500000],
                ['description' => 'BBM dan tol', 'qty' => 1, 'rate' => 500000],
            ],
            'paid' => 1000000,
            'paid_date' => now()->toDateString(),
            'notes' => 'Harga sudah termasuk parkir.',
        ], $overrides);
    }

    private function createViaWeb(User $admin, array $overrides = []): ManualInvoice
    {
        $this->actingAs($admin)
            ->post(route('invoices.advance.store'), $this->payload($overrides))
            ->assertRedirect();

        return ManualInvoice::with('items')->latest('id')->firstOrFail();
    }

    public function test_rumus_item_subtotal_total_dan_sisa(): void
    {
        $admin = User::factory()->create(['name' => 'Zahran Admin']);
        $invoice = $this->createViaWeb($admin);

        // amount = qty x rate; subtotal = jumlah amount; total = subtotal;
        // sisa = total - paid.
        $this->assertSame(3000000, (int) $invoice->items[0]->amount);
        $this->assertSame(500000, (int) $invoice->items[1]->amount);
        $this->assertSame(3500000, (int) $invoice->subtotal);
        $this->assertSame(3500000, (int) $invoice->total);
        $this->assertSame(3500000, $invoice->subtotalFromItems());
        $this->assertSame(1000000, $invoice->paid());
        $this->assertSame(2500000, $invoice->balanceDue());
        $this->assertSame('belum', $invoice->status());
        $this->assertSame('Belum Lunas', $invoice->statusLabel());
        // Kategori bebas, WA ternormalisasi, pembuat = admin login,
        // penanda tangan default Syifa Indah.
        $this->assertSame('Sewa Bus', $invoice->category);
        $this->assertSame('081234567890', $invoice->client_whatsapp);
        $this->assertSame('Zahran Admin', $invoice->issued_by);
        $this->assertSame('Syifa Indah', $invoice->signerName());
        $this->assertNotNull($invoice->signer_id);
        // Qty desimal: 1,5 x Rp1.000.000 = Rp1.500.000.
        $this->assertSame(1500000, ManualInvoiceItem::amountFor(1.5, 1000000));
    }

    public function test_status_lunas_dan_overdue(): void
    {
        $admin = User::factory()->create();

        $lunas = $this->createViaWeb($admin, [
            'client_name' => 'Klien Lunas',
            'invoice_date' => now()->subDays(2)->toDateString(),
            'due_date' => now()->subDay()->toDateString(),
            'paid' => 3500000,
        ]);
        // Sisa 0 = lunas, walau jatuh tempo sudah lewat.
        $this->assertSame(0, $lunas->balanceDue());
        $this->assertSame('lunas', $lunas->status());
        $this->assertSame('Lunas', $lunas->statusLabel());

        $overdue = $this->createViaWeb($admin, [
            'client_name' => 'Klien Telat',
            'category' => 'Gathering',
            'invoice_date' => now()->subDays(2)->toDateString(),
            'due_date' => now()->subDay()->toDateString(),
            'paid' => 500000,
        ]);
        // Jatuh tempo lewat + sisa > 0 = overdue.
        $this->assertSame('overdue', $overdue->status());
        $this->assertSame('Overdue', $overdue->statusLabel());

        // Jatuh tempo hari ini belum overdue.
        $hariIni = $this->createViaWeb($admin, [
            'client_name' => 'Klien Hari Ini',
            'due_date' => now()->toDateString(),
            'paid' => 0,
        ]);
        $this->assertSame('belum', $hariIni->status());

        // Filter status di query.
        $this->assertSame([$lunas->id], ManualInvoice::query()->status('lunas')->pluck('id')->all());
        $this->assertSame([$overdue->id], ManualInvoice::query()->status('overdue')->pluck('id')->all());
        $this->assertEqualsCanonicalizing(
            [$hariIni->id], ManualInvoice::query()->status('belum')->pluck('id')->all());
    }

    public function test_nomor_acak_11_digit_unik_dan_tidak_tabrakan_peserta(): void
    {
        $admin = User::factory()->create();
        $trip = Trip::create([
            'name' => 'Open Trip Dufan Ancol',
            'departure_date' => now()->addMonth()->toDateString(),
            'price_per_person' => 345000, 'seat_quota' => 50,
        ]);
        $participant = $trip->participants()->create([
            'name' => 'Peserta', 'whatsapp' => '081200000000', 'pax' => 1,
        ]);
        $participant->issueInvoice($admin->name);

        $satu = $this->createViaWeb($admin, ['client_name' => 'Klien Satu']);
        $dua = $this->createViaWeb($admin, ['client_name' => 'Klien Dua']);

        foreach ([$satu, $dua] as $invoice) {
            $this->assertMatchesRegularExpression('/^\d{11}$/', $invoice->invoice_no);
            $this->assertNotSame($participant->fresh()->invoice_no, $invoice->invoice_no);
        }
        $this->assertNotSame($satu->invoice_no, $dua->invoice_no);
    }

    public function test_paid_melebihi_total_ditolak_web_dan_api(): void
    {
        $admin = User::factory()->create();
        [, $token] = \App\Models\ApiToken::issue($admin);

        $this->actingAs($admin)
            ->post(route('invoices.advance.store'), $this->payload(['paid' => 3500001]))
            ->assertSessionHasErrors('paid');
        $this->assertSame(0, ManualInvoice::count());

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/manual-invoices', $this->payload(['paid' => 9999999]))
            ->assertUnprocessable()->assertJsonValidationErrors('paid');
        $this->assertSame(0, ManualInvoice::count());
    }

    public function test_web_crud_advance_dan_tombol_di_dashboard_invoice(): void
    {
        $admin = User::factory()->create(['name' => 'Zahran Admin']);

        // Tamu tidak bisa membuka halaman Advance.
        $this->get(route('invoices.advance.index'))->assertRedirect('/login');
        $this->get(route('invoices.advance.create'))->assertRedirect('/login');

        // Tombol Advance menonjol di halaman Invoice peserta.
        $this->actingAs($admin)->get(route('invoices.dashboard'))->assertOk()
            ->assertSee('Buat Invoice Lanjutan')
            ->assertSee('Invoice Lanjutan')
            ->assertSee(route('invoices.advance.create'), false);

        // Form buat: item dinamis, kategori bebas + saran, preview live.
        $this->actingAs($admin)->get(route('invoices.advance.create'))->assertOk()
            ->assertSee('Buat Invoice')
            ->assertSee('Sewa Bus')->assertSee('Gathering')->assertSee('Study Tour')
            ->assertSee('items[0][description]', false)
            ->assertSee('Tambah Item')
            ->assertSee('Pratinjau Invoice (langsung)')
            ->assertSee('data-invoice-sheet', false)
            ->assertSee('PT BINA BAROKAH SEJAHTERA');

        $invoice = $this->createViaWeb($admin);

        // Daftar Advance: cari/status/kategori + ringkasan.
        $this->actingAs($admin)->get(route('invoices.advance.index'))->assertOk()
            ->assertSee('PT Maju Bersama')->assertSee('Sewa Bus')
            ->assertSee('Belum Lunas')->assertSee('Rp2.500.000');
        $this->actingAs($admin)
            ->get(route('invoices.advance.index', ['q' => 'Maju', 'status' => 'belum', 'category' => 'Sewa Bus']))
            ->assertOk()->assertSee('PT Maju Bersama');
        $this->actingAs($admin)
            ->get(route('invoices.advance.index', ['status' => 'lunas']))
            ->assertOk()->assertDontSee('PT Maju Bersama');

        // Lihat/cetak: lembar format Barokah, item multi-baris,
        // kategori, jatuh tempo, catatan, tombol WA + cetak.
        $this->actingAs($admin)->get(route('invoices.advance.show', $invoice))->assertOk()
            ->assertSee('INVOICE')->assertSee('PT Maju Bersama')->assertSee('Sewa Bus')
            ->assertSee($invoice->invoice_no)
            ->assertSee('Sewa bus pariwisata 2 hari')->assertSee('BBM dan tol')
            ->assertSee('3.000.000,00')->assertSee('3.500.000,00')->assertSee('2.500.000,00')
            ->assertSee('Jatuh Tempo')->assertSee('Catatan')->assertSee('Harga sudah termasuk parkir.')
            ->assertSee('Syifa Indah')->assertSee('Dibuat oleh: Zahran Admin')
            ->assertSee('Kirim Invoice via WA')->assertSee('Cetak / Simpan PDF')
            ->assertSee('https://wa.me/6281234567890?text=', false);

        // Edit: ganti item + lunasi.
        $this->actingAs($admin)->get(route('invoices.advance.edit', $invoice))->assertOk()
            ->assertSee('Edit Invoice Lanjutan')->assertSee('PT Maju Bersama');
        $this->actingAs($admin)->put(route('invoices.advance.update', $invoice), $this->payload([
            'category' => 'Event',
            'items' => [['description' => 'Paket event kantor', 'qty' => 1, 'rate' => 2000000]],
            'paid' => 2000000,
        ]))->assertRedirect(route('invoices.advance.show', $invoice));
        $fresh = $invoice->fresh();
        $this->assertSame('Event', $fresh->category);
        $this->assertSame(2000000, (int) $fresh->total);
        $this->assertSame('lunas', $fresh->status());
        $this->assertSame(1, $fresh->items()->count());

        // Hapus: soft delete, hilang dari daftar.
        $this->actingAs($admin)->delete(route('invoices.advance.destroy', $invoice))
            ->assertRedirect(route('invoices.advance.index'));
        $this->assertSoftDeleted('manual_invoices', ['id' => $invoice->id]);
        $this->actingAs($admin)->get(route('invoices.advance.index'))->assertOk()
            ->assertViewHas('invoices', fn ($invoices) => ! $invoices->getCollection()->contains('id', $invoice->id));

        // Audit log create/update/delete tercatat.
        foreach (['manual_invoice.created', 'manual_invoice.updated', 'manual_invoice.deleted'] as $action) {
            $this->assertTrue(
                AuditLog::where('action', $action)->where('subject_id', $invoice->id)->exists(),
                "Audit log $action tidak tercatat");
        }
    }

    public function test_api_crud_kontrak_dan_auth(): void
    {
        $admin = User::factory()->create(['name' => 'Admin API']);
        [, $token] = \App\Models\ApiToken::issue($admin);
        $auth = ['Authorization' => 'Bearer '.$token];

        // Tanpa token: 401.
        $this->getJson('/api/manual-invoices')->assertUnauthorized();
        $this->postJson('/api/manual-invoices', $this->payload())->assertUnauthorized();

        // POST buat.
        $created = $this->withHeaders($auth)
            ->postJson('/api/manual-invoices', $this->payload(['category' => 'Study Tour']))
            ->assertCreated()
            ->assertJsonPath('data.client_name', 'PT Maju Bersama')
            ->assertJsonPath('data.category', 'Study Tour')
            ->assertJsonPath('data.subtotal', 3500000)
            ->assertJsonPath('data.total', 3500000)
            ->assertJsonPath('data.paid', 1000000)
            ->assertJsonPath('data.balance_due', 2500000)
            ->assertJsonPath('data.status', 'belum')
            ->assertJsonPath('data.status_label', 'Belum Lunas')
            ->assertJsonPath('data.items.0.description', 'Sewa bus pariwisata 2 hari')
            ->assertJsonPath('data.items.0.qty', 2)
            ->assertJsonPath('data.items.0.rate', 1500000)
            ->assertJsonPath('data.items.0.amount', 3000000)
            ->assertJsonPath('data.issued_by', 'Admin API')
            ->assertJsonPath('data.signer_name', 'Syifa Indah')
            ->json('data');
        $this->assertMatchesRegularExpression('/^\d{11}$/', $created['invoice_no']);
        $this->assertNotNull($created['signer_id']);
        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', $created['invoice_link']);
        $id = $created['id'];

        // GET daftar: {data:{summary,invoices}} + filter q/status/category.
        $this->withHeaders($auth)->getJson('/api/manual-invoices')->assertOk()
            ->assertJsonPath('data.summary.total_count', 1)
            ->assertJsonPath('data.summary.belum_count', 1)
            ->assertJsonPath('data.summary.money_in', 1000000)
            ->assertJsonPath('data.summary.outstanding', 2500000)
            ->assertJsonPath('data.invoices.0.id', $id);
        $this->withHeaders($auth)
            ->getJson('/api/manual-invoices?q=Maju&status=belum&category=Study%20Tour')
            ->assertOk()->assertJsonCount(1, 'data.invoices');
        $this->withHeaders($auth)->getJson('/api/manual-invoices?status=lunas')
            ->assertOk()->assertJsonCount(0, 'data.invoices');

        // GET satu.
        $this->withHeaders($auth)->getJson('/api/manual-invoices/'.$id)->assertOk()
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.invoice_no', $created['invoice_no']);

        // PUT edit: lunasi + penanda tangan manual.
        $this->withHeaders($auth)->putJson('/api/manual-invoices/'.$id, $this->payload([
            'category' => 'Study Tour',
            'paid' => 3500000,
            'signer_id' => null,
            'signer_name' => 'Penanda Manual',
        ]))->assertOk()
            ->assertJsonPath('data.status', 'lunas')
            ->assertJsonPath('data.balance_due', 0)
            ->assertJsonPath('data.signer_id', null)
            ->assertJsonPath('data.signer_name', 'Penanda Manual')
            ->assertJsonPath('data.signature_url', null);

        // DELETE: soft delete, sesudahnya 404.
        $this->withHeaders($auth)->deleteJson('/api/manual-invoices/'.$id)->assertOk();
        $this->assertSoftDeleted('manual_invoices', ['id' => $id]);
        $this->withHeaders($auth)->getJson('/api/manual-invoices/'.$id)->assertNotFound();
        $this->withHeaders($auth)->getJson('/api/manual-invoices')->assertOk()
            ->assertJsonPath('data.summary.total_count', 0)
            ->assertJsonCount(0, 'data.invoices');
    }

    public function test_teks_wa_lengkap_dan_tanpa_nomor(): void
    {
        $admin = User::factory()->create(['name' => 'Zahran Admin']);
        $invoice = $this->createViaWeb($admin);

        $text = $invoice->invoiceText();
        foreach ([
            'PT Maju Bersama', 'INVOICE', $invoice->invoice_no,
            'Jenis layanan: Sewa Bus',
            'Sewa bus pariwisata 2 hari — 2 x Rp1.500.000 = Rp3.000.000',
            'BBM dan tol — 1 x Rp500.000 = Rp500.000',
            'Subtotal: Rp3.500.000', 'Total tagihan: Rp3.500.000',
            'Sudah dibayar: Rp1.000.000', 'Sisa pelunasan: Rp2.500.000',
            'Status: BELUM LUNAS', 'Jatuh tempo:',
            'Catatan: Harga sudah termasuk parkir.',
            'Dibuat oleh: Zahran Admin', 'BANK MANDIRI',
        ] as $needle) {
            $this->assertStringContainsString($needle, $text);
        }
        $this->assertStringStartsWith(
            'https://wa.me/6281234567890?text=', $invoice->invoiceLink());

        // Tanpa nomor WA: invoice tetap bisa dibuat, link WA kosong.
        $tanpaWa = $this->createViaWeb($admin, [
            'client_name' => 'Klien Tanpa WA', 'client_whatsapp' => '',
            'category' => 'Lainnya',
        ]);
        $this->assertNull($tanpaWa->client_whatsapp);
        $this->assertNull($tanpaWa->invoiceLink());
        $this->assertNull($tanpaWa->toApiArray()['invoice_link']);
        $this->actingAs($admin)->get(route('invoices.advance.show', $tanpaWa))->assertOk()
            ->assertDontSee('Kirim Invoice via WA');

        // Nomor WA ngawur ditolak, format +62 diterima.
        $this->actingAs($admin)->post(route('invoices.advance.store'),
            $this->payload(['client_whatsapp' => 'bukan-nomor']))
            ->assertSessionHasErrors('client_whatsapp');
        $plus62 = $this->createViaWeb($admin, [
            'client_name' => 'Klien Plus62', 'client_whatsapp' => '+62 812-3456-7890',
        ]);
        $this->assertSame('081234567890', $plus62->client_whatsapp);
    }

    public function test_pilih_profil_penanda_tangan_dan_backup(): void
    {
        $admin = User::factory()->create();
        $profile = InvoiceSigner::create(['name' => 'Admin Lain']);

        $invoice = $this->createViaWeb($admin, [
            'signer_id' => $profile->id, 'signer_name' => '',
            'issued_by' => 'Teh Syifa',
        ]);
        $this->assertSame($profile->id, $invoice->signer_id);
        $this->assertSame('Admin Lain', $invoice->signerName());
        $this->assertSame('Teh Syifa', $invoice->issued_by);

        // Nama manual yang beda melepas profil (TTD orang lain tidak ikut).
        $invoice->setInvoiceSigner($profile->id, 'Nama Manual');
        $this->assertNull($invoice->fresh()->signer_id);
        $this->assertSame('Nama Manual', $invoice->fresh()->signerName());

        // Ikut backup database.
        $this->assertArrayHasKey('manual_invoices', DatabaseBackup::TABLES);
        $this->assertArrayHasKey('manual_invoice_items', DatabaseBackup::TABLES);
        [$data] = DatabaseBackup::exportTables();
        $this->assertCount(1, $data['manual_invoices']);
        $this->assertCount(2, $data['manual_invoice_items']);
    }

    public function test_matematika_discount_tax_contoh_persis(): void
    {
        $admin = User::factory()->create();
        [, $token] = \App\Models\ApiToken::issue($admin);
        $auth = ['Authorization' => 'Bearer '.$token];

        // Item 2x500.000 + 1x300.000 = 1.300.000; discount 10% = 130.000;
        // tax 11% dari 1.170.000 = 128.700; total = 1.298.700;
        // paid 500.000; sisa = 798.700. Angka total/subtotal/amount
        // kiriman klien yang ngawur harus diabaikan server.
        $data = $this->withHeaders($auth)->postJson('/api/manual-invoices', [
            'client_name' => 'Klien Diskon Pajak',
            'client_whatsapp' => '081234567890',
            'category' => 'Gathering',
            'invoice_date' => now()->toDateString(),
            'items' => [
                ['description' => 'Paket gathering', 'qty' => 2, 'rate' => 500000, 'amount' => 1],
                ['description' => 'Sound system', 'qty' => 1, 'rate' => 300000, 'amount' => 1],
            ],
            'discount_percent' => 10,
            'discount_amount' => 999999,
            'tax_percent' => 11,
            'tax_amount' => 999999,
            'subtotal' => 1, 'total' => 1, 'balance_due' => 1,
            'paid' => 500000,
        ])->assertCreated()
            ->assertJsonPath('data.items.0.amount', 1000000)
            ->assertJsonPath('data.items.1.amount', 300000)
            ->assertJsonPath('data.subtotal', 1300000)
            ->assertJsonPath('data.discount_percent', 10)
            ->assertJsonPath('data.discount_amount', 130000)
            ->assertJsonPath('data.tax_percent', 11)
            ->assertJsonPath('data.tax_amount', 128700)
            ->assertJsonPath('data.total', 1298700)
            ->assertJsonPath('data.paid', 500000)
            ->assertJsonPath('data.balance_due', 798700)
            ->json('data');

        $invoice = ManualInvoice::findOrFail($data['id']);
        $text = $invoice->invoiceText();
        foreach ([
            'Subtotal: Rp1.300.000', 'Diskon (10%): -Rp130.000',
            'Pajak (11%): Rp128.700', 'Total tagihan: Rp1.298.700',
            'Sisa pelunasan: Rp798.700',
        ] as $needle) {
            $this->assertStringContainsString($needle, $text);
        }

        // Lembar invoice: baris Discount/Tax tampil.
        $this->actingAs($admin)->get(route('invoices.advance.show', $invoice))->assertOk()
            ->assertSee('Diskon (10%)')->assertSee('130.000,00')
            ->assertSee('Pajak (11%)')->assertSee('128.700,00')
            ->assertSee('1.298.700,00')->assertSee('798.700,00');

        // Mode nominal: persen kosong, nominal dipakai apa adanya.
        $nominal = $this->createViaWeb($admin, [
            'client_name' => 'Klien Nominal',
            'items' => [['description' => 'Sewa bus', 'qty' => 1, 'rate' => 1000000]],
            'discount_percent' => null, 'discount_amount' => 100000,
            'tax_percent' => null, 'tax_amount' => 50000,
            'paid' => 950000,
        ]);
        $this->assertNull($nominal->discountPercent());
        $this->assertSame(100000, (int) $nominal->discount_amount);
        $this->assertSame(50000, (int) $nominal->tax_amount);
        $this->assertSame(950000, (int) $nominal->total); // 1.000.000-100.000+50.000
        $this->assertSame('lunas', $nominal->status());

        // Discount melebihi subtotal ditolak (web + API).
        $this->actingAs($admin)->post(route('invoices.advance.store'), $this->payload([
            'items' => [['description' => 'Item', 'qty' => 1, 'rate' => 100000]],
            'discount_amount' => 100001, 'paid' => 0,
        ]))->assertSessionHasErrors('discount_amount');
        $this->withHeaders($auth)->postJson('/api/manual-invoices', [
            'client_name' => 'Klien Diskon Berlebih',
            'items' => [['description' => 'Item', 'qty' => 1, 'rate' => 100000]],
            'discount_amount' => 200000,
        ])->assertUnprocessable()->assertJsonValidationErrors('discount_amount');

        // Edit item: persen lama dihitung ulang dari subtotal baru.
        $this->withHeaders($auth)->putJson('/api/manual-invoices/'.$invoice->id, [
            'items' => [['description' => 'Paket baru', 'qty' => 1, 'rate' => 2000000]],
            'paid' => 0,
        ])->assertOk()
            ->assertJsonPath('data.subtotal', 2000000)
            ->assertJsonPath('data.discount_amount', 200000)
            ->assertJsonPath('data.tax_amount', 198000) // 11% dari 1.800.000
            ->assertJsonPath('data.total', 1998000);
    }

    public function test_invoice_peserta_tidak_berubah(): void
    {
        $admin = User::factory()->create();
        $trip = Trip::create([
            'name' => 'Open Trip Dufan Ancol',
            'departure_date' => now()->addMonth()->toDateString(),
            'price_per_person' => 345000, 'seat_quota' => 50,
        ]);
        $participant = $trip->participants()->create([
            'name' => 'Zahran', 'whatsapp' => '081200000000', 'pax' => 2,
        ]);
        $participant->issueInvoice($admin->name);

        // Lembar peserta: satu baris item, jatuh tempo H-5, catatan kosong tersembunyi, tanpa diskon/pajak Advance.
        $this->actingAs($admin)->get(route('participants.invoice', $participant))->assertOk()
            ->assertSee('Open Trip Dufan Ancol (2 pax) an Zahran')
            ->assertSee('690.000,00')
            ->assertSee('Jatuh Tempo')
            ->assertSee('data-pv-line="notes" style="margin-bottom:14px;display:none"', false)
            ->assertDontSee('data-pv-line="discount"', false)
            ->assertDontSee('data-pv-line="tax"', false);
    }
}
