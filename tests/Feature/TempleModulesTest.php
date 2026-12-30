<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Estimate;
use App\Models\InventoryItem;
use App\Models\ManualInvoice;
use App\Models\PurchaseOrder;
use App\Models\Receipt;
use App\Models\User;
use App\Support\DatabaseBackup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Modul ala InvoiceTemple: Estimates, Purchase Orders,
 * Inventory, Receipts. Matematika sama dengan invoice:
 * amount = qty x rate, subtotal, discount dari subtotal,
 * tax setelah discount, total, sisa = total - paid.
 */
class TempleModulesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['name' => 'Zahran Admin']);
    }

    private function headers(): array
    {
        [, $plain] = ApiToken::issue($this->admin);

        return ['Authorization' => 'Bearer '.$plain];
    }

    private function estimatePayload(array $overrides = []): array
    {
        return array_merge([
            'client_name' => 'PT Maju Bersama',
            'client_whatsapp' => '0812-3456-7890',
            'category' => 'Sewa Bus',
            'items' => [
                ['description' => 'Sewa bus 2 hari', 'qty' => 2, 'rate' => 500000],
                ['description' => 'BBM dan tol', 'qty' => 1, 'rate' => 300000],
            ],
            'discount_percent' => 10,
            'tax_percent' => 11,
            // Angka total klien harus diabaikan server.
            'total' => 1,
        ], $overrides);
    }

    public function test_estimate_rumus_invoice_temple(): void
    {
        $this->actingAs($this->admin)
            ->post(route('invoices.advance.estimates.store'), $this->estimatePayload())
            ->assertRedirect();

        $estimate = Estimate::with('items')->firstOrFail();
        // 2x500.000 + 1x300.000 = 1.300.000; diskon 10% = 130.000;
        // pajak 11% dari 1.170.000 = 128.700; total 1.298.700.
        $this->assertSame(1000000, (int) $estimate->items[0]->amount);
        $this->assertSame(1300000, (int) $estimate->subtotal);
        $this->assertSame(130000, (int) $estimate->discount_amount);
        $this->assertSame(128700, (int) $estimate->tax_amount);
        $this->assertSame(1298700, (int) $estimate->total);
        $this->assertSame('open', $estimate->status);
        $this->assertStringStartsWith('EST-', $estimate->estimate_no);
    }

    public function test_estimate_convert_jadi_invoice_satu_klik_idempoten(): void
    {
        $this->actingAs($this->admin)
            ->post(route('invoices.advance.estimates.store'), $this->estimatePayload());
        $estimate = Estimate::firstOrFail();

        $this->actingAs($this->admin)
            ->post(route('invoices.advance.estimates.convert', $estimate))
            ->assertRedirect();

        $estimate->refresh();
        $this->assertSame('closed', $estimate->status);
        $this->assertNotNull($estimate->converted_invoice_id);
        $invoice = ManualInvoice::with('items')->findOrFail($estimate->converted_invoice_id);
        $this->assertSame(1298700, (int) $invoice->total);
        $this->assertSame(1298700, $invoice->balanceDue());
        $this->assertCount(2, $invoice->items);
        $this->assertSame(11, strlen($invoice->invoice_no));

        // Convert kedua tidak membuat invoice baru.
        $this->actingAs($this->admin)
            ->post(route('invoices.advance.estimates.convert', $estimate));
        $this->assertSame(1, ManualInvoice::count());
    }

    public function test_purchase_order_rumus_dan_sisa(): void
    {
        $this->actingAs($this->admin)->post(
            route('invoices.advance.purchase-orders.store'), [
                'vendor_name' => 'CV Snack Sejahtera',
                'items' => [['description' => 'Snack box', 'qty' => 100, 'rate' => 15000]],
                'discount_amount' => 50000,
                'tax_percent' => 11,
                'paid' => 500000,
            ])->assertRedirect();

        $po = PurchaseOrder::firstOrFail();
        // Subtotal 1.500.000 - diskon 50.000 = 1.450.000;
        // pajak 11% = 159.500; total 1.609.500; sisa 1.109.500.
        $this->assertSame(1500000, (int) $po->subtotal);
        $this->assertSame(159500, (int) $po->tax_amount);
        $this->assertSame(1609500, (int) $po->total);
        $this->assertSame(1109500, $po->balanceDue());
        $this->assertSame('draft', $po->status);
    }

    public function test_po_convert_purchase_record_menambah_stok_inventory(): void
    {
        $item = InventoryItem::create([
            'name' => 'Snack box', 'unit' => 'box', 'stock' => 10, 'min_stock' => 20,
        ]);
        $this->assertTrue($item->lowStock());

        $this->actingAs($this->admin)->post(
            route('invoices.advance.purchase-orders.store'), [
                'vendor_name' => 'CV Snack Sejahtera',
                'items' => [[
                    'description' => 'Snack box', 'qty' => 100, 'rate' => 15000,
                    'inventory_item_id' => $item->id,
                ]],
            ]);
        $po = PurchaseOrder::firstOrFail();

        $this->actingAs($this->admin)
            ->post(route('invoices.advance.purchase-orders.convert', $po))
            ->assertRedirect();

        $po->refresh();
        $this->assertSame('received', $po->status);
        $this->assertNotNull($po->converted_at);
        $this->assertSame(110, $item->fresh()->stockValue());
        $this->assertFalse($item->fresh()->lowStock());

        // Convert kedua tidak menambah stok lagi.
        $this->actingAs($this->admin)
            ->post(route('invoices.advance.purchase-orders.convert', $po));
        $this->assertSame(110, $item->fresh()->stockValue());
    }

    public function test_inventory_masuk_keluar_dan_stok_tidak_boleh_minus(): void
    {
        $this->actingAs($this->admin)->post(route('invoices.advance.inventory.store'), [
            'name' => 'Air mineral 600ml', 'sku' => 'AIR-600', 'unit' => 'botol',
            'stock' => 50, 'min_stock' => 24,
            'purchase_price' => 3000, 'selling_price' => 5000,
        ])->assertRedirect();
        $item = InventoryItem::firstOrFail();
        $this->assertSame(50, $item->stockValue());

        $this->actingAs($this->admin)->post(
            route('invoices.advance.inventory.movement', $item),
            ['type' => 'out', 'qty' => 30, 'note' => 'Open trip Dufan']);
        $this->assertSame(20, $item->fresh()->stockValue());
        $this->assertTrue($item->fresh()->lowStock());

        $this->actingAs($this->admin)->post(
            route('invoices.advance.inventory.movement', $item),
            ['type' => 'out', 'qty' => 99])->assertSessionHasErrors('qty');
        $this->assertSame(20, $item->fresh()->stockValue());

        $this->actingAs($this->admin)->post(
            route('invoices.advance.inventory.movement', $item),
            ['type' => 'in', 'qty' => 100]);
        $this->assertSame(120, $item->fresh()->stockValue());
        $this->assertSame(3, $item->movements()->count()); // awal, keluar, masuk; yang gagal tidak tercatat
    }

    public function test_receipt_mengurangi_sisa_invoice_dan_hapus_membalikkan(): void
    {
        $invoice = ManualInvoice::create([
            'client_name' => 'PT Maju Bersama', 'invoice_date' => now()->toDateString(),
            'subtotal' => 1000000, 'total' => 1000000, 'paid_amount' => 400000,
        ]);

        $this->actingAs($this->admin)->post(route('invoices.advance.receipts.store'), [
            'manual_invoice_id' => $invoice->id,
            'amount' => 600000, 'method' => 'QRIS',
        ])->assertRedirect();

        $receipt = Receipt::firstOrFail();
        $this->assertSame('PT Maju Bersama', $receipt->client_name);
        $this->assertStringStartsWith('RCPT-', $receipt->receipt_no);
        $this->assertSame(0, $invoice->fresh()->balanceDue());
        $this->assertSame('lunas', $invoice->fresh()->status());

        // Kwitansi melebihi sisa ditolak.
        $this->actingAs($this->admin)->post(route('invoices.advance.receipts.store'), [
            'manual_invoice_id' => $invoice->id, 'amount' => 1,
        ])->assertSessionHasErrors('amount');

        $this->actingAs($this->admin)
            ->delete(route('invoices.advance.receipts.destroy', $receipt));
        $this->assertSame(600000, $invoice->fresh()->balanceDue());
        $this->assertSoftDeleted('receipts', ['id' => $receipt->id]);
    }

    public function test_api_modul_butuh_token_dan_crud_jalan(): void
    {
        $this->getJson('/api/estimates')->assertUnauthorized();
        $this->getJson('/api/purchase-orders')->assertUnauthorized();
        $this->getJson('/api/inventory-items')->assertUnauthorized();
        $this->getJson('/api/receipts')->assertUnauthorized();

        $headers = $this->headers();
        $this->withHeaders($headers)
            ->postJson('/api/estimates', $this->estimatePayload())
            ->assertCreated()
            ->assertJsonPath('data.total', 1298700)
            ->assertJsonPath('data.status', 'open');

        $estimate = Estimate::firstOrFail();
        $this->withHeaders($headers)
            ->postJson('/api/estimates/'.$estimate->id.'/convert')
            ->assertOk()
            ->assertJsonPath('data.total', 1298700)
            ->assertJsonPath('data.balance_due', 1298700);

        $this->withHeaders($headers)->getJson('/api/estimates')
            ->assertOk()->assertJsonPath('data.summary.closed_count', 1);
        $this->withHeaders($headers)->getJson('/api/purchase-orders')
            ->assertOk()->assertJsonPath('data.summary.total_count', 0);
        $this->withHeaders($headers)
            ->postJson('/api/inventory-items', ['name' => 'Merchandise', 'stock' => 5, 'min_stock' => 5])
            ->assertCreated()->assertJsonPath('data.low_stock', true);
        $this->withHeaders($headers)
            ->postJson('/api/receipts', ['client_name' => 'Budi', 'amount' => 250000, 'method' => 'Tunai'])
            ->assertCreated()->assertJsonPath('data.amount', 250000);
        $this->withHeaders($headers)->getJson('/api/receipts')
            ->assertOk()->assertJsonPath('data.summary.total_amount', 250000);
    }

    public function test_halaman_modul_admin_only_dan_backup_ikut(): void
    {
        foreach ([
            'invoices.advance.estimates.index',
            'invoices.advance.purchase-orders.index',
            'invoices.advance.inventory.index',
            'invoices.advance.receipts.index',
        ] as $route) {
            auth()->forgetGuards();
            $this->flushSession();
            $this->get(route($route))->assertRedirect(route('login'));
            $this->actingAs($this->admin)->get(route($route))->assertOk();
        }
        foreach (['estimates', 'estimate_items', 'purchase_orders',
            'purchase_order_items', 'inventory_items', 'inventory_movements',
            'receipts'] as $table) {
            $this->assertArrayHasKey($table, DatabaseBackup::TABLES);
        }
    }
}
