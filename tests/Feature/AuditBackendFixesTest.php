<?php

namespace Tests\Feature;

use App\Models\AdminNotification;
use App\Models\ApiToken;
use App\Models\Estimate;
use App\Models\InventoryItem;
use App\Models\Participant;
use App\Models\SeatMap;
use App\Models\Trip;
use App\Models\User;
use App\Support\DatabaseBackup;
use App\Support\ParticipantImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Tes perbaikan audit backend (reminder, idempotency, totals, dll). */
class AuditBackendFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Trip $trip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['name' => 'Admin Uji']);
        $this->trip = Trip::create([
            'name' => 'Open Trip Uji',
            'departure_date' => now()->addDays(3)->toDateString(),
            'price_per_person' => 100000,
            'seat_quota' => 20,
        ]);
    }

    private function headers(array $extra = []): array
    {
        [, $plain] = ApiToken::issue($this->admin);

        return array_merge(['Authorization' => 'Bearer '.$plain], $extra);
    }

    private function participant(string $name, string $wa): Participant
    {
        return $this->trip->participants()->create([
            'name' => $name, 'whatsapp' => $wa, 'pax' => 1,
        ]);
    }

    public function test_reminder_h5_tidak_fatal_dan_tidak_dobel(): void
    {
        $p = $this->participant('Belum Lunas', '081234567890');
        $created = AdminNotification::syncReminders(force: true);
        $this->assertGreaterThanOrEqual(1, $created);
        AdminNotification::syncReminders(force: true);
        $this->assertSame(1, AdminNotification::where('type', 'reminder_h5')
            ->where('participant_id', $p->id)->count());
    }

    public function test_idempotency_pembayaran_terikat_peserta(): void
    {
        $a = $this->participant('Peserta A', '081234567891');
        $b = $this->participant('Peserta B', '081234567892');
        $headers = $this->headers(['Idempotency-Key' => 'kunci-sama-123']);
        $payload = ['amount' => 50000, 'paid_at' => now()->toDateString()];

        $this->withHeaders($headers)
            ->postJson("/api/participants/{$a->id}/payments", $payload)
            ->assertCreated();
        // Kunci + isi sama untuk peserta LAIN harus tetap diproses,
        // bukan replay respons peserta pertama.
        $this->withHeaders($headers)
            ->postJson("/api/participants/{$b->id}/payments", $payload)
            ->assertCreated()
            ->assertHeaderMissing('Idempotent-Replay');
        $this->assertSame(50000, (int) $a->payments()->sum('amount'));
        $this->assertSame(50000, (int) $b->payments()->sum('amount'));

        // Kiriman ulang untuk peserta yang sama = replay, tidak dobel.
        $this->withHeaders($headers)
            ->postJson("/api/participants/{$a->id}/payments", $payload)
            ->assertCreated()
            ->assertHeader('Idempotent-Replay', 'true');
        $this->assertSame(1, $a->payments()->count());
    }

    public function test_totals_estimate_parsial_dari_baris_terbaru(): void
    {
        $headers = $this->headers();
        $this->withHeaders($headers)->postJson('/api/estimates', [
            'client_name' => 'PT Uji',
            'items' => [['description' => 'Bus', 'qty' => 1, 'rate' => 1000000]],
            'discount_percent' => 10,
        ])->assertCreated();
        $estimate = Estimate::firstOrFail();

        // Admin lain mengubah persen langsung di DB setelah model
        // lama termuat; update parsial (items saja) harus memakai
        // persen terbaru karena totals dihitung di dalam lock.
        DB::table('estimates')->where('id', $estimate->id)
            ->update(['discount_percent' => 50]);
        $this->withHeaders($headers)->putJson("/api/estimates/{$estimate->id}", [
            'items' => [['description' => 'Bus', 'qty' => 2, 'rate' => 1000000]],
        ])->assertOk();
        $estimate->refresh();
        $this->assertSame(2000000, (int) $estimate->subtotal);
        $this->assertSame(1000000, (int) $estimate->discount_amount);
        $this->assertSame(1000000, (int) $estimate->total);
    }

    public function test_qty_tidak_valid_422_bukan_500(): void
    {
        $headers = $this->headers();
        foreach (['.5', '+5', '1e2'] as $qty) {
            $this->withHeaders($headers)->postJson('/api/estimates', [
                'client_name' => 'PT Uji',
                'items' => [['description' => 'Bus', 'qty' => $qty, 'rate' => 1000]],
            ])->assertUnprocessable();
        }
        $this->assertSame(0, Estimate::count());
    }

    public function test_tanggal_31_februari_ditolak(): void
    {
        $this->withHeaders($this->headers())->postJson('/api/trips', [
            'name' => 'Trip Mustahil',
            'departure_date' => '2027-02-31',
            'price_per_person' => 100000,
        ])->assertUnprocessable();
    }

    public function test_force_delete_hanya_dari_sampah(): void
    {
        $p = $this->participant('Masih Aktif', '081234567893');
        $this->withHeaders($this->headers())
            ->deleteJson("/api/trash/participants/{$p->id}")
            ->assertNotFound();
        $this->assertNotNull(Participant::find($p->id));

        $p->delete();
        $this->withHeaders($this->headers())
            ->deleteJson("/api/trash/participants/{$p->id}")
            ->assertOk();
        $this->assertNull(Participant::withTrashed()->find($p->id));
    }

    public function test_denah_default_ikut_kuota_dan_token_kedaluwarsa_dirotasi(): void
    {
        $trip = Trip::create([
            'name' => 'Trip Kuota 33',
            'departure_date' => now()->addDays(10)->toDateString(),
            'price_per_person' => 100000,
            'seat_quota' => 33,
        ]);
        $map = SeatMap::forTrip($trip);
        $this->assertSame(33, (int) $map->total_seats);

        $oldToken = $map->share_token;
        $map->update(['share_expires_at' => now()->subDay()]);
        $map->extendShareExpiry();
        $this->assertNotSame($oldToken, $map->fresh()->share_token);
        $this->assertFalse($map->fresh()->shareExpired());
    }

    public function test_import_pax_desimal_dan_meeting_point_panjang_error_per_baris(): void
    {
        $rows = ParticipantImport::validateRows($this->trip, [
            ['line' => 2, 'name' => 'Desimal', 'whatsapp' => '081234567894',
                'pax' => '2.9', 'meeting_point' => null, 'lead_source' => 'Lainnya'],
            ['line' => 3, 'name' => 'Ilmiah', 'whatsapp' => '081234567895',
                'pax' => '2e1', 'meeting_point' => null, 'lead_source' => 'Lainnya'],
            ['line' => 4, 'name' => 'Titik Panjang', 'whatsapp' => '081234567896',
                'pax' => 1, 'meeting_point' => str_repeat('x', 256),
                'lead_source' => 'Lainnya'],
        ]);
        $this->assertNotEmpty($rows[0]['errors']);
        $this->assertNotEmpty($rows[1]['errors']);
        $this->assertNotEmpty($rows[2]['errors']);
    }

    public function test_adjust_stok_ke_nol_dan_sku_trashed_bisa_dipakai_lagi(): void
    {
        $headers = $this->headers();
        $this->withHeaders($headers)->postJson('/api/inventory-items', [
            'name' => 'Kaos', 'sku' => 'KAOS-1', 'stock' => 5,
        ])->assertCreated();
        $item = InventoryItem::firstOrFail();
        $this->withHeaders($headers)
            ->postJson("/api/inventory-items/{$item->id}/movements", [
                'type' => 'adjust', 'qty' => 0,
            ])->assertOk();
        $this->assertSame(0, (int) $item->fresh()->stock);

        $item->delete();
        $this->withHeaders($headers)->postJson('/api/inventory-items', [
            'name' => 'Kaos Baru', 'sku' => 'KAOS-1', 'stock' => 2,
        ])->assertCreated();
    }

    public function test_backup_tanpa_checksum_ditolak_restore(): void
    {
        $path = DatabaseBackup::create();
        try {
            $this->assertTrue(DatabaseBackup::verify($path));
            File::delete($path.'.sha256');
            $this->assertFalse(DatabaseBackup::verify($path));
            $this->expectException(\RuntimeException::class);
            DatabaseBackup::restore($path);
        } finally {
            File::delete([$path, $path.'.sha256', $path.'.meta.json']);
        }
    }

    public function test_query_array_tidak_500(): void
    {
        $this->withHeaders($this->headers())
            ->getJson('/api/estimates?q[]=x&status[]=open')
            ->assertOk();
        // Halaman marketing hanya untuk role marketing.
        $this->actingAs(User::factory()->marketing()->create())
            ->get('/marketing?month[]=2026-12&status[]=draft')
            ->assertOk();
    }
}
