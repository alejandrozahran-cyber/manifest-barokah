<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\ManualInvoice;
use App\Models\Trip;
use App\Models\User;
use App\Support\Rupiah;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RupiahInputNormalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_canonical_money_accepts_only_clear_format(): void
    {
        foreach (['0999' => '999', '000' => '0', 'Rp 1.000,00' => '1000', '12.345.678' => '12345678'] as $raw => $expected) {
            $this->assertSame($expected, Rupiah::canonicalInput($raw));
        }
        foreach (['1.2,00', '1 2', '1,25', '1,2,00', '50,000', 'Rp 50,000', '-100', ['100']] as $invalid) {
            $this->assertSame($invalid, Rupiah::canonicalInput($invalid));
        }
    }

    public function test_invoice_and_payment_handle_leading_zero_or_formatted_input(): void
    {
        $admin = User::factory()->operasional()->create();
        [, $token] = ApiToken::issue($admin);
        $h = ['Authorization' => 'Bearer '.$token];
        $data = ['client_name' => 'AUDIT-TEST', 'invoice_date' => now()->toDateString(), 'items' => [['description' => 'Uji', 'qty' => 1, 'rate' => 'Rp 2.000,00']], 'paid' => '0999'];
        $this->postJson('/api/manual-invoices', $data, $h)->assertCreated();
        $invoice = ManualInvoice::firstOrFail();
        $this->assertSame(999, (int) $invoice->paid_amount);
        $this->assertSame(2000, (int) $invoice->total);
        $data['paid'] = '1.2,00';
        $this->postJson('/api/manual-invoices', $data, $h)->assertUnprocessable()->assertJsonValidationErrors('paid');
        $data['paid'] = '50,000';
        $this->postJson('/api/manual-invoices', $data, $h)->assertUnprocessable()->assertJsonValidationErrors('paid');
        $trip = Trip::create(['name' => 'AUDIT-TEST', 'departure_date' => now()->addDay()->toDateString(), 'price_per_person' => 2000, 'seat_quota' => 10]);
        $p = $trip->participants()->create(['name' => 'AUDIT-TEST', 'whatsapp' => '081200000000', 'pax' => 1]);
        $this->postJson("/api/participants/{$p->id}/payments", ['amount' => '0999'], $h)->assertCreated();
        $this->assertSame(999, (int) $p->payments()->sum('amount'));
        $this->postJson("/api/participants/{$p->id}/payments", ['amount' => '50,000'], $h)->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->assertSame(999, (int) $p->payments()->sum('amount'));
        $this->actingAs($admin)->post(route('payments.store', $p), ['amount' => 'Rp 1.000,00', 'paid_at' => now()->toDateString()])->assertRedirect();
        $this->assertSame(1999, (int) $p->payments()->sum('amount'));
    }
}
