<?php

namespace Tests\Feature;

use App\Models\Estimate;
use App\Models\ManualInvoice;
use App\Models\Receipt;
use App\Models\SeatMap;
use App\Models\Trip;
use App\Models\User;
use App\Support\InvoiceDashboard;
use App\Support\ManualInvoices;
use App\Support\TempleModules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Perbaikan audit uang/invoice/kuota:
 * 1) refund historis tidak hilang saat reschedule (saldo bersih),
 * 2) estimate Closed/kedaluwarsa tidak bisa convert (hari terakhir
 *    masih berlaku),
 * 3) kwitansi invoice di Sampah tidak terhitung di total,
 * 4) kuota tidak bisa di bawah kursi denah terisi.
 */
class AuditMoneyInvoiceQuotaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['name' => 'Admin Uji']);
    }

    private function trip(array $extra = []): Trip
    {
        return Trip::create(array_merge([
            'name' => 'Trip Uji',
            'departure_date' => now()->addDays(20)->toDateString(),
            'price_per_person' => 1000000,
            'seat_quota' => 10,
        ], $extra));
    }

    /** Peserta bayar 1jt, refund 400rb, reschedule ke tagihan 800rb. */
    private function rescheduledParticipant(): array
    {
        $asal = $this->trip();
        $tujuan = $this->trip(['name' => 'Trip Tujuan', 'price_per_person' => 800000]);
        $p = $asal->participants()->create([
            'name' => 'Peserta Uji', 'whatsapp' => '081234567890', 'pax' => 1,
        ]);
        $p->payments()->create(['amount' => 1000000, 'paid_at' => now()->toDateString()]);

        $this->actingAs($this->admin)->post(route('participants.refund', $p), [
            'refund_amount' => 400000, 'refund_note' => 'Sebagian',
        ])->assertRedirect();
        $this->actingAs($this->admin)->post(route('participants.reschedule', $p), [
            'to_trip_id' => $tujuan->id,
        ])->assertRedirect(route('trips.show', $tujuan));

        return [$p->fresh(), $tujuan];
    }

    public function test_reschedule_setelah_refund_saldo_memakai_uang_bersih(): void
    {
        [$p, $tujuan] = $this->rescheduledParticipant();

        // Refund historis dipertahankan, bukan dibersihkan.
        $this->assertFalse($p->isRefunded());
        $this->assertSame(400000, (int) $p->refund_amount);
        $this->assertNotNull($p->refunded_at);
        $this->assertSame(1000000, $p->totalPaid());
        $this->assertSame(600000, $p->netPaid());

        // Tagihan 800rb - uang bersih 600rb = sisa 200rb (bukan Lunas).
        $this->assertSame(800000, $p->totalDue());
        $this->assertSame(200000, $p->balance());
        $this->assertSame('Sudah DP', $p->status());
        $this->assertSame(600000, $tujuan->fresh()->moneyIn());

        // Dashboard invoice memakai angka bersih yang sama.
        $row = InvoiceDashboard::rows($tujuan->id)->first();
        $this->assertSame(600000, $row['paid']);
        $this->assertSame(200000, $row['balance']);
        $this->assertSame('dp', $row['status']);
        $summary = InvoiceDashboard::summaryFor($tujuan->id);
        $this->assertSame(600000, $summary['money_in']);
        $this->assertSame(200000, $summary['outstanding']);

        // Bayar sisa 200rb -> baru Lunas.
        $this->actingAs($this->admin)->post(route('payments.store', $p), [
            'amount' => 200000, 'paid_at' => now()->toDateString(),
        ])->assertRedirect();
        $p = $p->fresh();
        $this->assertSame(0, $p->balance());
        $this->assertSame('Lunas', $p->status());
    }

    public function test_refund_setelah_reschedule_kumulatif_dan_dibatasi_uang_bersih(): void
    {
        [$p, $tujuan] = $this->rescheduledParticipant();

        // Uang bersih tinggal 600rb: refund di atas itu ditolak.
        $this->actingAs($this->admin)->post(route('participants.refund', $p), [
            'refund_amount' => 600001,
        ])->assertSessionHasErrors('refund_amount');
        $this->assertSame(400000, (int) $p->fresh()->refund_amount);

        // Refund 600rb menambah total historis jadi 1jt, bukan menimpa.
        $this->actingAs($this->admin)->post(route('participants.refund', $p), [
            'refund_amount' => 600000,
        ])->assertRedirect();
        $p = $p->fresh();
        $this->assertTrue($p->isRefunded());
        $this->assertSame(1000000, (int) $p->refund_amount);
        $this->assertSame(0, $p->netPaid());
        $this->assertSame(0, $tujuan->fresh()->moneyIn());
        $this->assertDatabaseHas('participant_histories', [
            'participant_id' => $p->id, 'type' => 'refund', 'amount' => 600000,
        ]);
    }

    private function estimate(array $extra = []): Estimate
    {
        $estimate = Estimate::create(array_merge([
            'client_name' => 'PT Maju Bersama',
            'estimate_date' => now()->subDays(7)->toDateString(),
            'subtotal' => 1000000, 'total' => 1000000, 'status' => 'open',
        ], $extra));
        $estimate->items()->create([
            'description' => 'Sewa bus', 'qty' => 1, 'rate' => 1000000,
            'amount' => 1000000, 'sort_order' => 0,
        ]);

        return $estimate;
    }

    public function test_estimate_closed_dan_kedaluwarsa_tidak_bisa_convert_via_post(): void
    {
        $closed = $this->estimate(['status' => 'closed']);
        $this->actingAs($this->admin)
            ->post(route('invoices.advance.estimates.convert', $closed))
            ->assertSessionHasErrors('estimate');
        $this->assertSame(0, ManualInvoice::count());
        $this->assertNull($closed->fresh()->converted_invoice_id);

        $expired = $this->estimate([
            'expiry_date' => now()->subDay()->toDateString(),
        ]);
        $this->assertTrue($expired->isExpired());
        $this->actingAs($this->admin)
            ->post(route('invoices.advance.estimates.convert', $expired))
            ->assertSessionHasErrors('estimate');
        $this->assertSame(0, ManualInvoice::count());
        $this->assertNull($expired->fresh()->converted_invoice_id);
    }

    public function test_estimate_hari_terakhir_berlaku_masih_bisa_convert(): void
    {
        $estimate = $this->estimate([
            'expiry_date' => now()->toDateString(),
        ]);
        $this->assertFalse($estimate->isExpired());

        $this->actingAs($this->admin)
            ->post(route('invoices.advance.estimates.convert', $estimate))
            ->assertRedirect();
        $estimate->refresh();
        $this->assertNotNull($estimate->converted_invoice_id);
        $invoice = ManualInvoice::findOrFail($estimate->converted_invoice_id);
        $this->assertSame(now()->toDateString(), $invoice->due_date->toDateString());

        // Convert ulang tetap idempoten (status kini closed karena
        // convert pertama), tidak membuat invoice kedua/ditolak.
        $this->actingAs($this->admin)
            ->post(route('invoices.advance.estimates.convert', $estimate))
            ->assertRedirect();
        $this->assertSame(1, ManualInvoice::count());
    }

    public function test_kwitansi_invoice_di_sampah_tidak_terhitung_di_total(): void
    {
        $invoice = ManualInvoice::create([
            'client_name' => 'PT Maju Bersama', 'invoice_date' => now()->toDateString(),
            'subtotal' => 1000000, 'total' => 1000000, 'paid_amount' => 0,
        ]);
        $this->actingAs($this->admin)->post(route('invoices.advance.receipts.store'), [
            'manual_invoice_id' => $invoice->id, 'amount' => 600000, 'method' => 'QRIS',
        ])->assertRedirect();
        // Kwitansi mandiri tetap terhitung.
        Receipt::create([
            'client_name' => 'Budi', 'amount' => 100000,
            'receipt_date' => now()->toDateString(),
        ]);
        $this->assertSame(
            ['total_count' => 2, 'total_amount' => 700000],
            TempleModules::receiptSummary());
        $this->assertSame(600000, ManualInvoices::summary()['money_in']);

        // Invoice masuk Sampah: kwitansinya keluar dari total,
        // rekonsiliasi dengan ringkasan invoice (money_in 0).
        $this->actingAs($this->admin)
            ->delete(route('invoices.advance.destroy', $invoice))
            ->assertRedirect();
        $this->assertSame(
            ['total_count' => 1, 'total_amount' => 100000],
            TempleModules::receiptSummary());
        $this->assertSame(0, ManualInvoices::summary()['money_in']);
        // Baris kwitansi tidak ikut terhapus.
        $this->assertSame(2, Receipt::count());

        // Pulihkan invoice: kwitansinya terhitung lagi.
        $this->actingAs($this->admin)
            ->post(route('trash.manual-invoices.restore', $invoice->id))
            ->assertRedirect();
        $this->assertSame(
            ['total_count' => 2, 'total_amount' => 700000],
            TempleModules::receiptSummary());
        $this->assertSame(600000, ManualInvoices::summary()['money_in']);
    }

    public function test_kuota_tidak_bisa_di_bawah_kursi_denah_terisi(): void
    {
        $trip = $this->trip(['seat_quota' => 10]);
        $p = $trip->participants()->create([
            'name' => 'Peserta Uji', 'whatsapp' => '081234567890', 'pax' => 2,
        ]);
        $map = SeatMap::forTrip($trip);
        $map->pickSeatsForParticipant($p, [1, 2]);
        // Penghuni manual/crew: terisi di denah, bukan pax peserta.
        $map->assignSeat(3, ['occupant_name' => 'Crew TL']);
        $map->assignSeat(4, ['occupant_name' => 'Crew Dokumentasi']);

        $payload = [
            'name' => $trip->name,
            'departure_date' => $trip->departure_date->toDateString(),
            'price_per_person' => 1000000,
        ];
        // 4 kursi denah terisi: kuota 3 ditolak walau pax peserta 2.
        $this->actingAs($this->admin)->put(route('trips.update', $trip),
            $payload + ['seat_quota' => 3])
            ->assertSessionHasErrors('seat_quota');
        $this->assertSame(10, (int) $trip->fresh()->seat_quota);

        // Kuota pas 4 diterima.
        $this->actingAs($this->admin)->put(route('trips.update', $trip),
            $payload + ['seat_quota' => 4])
            ->assertRedirect();
        $this->assertSame(4, (int) $trip->fresh()->seat_quota);
    }
}
