<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\Trip;
use App\Models\User;
use App\Support\InvoiceDashboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class InvoiceDashboardTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Skenario ala InvoiceTemple pada 17 Des 2026:
     * - Lunas: Dufan 17 Jan 2027, 3 org, bayar penuh 1.035.000
     * - DP: Dufan 17 Jan 2027, 2 org, DP 500.000 dari 690.000
     * - Belum DP: Dufan 17 Jan 2027, 1 org, belum bayar
     * - Overdue: berangkat 20 Des 2026 (jatuh tempo H-5 = 15 Des, sudah lewat), DP sebagian
     * - Refund: tidak ikut dashboard
     */
    private function scenario(): array
    {
        Carbon::setTestNow('2026-12-17 09:00:00');
        $admin = User::factory()->create();
        $dufan = Trip::create([
            'name' => 'Open Trip Dufan Ancol', 'departure_date' => '2027-01-17',
            'price_per_person' => 345000, 'seat_quota' => 50,
        ]);
        $dekat = Trip::create([
            'name' => 'Gathering Ciater', 'departure_date' => '2026-12-20',
            'price_per_person' => 500000, 'seat_quota' => 50,
        ]);
        $mk = fn (Trip $trip, string $name, int $pax, int $paid, array $extra = []) => tap(
            $trip->participants()->create(array_merge([
                'name' => $name, 'whatsapp' => '081200000000', 'pax' => $pax,
            ], $extra)),
            fn (Participant $p) => $paid > 0
                ? $p->payments()->create(['amount' => $paid, 'paid_at' => '2026-12-16'])
                : null
        );

        $lunas = $mk($dufan, 'Peserta Lunas', 3, 1035000);
        $dp = $mk($dufan, 'Peserta DP', 2, 500000);
        $belum = $mk($dufan, 'Peserta Belum', 1, 0);
        $overdue = $mk($dekat, 'Peserta Overdue', 2, 400000);
        $mk($dufan, 'Peserta Refund', 1, 345000, ['booking_status' => 'refund', 'refund_amount' => 345000]);

        return [$admin, $dufan, $dekat, $lunas, $dp, $belum, $overdue];
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_status_invoice_lunas_dp_belum_dan_overdue_h5(): void
    {
        [, , , $lunas, $dp, $belum, $overdue] = $this->scenario();
        foreach ([$lunas, $dp, $belum, $overdue] as $p) {
            $p->load('trip', 'payments');
        }
        $this->assertSame('lunas', InvoiceDashboard::statusOf($lunas));
        $this->assertSame('dp', InvoiceDashboard::statusOf($dp));
        $this->assertSame('belum', InvoiceDashboard::statusOf($belum));
        $this->assertSame('overdue', InvoiceDashboard::statusOf($overdue));
        // Jatuh tempo = H-5 keberangkatan.
        $this->assertSame('2027-01-12', InvoiceDashboard::dueDate($dp)->toDateString());
        $this->assertSame('2026-12-15', InvoiceDashboard::dueDate($overdue)->toDateString());
        // Tepat di hari jatuh tempo belum overdue; besoknya overdue.
        $this->assertSame('dp', InvoiceDashboard::statusOf($overdue, Carbon::parse('2026-12-15')));
        $this->assertSame('overdue', InvoiceDashboard::statusOf($overdue, Carbon::parse('2026-12-16')));
    }

    public function test_ringkasan_dan_daftar_tanpa_refund(): void
    {
        $this->scenario();
        $rows = InvoiceDashboard::rows();
        $this->assertCount(4, $rows); // refund tidak ikut
        // Overdue paling atas, lunas paling bawah.
        $this->assertSame('overdue', $rows->first()['status']);
        $this->assertSame('lunas', $rows->last()['status']);

        $s = InvoiceDashboard::summaryFor();
        $this->assertSame(4, $s['total_count']);
        $this->assertSame(1035000 + 690000 + 345000 + 1000000, $s['total_bill']);
        $this->assertSame(1035000 + 500000 + 400000, $s['money_in']);
        $this->assertSame(190000 + 345000 + 600000, $s['outstanding']);
        $this->assertSame(1, $s['lunas_count']);
        $this->assertSame(1035000, $s['lunas_amount']);
        $this->assertSame(1, $s['dp_count']);
        $this->assertSame(500000, $s['dp_paid']);
        $this->assertSame(190000, $s['dp_balance']);
        $this->assertSame(1, $s['belum_count']);
        $this->assertSame(345000, $s['belum_balance']);
        $this->assertSame(1, $s['overdue_count']);
        $this->assertSame(600000, $s['overdue_balance']);
        $this->assertSame(3, $s['unpaid_count']);
    }

    public function test_filter_status_trip_dan_pencarian(): void
    {
        [, $dufan] = $this->scenario();
        $rows = InvoiceDashboard::rows();
        $this->assertCount(1, InvoiceDashboard::filter($rows, 'overdue', null));
        $this->assertCount(1, InvoiceDashboard::filter($rows, null, 'Peserta DP'));
        $this->assertCount(3, InvoiceDashboard::rows($dufan->id));
        $this->assertCount(0, InvoiceDashboard::filter($rows, 'lunas', 'tidak-ada'));
    }

    public function test_halaman_dashboard_invoice_admin_saja(): void
    {
        [$admin, , , $lunas] = $this->scenario();
        $lunas->issueInvoice($admin->name);
        $this->get(route('invoices.dashboard'))->assertRedirect('/login');
        $this->actingAs($admin)->get(route('invoices.dashboard'))
            ->assertOk()
            ->assertSee('Invoice')->assertSee('Satu orang satu invoice')
            ->assertSee('Lunas')->assertSee('Belum Lunas')->assertSee('Overdue')
            ->assertSee('Sudah bayar')
            ->assertSee('Uang masuk')
            ->assertSee('Peserta Lunas')->assertSee('Peserta DP')
            ->assertSee('Peserta Belum')->assertSee('Peserta Overdue')
            ->assertDontSee('Peserta Refund')
            ->assertSee($lunas->invoice_no)
            ->assertSee('Rp1.935.000') // uang masuk
            ->assertSee('Lihat Invoice')->assertSee('Kirim Invoice WA')
            ->assertSee('Catat pembayaran');
        // Filter status overdue hanya menampilkan yang overdue.
        $this->actingAs($admin)->get(route('invoices.dashboard', ['status' => 'overdue']))
            ->assertOk()->assertSee('Peserta Overdue')->assertDontSee('Peserta Lunas');
    }

    public function test_api_invoices_butuh_token_dan_mengembalikan_ringkasan(): void
    {
        [$admin] = $this->scenario();
        $this->getJson('/api/invoices')->assertUnauthorized();

        $token = $this->postJson('/api/login', [
            'email' => $admin->email, 'password' => 'password',
        ])->assertOk()->json('token');
        $this->assertNotEmpty($token, 'Login API untuk tes dashboard invoice gagal.');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/invoices')
            ->assertOk()
            ->assertJsonPath('data.summary.total_count', 4)
            ->assertJsonPath('data.summary.lunas_count', 1)
            ->assertJsonPath('data.summary.dp_count', 1)
            ->assertJsonPath('data.summary.belum_count', 1)
            ->assertJsonPath('data.summary.overdue_count', 1)
            ->assertJsonPath('data.summary.money_in', 1935000)
            ->assertJsonPath('data.total', 4)
            ->assertJsonPath('data.invoices.0.status', 'overdue')
            ->assertJsonPath('data.invoices.0.balance', 600000)
            // Rumus InvoiceTemple: subtotal = qty x rate, balance_due = total - paid.
            ->assertJsonPath('data.invoices.0.qty', 2)
            ->assertJsonPath('data.invoices.0.rate', 500000)
            ->assertJsonPath('data.invoices.0.subtotal', 1000000)
            ->assertJsonPath('data.invoices.0.total', 1000000)
            ->assertJsonPath('data.invoices.0.paid', 400000)
            ->assertJsonPath('data.invoices.0.balance_due', 600000);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/invoices?status=lunas')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.invoices.0.status_label', 'Lunas');
    }
}
