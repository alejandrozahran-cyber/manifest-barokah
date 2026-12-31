<?php

namespace Tests\Feature;

use App\Models\ManualInvoice;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Recheck invoice sebelum operasional 28 Des 2026. */
class InvoiceOperationalRecheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_peserta_lewat_h5_status_jatuh_tempo_sheet_dan_wa(): void
    {
        $admin = User::factory()->create();
        $trip = Trip::create([
            'name' => 'Open Trip Contoh',
            'departure_date' => now()->addDays(3)->toDateString(),
            'price_per_person' => 345000, 'seat_quota' => 50,
        ]);
        $p = $trip->participants()->create([
            'name' => 'Peserta Contoh', 'whatsapp' => '081200000001', 'pax' => 2,
        ]);
        $p->payments()->create(['amount' => 200000, 'paid_at' => now()->subDay()->toDateString()]);
        $p->load('trip', 'payments');

        // Jatuh tempo baku H-5 sudah lewat: dashboard, sheet, WA sama.
        $this->assertSame('Jatuh Tempo', $p->invoiceStatus());
        $text = $p->invoiceText();
        $this->assertStringContainsString('Status: JATUH TEMPO', $text);
        $this->assertStringContainsString('Jatuh tempo pelunasan:', $text);
        $this->assertStringContainsString('Sisa pelunasan: Rp490.000', $text);

        $this->actingAs($admin)->get(route('participants.invoice', $p))
            ->assertOk()->assertSee('Jatuh Tempo')->assertSee('JATUH TEMPO')
            ->assertSee('490.000,00');
    }

    public function test_invoice_refund_rekonsiliasi_tercetak(): void
    {
        $admin = User::factory()->create();
        $trip = Trip::create([
            'name' => 'Open Trip Contoh',
            'departure_date' => now()->addDays(30)->toDateString(),
            'price_per_person' => 345000, 'seat_quota' => 50,
        ]);
        $p = $trip->participants()->create([
            'name' => 'Peserta Refund', 'whatsapp' => '081200000002', 'pax' => 3,
            'booking_status' => 'refund', 'refund_amount' => 400000,
        ]);
        $p->payments()->create(['amount' => 1000000, 'paid_at' => now()->subDays(2)->toDateString()]);

        // Total 1.035.000, Paid bersih 600.000, Balance 0: selisih
        // 435.000 wajib dijelaskan di lembar, bukan hilang diam-diam.
        $this->actingAs($admin)->get(route('participants.invoice', $p))
            ->assertOk()->assertSee('REFUND')
            ->assertSee('Refund tercatat Rp400.000')
            ->assertSee('sisa Rp435.000 tidak ditagih');
    }

    public function test_invoice_manual_wa_tanpa_jatuh_tempo_dan_label_klien(): void
    {
        $tanpaTempo = ManualInvoice::create([
            'client_name' => 'Klien Contoh', 'client_whatsapp' => '081200000003',
            'invoice_date' => now()->toDateString(), 'due_date' => null,
            'subtotal' => 500000, 'total' => 500000, 'paid_amount' => 100000,
        ]);
        $text = $tanpaTempo->invoiceText();
        $this->assertStringContainsString('segera dibayar', $text);
        $this->assertStringNotContainsString('sebelum jatuh tempo', $text);

        $overdue = ManualInvoice::create([
            'client_name' => 'Klien Tempo', 'client_whatsapp' => '081200000004',
            'invoice_date' => now()->subDays(10)->toDateString(),
            'due_date' => now()->subDay()->toDateString(),
            'subtotal' => 500000, 'total' => 500000, 'paid_amount' => 100000,
        ]);
        // Label klien Indonesia; badge admin statusLabel tetap Overdue.
        $this->assertSame('Jatuh Tempo', $overdue->sheetData()['status_label']);
        $this->assertStringContainsString('Status: JATUH TEMPO', $overdue->invoiceText());
    }

    public function test_sheet_catatan_multibaris_dan_footer_cetak(): void
    {
        $style = file_get_contents(resource_path('views/invoices/_sheet-style.blade.php'));
        $this->assertStringContainsString('[data-pv="notes"]', $style);
        $this->assertStringContainsString('white-space:pre-line', $style);
        // Footer cetak tidak yatim sendirian di halaman terakhir.
        $this->assertStringContainsString('.sheet .sheet-footer{margin-top:14px;padding-top:12px;break-inside:avoid;page-break-inside:avoid', $style);

        $form = file_get_contents(resource_path('views/invoices/advance/form.blade.php'));
        // Tanggal bayar preview hanya bila sudah ada pembayaran.
        $this->assertStringContainsString("paid > 0n && paidDate", $form);
    }
}
