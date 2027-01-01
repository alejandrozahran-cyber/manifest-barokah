<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\InvoiceSetting;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NativeFinancialPrintTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $user): array
    {
        [, $token] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_owner_and_admin_print_same_web_documents_without_mutation(): void
    {
        $ops = User::factory()->operasional()->create();
        $headers = $this->headers($ops);
        $owner = $this->headers(User::factory()->owner()->create());
        $marketing = $this->headers(User::factory()->marketing()->create());
        $tl = $this->headers(User::factory()->tourLeader()->create());
        $item = ['description' => 'Sewa bus uji', 'qty' => 2, 'rate' => 100000];
        $trip = Trip::create(['name' => 'Trip Cetak Uji', 'departure_date' => now()->addDays(7)->toDateString(), 'price_per_person' => 100000, 'seat_quota' => 20]);
        $participant = $trip->participants()->create(['name' => 'Peserta Cetak Uji', 'whatsapp' => '081200000000', 'pax' => 2]);
        $path = '/api/participants/'.$participant->id.'/invoice/print';
        $this->getJson($path, $owner)->assertUnprocessable();
        $this->assertNull($participant->fresh()->invoice_no);
        $participant->issueInvoice($ops->name);
        $manual = $this->postJson('/api/manual-invoices', ['client_name' => 'Klien Uji', 'items' => [$item]], $headers)->assertCreated()->json('data.id');
        $est = $this->postJson('/api/estimates', ['client_name' => 'Klien Uji', 'items' => [$item]], $headers)->assertCreated()->json('data.id');
        $po = $this->postJson('/api/purchase-orders', ['vendor_name' => 'Vendor Uji', 'items' => [$item]], $headers)->assertCreated()->json('data.id');
        $receipt = $this->postJson('/api/receipts', ['client_name' => 'Klien Uji', 'amount' => 200000, 'method' => 'Tunai'], $headers)->assertCreated()->json('data.id');
        InvoiceSetting::query()->delete();
        foreach ([
            $path => 'Peserta Cetak Uji',
            '/api/manual-invoices/'.$manual.'/print' => 'Sewa bus uji',
            '/api/estimates/'.$est.'/print' => 'Sewa bus uji',
            '/api/purchase-orders/'.$po.'/print' => 'Vendor Uji',
            '/api/receipts/'.$receipt.'/print' => 'Klien Uji',
        ] as $url => $label) {
            $this->getJson($url)->assertUnauthorized();
            $this->getJson($url, $marketing)->assertForbidden();
            $this->getJson($url, $tl)->assertForbidden();
            foreach ([$owner, $headers] as $auth) {
                $r = $this->get($url, $auth)->assertOk()->assertHeader('Content-Type', 'text/html; charset=utf-8')
                    ->assertSee($label)->assertSee('data:image/', false)->assertDontSee('<script', false)->assertDontSee('<form', false);
                $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
                $this->assertStringContainsString("default-src 'none'", $r->headers->get('Content-Security-Policy'));
                $this->assertStringNotContainsString('https://fonts.googleapis.com', $r->getContent());
                $this->assertStringNotContainsString('Bearer ', $r->getContent());
            }
        }
        $this->assertDatabaseCount('invoice_settings', 0);
        $this->assertDatabaseCount('manual_invoices', 1);
        $this->assertDatabaseCount('estimates', 1);
        $this->assertDatabaseCount('purchase_orders', 1);
        $this->assertDatabaseCount('receipts', 1);
    }
}
