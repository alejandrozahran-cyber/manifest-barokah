<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\Estimate;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\ManualInvoice;
use App\Models\ManualInvoiceItem;
use App\Models\PurchaseOrder;
use App\Models\Receipt;
use App\Models\User;
use App\Support\DatabaseBackup;
use App\Support\DocumentNumbers;
use App\Support\TempleModules;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Regresi audit modul InvoiceTemple + Invoice Advance:
 * stok PO, paid vs kwitansi, balapan convert/hapus, idempotency,
 * overflow/desimal, referensi soft-deleted, Sampah, pagination,
 * backup, tanggal, audit atomik, CSP, LIKE, Rp0, nomor dokumen.
 */
class AuditTempleFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['name' => 'Admin Audit']);
    }

    private function headers(array $extra = []): array
    {
        [, $plain] = ApiToken::issue($this->admin);

        return array_merge(['Authorization' => 'Bearer '.$plain], $extra);
    }

    private function invoicePayload(array $overrides = []): array
    {
        return array_merge([
            'client_name' => 'PT Uji',
            'invoice_date' => now()->toDateString(),
            'items' => [['description' => 'Sewa bus', 'qty' => 1, 'rate' => 1000000]],
            'paid' => 0,
        ], $overrides);
    }

    private function createInvoice(array $overrides = []): ManualInvoice
    {
        $this->actingAs($this->admin)
            ->post(route('invoices.advance.store'), $this->invoicePayload($overrides))
            ->assertRedirect();

        return ManualInvoice::latest('id')->firstOrFail();
    }

    private function createPoWithStock(int $qty = 10, string $status = 'draft'): array
    {
        $item = InventoryItem::create(['name' => 'Snack', 'unit' => 'box', 'stock' => 5]);
        $this->actingAs($this->admin)->post(route('invoices.advance.purchase-orders.store'), [
            'vendor_name' => 'CV Uji',
            'status' => $status,
            'items' => [[
                'description' => 'Snack', 'qty' => $qty, 'rate' => 10000,
                'inventory_item_id' => $item->id,
            ]],
        ])->assertRedirect();

        return [PurchaseOrder::latest('id')->firstOrFail(), $item];
    }

    public function test_po_received_edit_draft_convert_hapus_restore_stok_selalu_benar(): void
    {
        [$po, $item] = $this->createPoWithStock(10);
        $this->actingAs($this->admin)
            ->post(route('invoices.advance.purchase-orders.convert', $po));
        $this->assertSame(15, $item->fresh()->stockValue());

        // Edit qty PO received 10 -> 4: stok turun 6, bukan tetap.
        $this->actingAs($this->admin)->put(
            route('invoices.advance.purchase-orders.update', $po), [
                'vendor_name' => 'CV Uji', 'status' => 'received',
                'items' => [[
                    'description' => 'Snack', 'qty' => 4, 'rate' => 10000,
                    'inventory_item_id' => $item->id,
                ]],
            ])->assertRedirect();
        $this->assertSame(9, $item->fresh()->stockValue());

        // Balik ke draft membalikkan stok; convert lagi menambah
        // tepat qty saat itu, tidak dobel.
        $this->actingAs($this->admin)->put(
            route('invoices.advance.purchase-orders.update', $po), [
                'vendor_name' => 'CV Uji', 'status' => 'draft',
                'items' => [[
                    'description' => 'Snack', 'qty' => 4, 'rate' => 10000,
                    'inventory_item_id' => $item->id,
                ]],
            ]);
        $this->assertSame(5, $item->fresh()->stockValue());
        $this->assertNull($po->fresh()->converted_at);
        $this->actingAs($this->admin)
            ->post(route('invoices.advance.purchase-orders.convert', $po));
        $this->actingAs($this->admin)
            ->post(route('invoices.advance.purchase-orders.convert', $po));
        $this->assertSame(9, $item->fresh()->stockValue());

        // Hapus PO received membalikkan stok; pulihkan menambah lagi.
        $this->actingAs($this->admin)
            ->delete(route('invoices.advance.purchase-orders.destroy', $po));
        $this->assertSame(5, $item->fresh()->stockValue());
        $this->actingAs($this->admin)
            ->post(route('trash.purchase-orders.restore', $po->id))
            ->assertRedirect();
        $this->assertSame(9, $item->fresh()->stockValue());
        $this->assertSame('received', $po->fresh()->status);
    }

    public function test_po_buat_langsung_received_dan_hapus_saat_stok_terpakai_ditolak(): void
    {
        [$po, $item] = $this->createPoWithStock(10, 'received');
        $this->assertSame(15, $item->fresh()->stockValue());
        $this->assertNotNull($po->fresh()->converted_at);

        // Stok terpakai 12, sisa 3: menghapus PO (balik 10) ditolak.
        $this->actingAs($this->admin)->post(
            route('invoices.advance.inventory.movement', $item),
            ['type' => 'out', 'qty' => 12]);
        $this->actingAs($this->admin)
            ->delete(route('invoices.advance.purchase-orders.destroy', $po))
            ->assertSessionHasErrors('qty');
        $this->assertSame(3, $item->fresh()->stockValue());
        $this->assertNotSoftDeleted('purchase_orders', ['id' => $po->id]);
    }

    public function test_paid_sinkron_kwitansi_dan_form_lama_tidak_menimpa(): void
    {
        $invoice = $this->createInvoice(['paid' => 400000]);
        $this->actingAs($this->admin)->post(route('invoices.advance.receipts.store'), [
            'manual_invoice_id' => $invoice->id, 'amount' => 600000,
        ])->assertRedirect();
        $this->assertSame(1000000, (int) $invoice->fresh()->paid_amount);

        // Form lama dibuka saat paid 400rb, disimpan tanpa mengubah
        // paid: kwitansi 600rb tidak boleh hilang.
        $this->actingAs($this->admin)->put(
            route('invoices.advance.update', $invoice),
            $this->invoicePayload([
                'client_name' => 'PT Uji Baru',
                'paid' => 400000, 'expected_paid' => 400000,
            ]))->assertRedirect();
        $this->assertSame(1000000, (int) $invoice->fresh()->paid_amount);
        $this->assertSame('PT Uji Baru', $invoice->fresh()->client_name);

        // Paid di bawah total kwitansi ditolak.
        $this->actingAs($this->admin)->put(
            route('invoices.advance.update', $invoice),
            $this->invoicePayload(['paid' => 500000]))
            ->assertSessionHasErrors('paid');
        $this->assertSame(1000000, (int) $invoice->fresh()->paid_amount);

        // Hapus kwitansi dua kali (balapan) hanya mengurangi sekali.
        $receipt = Receipt::firstOrFail();
        TempleModules::deleteReceipt($receipt, '');
        TempleModules::deleteReceipt($receipt, '');
        $this->assertSame(400000, (int) $invoice->fresh()->paid_amount);

        // Pulihkan kwitansi dari Sampah memasukkan nominal lagi.
        $this->actingAs($this->admin)
            ->post(route('trash.receipts.restore', $receipt->id))->assertRedirect();
        $this->assertSame(1000000, (int) $invoice->fresh()->paid_amount);
    }

    public function test_convert_estimate_signer_idempoten_dan_invoice_sampah_dipulihkan(): void
    {
        $this->actingAs($this->admin)->post(route('invoices.advance.estimates.store'), [
            'client_name' => 'PT Estimate',
            'signer_name' => 'Penanda Manual',
            'items' => [['description' => 'Jasa', 'qty' => 1, 'rate' => 500000]],
        ])->assertRedirect();
        $estimate = Estimate::firstOrFail();
        $this->assertSame('Penanda Manual', $estimate->signer_name);

        $this->actingAs($this->admin)
            ->post(route('invoices.advance.estimates.convert', $estimate));
        $this->actingAs($this->admin)
            ->post(route('invoices.advance.estimates.convert', $estimate));
        $this->assertSame(1, ManualInvoice::count());
        $invoice = ManualInvoice::firstOrFail();
        $this->assertSame('Penanda Manual', $invoice->signer_name);
        $this->assertSame($estimate->id, (int) $invoice->source_estimate_id);

        // Estimate ter-convert tidak bisa diedit menyimpang dari invoice.
        $this->actingAs($this->admin)->put(
            route('invoices.advance.estimates.update', $estimate), [
                'client_name' => 'PT Berubah',
                'items' => [['description' => 'Jasa', 'qty' => 1, 'rate' => 1]],
            ])->assertSessionHasErrors('estimate');

        // Invoice hasil convert dihapus -> convert lagi memulihkan
        // invoice yang sama, bukan membuat duplikat.
        $this->actingAs($this->admin)
            ->delete(route('invoices.advance.destroy', $invoice));
        $this->actingAs($this->admin)
            ->post(route('invoices.advance.estimates.convert', $estimate))
            ->assertRedirect(route('invoices.advance.show', $invoice));
        $this->assertSame(1, ManualInvoice::withTrashed()->count());
        $this->assertNotSoftDeleted('manual_invoices', ['id' => $invoice->id]);
    }

    public function test_idempotency_api_invoice_receipt_stok_dan_web(): void
    {
        $headers = $this->headers(['Idempotency-Key' => 'invoice-uji-1']);
        $first = $this->withHeaders($headers)
            ->postJson('/api/manual-invoices', $this->invoicePayload())
            ->assertCreated();
        $this->withHeaders($headers)
            ->postJson('/api/manual-invoices', $this->invoicePayload())
            ->assertCreated()
            ->assertHeader('Idempotent-Replay', 'true')
            ->assertJsonPath('data.id', $first->json('data.id'));
        $this->assertSame(1, ManualInvoice::count());
        // Kunci sama isi beda: 409.
        $this->withHeaders($headers)->postJson('/api/manual-invoices',
            $this->invoicePayload(['client_name' => 'PT Lain']))->assertStatus(409);

        $invoice = ManualInvoice::firstOrFail();
        $receiptHeaders = $this->headers(['Idempotency-Key' => 'receipt-uji-1']);
        $payload = ['manual_invoice_id' => $invoice->id, 'amount' => 250000];
        $this->withHeaders($receiptHeaders)->postJson('/api/receipts', $payload)->assertCreated();
        $this->withHeaders($receiptHeaders)->postJson('/api/receipts', $payload)
            ->assertCreated()->assertHeader('Idempotent-Replay', 'true');
        $this->assertSame(1, Receipt::count());
        $this->assertSame(250000, (int) $invoice->fresh()->paid_amount);

        $item = InventoryItem::create(['name' => 'Air', 'stock' => 10]);
        $stockHeaders = $this->headers(['Idempotency-Key' => 'stok-uji-1']);
        $this->withHeaders($stockHeaders)->postJson(
            '/api/inventory-items/'.$item->id.'/movements', ['type' => 'in', 'qty' => 5])
            ->assertOk();
        $this->withHeaders($stockHeaders)->postJson(
            '/api/inventory-items/'.$item->id.'/movements', ['type' => 'in', 'qty' => 5])
            ->assertOk()->assertHeader('Idempotent-Replay', 'true');
        $this->assertSame(15, $item->fresh()->stockValue());

        // Web: token _idem sama tidak membuat kwitansi kedua.
        $webPayload = [
            '_idem' => 'token-web-uji-1', 'client_name' => 'Budi', 'amount' => 100000,
        ];
        $this->actingAs($this->admin)
            ->post(route('invoices.advance.receipts.store'), $webPayload)->assertRedirect();
        $this->actingAs($this->admin)
            ->post(route('invoices.advance.receipts.store'), $webPayload)->assertRedirect();
        $this->assertSame(1, Receipt::where('client_name', 'Budi')->count());
    }

    public function test_desimal_eksak_overflow_dan_invoice_rp0(): void
    {
        $this->assertSame(29000, ManualInvoiceItem::amountFor('0.29', 100000));

        // Qty 3 desimal ditolak (kolom decimal 2 angka).
        $this->actingAs($this->admin)->post(route('invoices.advance.store'),
            $this->invoicePayload(['items' => [
                ['description' => 'X', 'qty' => '1.234', 'rate' => 100000],
            ]]))->assertSessionHasErrors('items.0.qty');

        // Qty x rate melewati batas nominal ditolak, bukan overflow.
        $this->actingAs($this->admin)->post(route('invoices.advance.store'),
            $this->invoicePayload(['items' => [
                ['description' => 'X', 'qty' => 1000000, 'rate' => 999999999999],
            ]]))->assertSessionHasErrors('items');

        // Persen desimal eksak: diskon 10,29% dari 1.000.000.
        $invoice = $this->createInvoice(['discount_percent' => '10.29']);
        $this->assertSame(102900, (int) $invoice->discount_amount);
        $this->assertSame(897100, (int) $invoice->total);

        // Invoice Rp0 ditolak; data lama Rp0 tidak terlihat lunas.
        $this->actingAs($this->admin)->post(route('invoices.advance.store'),
            $this->invoicePayload(['items' => [
                ['description' => 'Gratis', 'qty' => 1, 'rate' => 0],
            ]]))->assertSessionHasErrors('items');
        $legacy = ManualInvoice::create([
            'client_name' => 'Lama', 'subtotal' => 0, 'total' => 0, 'paid_amount' => 0,
        ]);
        $this->assertSame('belum', $legacy->status());
    }

    public function test_referensi_soft_deleted_dan_index_item_po_tidak_berurutan(): void
    {
        $invoice = $this->createInvoice();
        $invoice->delete();
        $this->actingAs($this->admin)->post(route('invoices.advance.receipts.store'), [
            'manual_invoice_id' => $invoice->id, 'amount' => 1000,
        ])->assertSessionHasErrors('manual_invoice_id');

        $itemA = InventoryItem::create(['name' => 'A', 'stock' => 0]);
        $itemB = InventoryItem::create(['name' => 'B', 'stock' => 0]);
        $itemB->delete();
        $this->actingAs($this->admin)->post(route('invoices.advance.purchase-orders.store'), [
            'vendor_name' => 'CV',
            'items' => [['description' => 'B', 'qty' => 1, 'rate' => 1000,
                'inventory_item_id' => $itemB->id]],
        ])->assertSessionHasErrors('items.0.inventory_item_id');

        // Indeks item tidak berurutan: inventory menempel ke barisnya.
        $itemC = InventoryItem::create(['name' => 'C', 'stock' => 0]);
        $this->actingAs($this->admin)->post(route('invoices.advance.purchase-orders.store'), [
            'vendor_name' => 'CV',
            'items' => [
                2 => ['description' => 'Baris A', 'qty' => 1, 'rate' => 1000,
                    'inventory_item_id' => $itemA->id],
                5 => ['description' => 'Baris C', 'qty' => 2, 'rate' => 1000,
                    'inventory_item_id' => $itemC->id],
            ],
        ])->assertRedirect();
        $po = PurchaseOrder::with('items')->latest('id')->firstOrFail();
        $this->assertSame($itemA->id, (int) $po->items[0]->inventory_item_id);
        $this->assertSame($itemC->id, (int) $po->items[1]->inventory_item_id);
        $this->assertSame([0, 1], $po->items->pluck('sort_order')->all());
    }

    public function test_sampah_modul_temple_web_dan_api(): void
    {
        [$po, $item] = $this->createPoWithStock(3, 'received');
        $estimate = Estimate::create([
            'client_name' => 'PT E', 'estimate_date' => now()->toDateString(),
            'subtotal' => 1000, 'total' => 1000,
        ]);
        $invoice = $this->createInvoice();
        $this->actingAs($this->admin)->post(route('invoices.advance.receipts.store'), [
            'manual_invoice_id' => $invoice->id, 'amount' => 100000,
        ]);
        $receipt = Receipt::firstOrFail();

        $this->actingAs($this->admin)->delete(route('invoices.advance.estimates.destroy', $estimate));
        $this->actingAs($this->admin)->delete(route('invoices.advance.receipts.destroy', $receipt));
        $this->actingAs($this->admin)->delete(route('invoices.advance.destroy', $invoice));
        $this->actingAs($this->admin)->delete(route('invoices.advance.purchase-orders.destroy', $po));
        $this->assertSame(5, $item->fresh()->stockValue());

        $this->actingAs($this->admin)->get(route('trash.index'))->assertOk()
            ->assertSee('Invoice Lanjutan Terhapus')
            ->assertSee('Estimate Terhapus')
            ->assertSee('Purchase Order Terhapus')
            ->assertSee('Kwitansi Terhapus');

        $headers = $this->headers();
        $this->withHeaders($headers)->getJson('/api/trash')->assertOk()
            ->assertJsonPath('meta.manual_invoices_total', 1)
            ->assertJsonPath('meta.estimates_total', 1)
            ->assertJsonPath('meta.purchase_orders_total', 1)
            ->assertJsonPath('meta.receipts_total', 1);

        // Kwitansi tidak bisa dipulihkan selagi invoice di Sampah.
        $this->actingAs($this->admin)->post(route('trash.receipts.restore', $receipt->id))
            ->assertSessionHasErrors('receipt');
        // Invoice tidak bisa dihapus permanen selagi kwitansi aktif ada
        // (kwitansi saat ini di Sampah, jadi pulihkan invoice dulu).
        $this->actingAs($this->admin)->post(route('trash.manual-invoices.restore', $invoice->id));
        $this->actingAs($this->admin)->post(route('trash.receipts.restore', $receipt->id));
        $this->assertSame(100000, (int) $invoice->fresh()->paid_amount);
        $this->actingAs($this->admin)->delete(route('invoices.advance.destroy', $invoice));
        $this->actingAs($this->admin)
            ->delete(route('trash.manual-invoices.forceDelete', $invoice->id))
            ->assertSessionHasErrors('invoice');

        $this->withHeaders($headers)
            ->postJson('/api/trash/estimates/'.$estimate->id.'/restore')->assertOk();
        $this->withHeaders($headers)
            ->postJson('/api/trash/purchase-orders/'.$po->id.'/restore')->assertOk();
        $this->assertSame(8, $item->fresh()->stockValue());
    }

    public function test_pagination_api_dan_web_data_ke_51(): void
    {
        for ($i = 1; $i <= 51; $i++) {
            Estimate::create([
                'client_name' => 'Klien '.$i,
                'estimate_date' => now()->toDateString(),
                'subtotal' => 1000, 'total' => 1000,
            ]);
        }
        $this->actingAs($this->admin)->get(route('invoices.advance.estimates.index'))
            ->assertOk()->assertSee('Berikutnya')->assertSee('Klien 51');
        $this->actingAs($this->admin)
            ->get(route('invoices.advance.estimates.index', ['page' => 2]))
            ->assertOk()->assertSee('Klien 1')->assertSee('Sebelumnya');

        $headers = $this->headers();
        $this->withHeaders($headers)->getJson('/api/estimates?per_page=2&page=2')
            ->assertOk()
            ->assertJsonPath('meta.total', 51)
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonCount(2, 'data.estimates');
        $this->withHeaders($headers)->getJson('/api/manual-invoices?per_page=5')
            ->assertOk()->assertJsonPath('meta.per_page', 5);
    }

    public function test_inventory_movements_api_dibatasi(): void
    {
        $item = InventoryItem::create(['name' => 'Banyak Mutasi', 'stock' => 60]);
        for ($i = 0; $i < 60; $i++) {
            InventoryMovement::create([
                'inventory_item_id' => $item->id, 'type' => 'in',
                'qty' => 1, 'stock_after' => $i + 1,
            ]);
        }
        $this->withHeaders($this->headers())->getJson('/api/inventory-items')
            ->assertOk()
            ->assertJsonPath('data.items.0.movements_count', 60)
            ->assertJsonCount(50, 'data.items.0.movements');
    }

    public function test_validasi_tanggal_dokumen(): void
    {
        $this->actingAs($this->admin)->post(route('invoices.advance.store'),
            $this->invoicePayload(['invoice_date' => '2026-02-31']))
            ->assertSessionHasErrors('invoice_date');
        $this->actingAs($this->admin)->post(route('invoices.advance.store'),
            $this->invoicePayload([
                'invoice_date' => now()->toDateString(),
                'due_date' => now()->subDay()->toDateString(),
            ]))->assertSessionHasErrors('due_date');
        $this->actingAs($this->admin)->post(route('invoices.advance.estimates.store'), [
            'client_name' => 'PT', 'estimate_date' => now()->toDateString(),
            'expiry_date' => now()->subDay()->toDateString(),
            'items' => [['description' => 'X', 'qty' => 1, 'rate' => 1000]],
        ])->assertSessionHasErrors('expiry_date');
        $this->actingAs($this->admin)->post(route('invoices.advance.receipts.store'), [
            'client_name' => 'Budi', 'amount' => 1000,
            'receipt_date' => now()->addDay()->toDateString(),
        ])->assertSessionHasErrors('receipt_date');
    }

    public function test_audit_log_detail_dan_atomik(): void
    {
        $invoice = $this->createInvoice(['paid' => 100000]);
        $log = AuditLog::where('action', 'manual_invoice.created')->latest('id')->firstOrFail();
        $this->assertSame(1000000, $log->details['total']);
        $this->assertSame(100000, $log->details['paid']);

        $this->actingAs($this->admin)->post(route('invoices.advance.receipts.store'), [
            'manual_invoice_id' => $invoice->id, 'amount' => 200000,
        ]);
        $receiptLog = AuditLog::where('action', 'receipt.created')->latest('id')->firstOrFail();
        $this->assertSame(100000, $receiptLog->details['invoice_paid_before']);
        $this->assertSame(300000, $receiptLog->details['invoice_paid_after']);

        // Audit gagal = mutasi ikut gagal (tidak ada invoice tanpa audit).
        Schema::drop('audit_logs');
        $count = ManualInvoice::count();
        $this->actingAs($this->admin)->post(route('invoices.advance.store'),
            $this->invoicePayload())->assertStatus(500);
        $this->assertSame($count, ManualInvoice::count());
    }

    public function test_header_csp_login_up_tunggal_dan_like_escape(): void
    {
        foreach (['/login', '/up'] as $url) {
            $response = $this->get($url)->assertOk();
            $this->assertCount(1, $response->headers->all('Content-Security-Policy'));
            $this->assertCount(1, $response->headers->all('X-Robots-Tag'));
            $this->assertStringContainsString("frame-ancestors 'self'",
                $response->headers->get('Content-Security-Policy'));
        }
        $this->assertStringContainsString('FilesMatch',
            File::get(public_path('.htaccess')));

        ManualInvoice::create(['client_name' => 'Diskon 100% Asli', 'total' => 1000, 'subtotal' => 1000]);
        ManualInvoice::create(['client_name' => 'Diskon 1000 Asli', 'total' => 1000, 'subtotal' => 1000]);
        $names = ManualInvoice::search('100%')->pluck('client_name')->all();
        $this->assertSame(['Diskon 100% Asli'], $names);
    }

    public function test_nomor_dokumen_tabrakan_dicoba_ulang(): void
    {
        $attempts = 0;
        $result = DocumentNumbers::retry(function () use (&$attempts) {
            $attempts++;
            if ($attempts === 1) {
                $previous = new \PDOException(
                    'UNIQUE constraint failed: manual_invoices.invoice_no');
                $previous->errorInfo = ['23000', 19, 'UNIQUE constraint failed'];
                throw new QueryException('sqlite',
                    'insert into manual_invoices (invoice_no) values (?)',
                    ['123'], $previous);
            }

            return 'berhasil';
        }, 'invoice_no');
        $this->assertSame('berhasil', $result);
        $this->assertSame(2, $attempts);
    }

    public function test_backup_snapshot_restore_temple_dan_backup_lama(): void
    {
        [$po, $item] = $this->createPoWithStock(7, 'received');
        $invoice = $this->createInvoice(['paid' => 100000]);
        $this->actingAs($this->admin)->post(route('invoices.advance.receipts.store'), [
            'manual_invoice_id' => $invoice->id, 'amount' => 200000,
        ]);
        $path = DatabaseBackup::create();
        try {
            $payload = DatabaseBackup::read($path);
            foreach (['estimates', 'purchase_orders', 'purchase_order_items',
                'inventory_items', 'inventory_movements', 'receipts',
                'manual_invoices', 'marketing_follower_snapshots'] as $table) {
                $this->assertArrayHasKey($table, $payload['data']);
            }
            // Ubah data setelah backup, lalu restore.
            $item->update(['stock' => 999]);
            Receipt::query()->delete();
            $invoice->update(['paid_amount' => 0]);
            DatabaseBackup::restore($path);
            $this->assertSame(12, InventoryItem::findOrFail($item->id)->stockValue());
            $this->assertSame(1, Receipt::count());
            $this->assertSame(300000,
                (int) ManualInvoice::findOrFail($invoice->id)->paid_amount);
            $this->assertNotNull(PurchaseOrder::findOrFail($po->id)->converted_at);

            // Backup lama tanpa tabel Temple: restore membersihkan
            // tabel Temple saat ini, bukan meninggalkan data yatim.
            [$data] = DatabaseBackup::exportTables();
            foreach (['estimates', 'estimate_items', 'purchase_orders',
                'purchase_order_items', 'inventory_items',
                'inventory_movements', 'receipts'] as $table) {
                unset($data[$table]);
            }
            $oldPath = DatabaseBackup::directory().'/backup-lama-uji.json';
            File::put($oldPath, json_encode([
                'app' => 'Barokah Manifest', 'format' => 'json',
                'data' => $data, 'files' => [],
            ]));
            File::put($oldPath.'.sha256', hash_file('sha256', $oldPath).'  '.basename($oldPath)."\n");
            try {
                // Backup plaintext lama DITOLAK (checksum sidecar
                // bukan autentikasi); data saat ini tidak disentuh.
                try {
                    DatabaseBackup::restore($oldPath);
                    $this->fail('Restore backup plaintext seharusnya ditolak.');
                } catch (\RuntimeException $e) {
                    $this->assertStringContainsString('tidak terenkripsi', $e->getMessage());
                }
                $this->assertSame(1, Receipt::count());
            } finally {
                File::delete([$oldPath, $oldPath.'.sha256']);
            }
        } finally {
            File::delete([$path, $path.'.sha256', $path.'.meta.json']);
        }
    }
}
