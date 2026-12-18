<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Participant;
use App\Models\Trip;
use App\Models\User;
use App\Support\DatabaseBackup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Idempotency-Key endpoint manifest inti (trip, peserta,
 * refund/reschedule, backup, Sampah trip/peserta, cabut token,
 * seat-map update) + invoice_issued_at di participantArray.
 * Scope terikat ID resource route: kunci sama untuk resource lain
 * harus tetap diproses, bukan replay respons resource pertama.
 */
class ApiIdempotencyManifestTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Trip $trip;

    private string $plain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['name' => 'Admin Uji']);
        [, $this->plain] = ApiToken::issue($this->admin);
        $this->trip = $this->makeTrip('Open Trip Uji');
    }

    private function makeTrip(string $name): Trip
    {
        return Trip::create([
            'name' => $name,
            'departure_date' => now()->addDays(30)->toDateString(),
            'price_per_person' => 100000,
            'seat_quota' => 20,
        ]);
    }

    private function headers(?string $key = null): array
    {
        $headers = ['Authorization' => 'Bearer '.$this->plain];
        if ($key !== null) {
            $headers['Idempotency-Key'] = $key;
        }

        return $headers;
    }

    private function participant(string $name, string $wa, ?Trip $trip = null): Participant
    {
        return ($trip ?? $this->trip)->participants()->create([
            'name' => $name, 'whatsapp' => $wa, 'pax' => 1,
        ]);
    }

    public function test_invoice_issued_at_null_lalu_tanggal_asli(): void
    {
        $p = $this->participant('Peserta Invoice', '081234567801');

        $this->withHeaders($this->headers())
            ->getJson("/api/trips/{$this->trip->id}/participants")
            ->assertOk()
            ->assertJsonPath('data.0.invoice_issued_at', null);

        // Tanggal terbit lama: API harus mengirim tanggal itu,
        // bukan tanggal hari ini (PDF APK memakai tanggal asli).
        $p->update(['invoice_no' => 'INV-UJI-1', 'invoice_issued_at' => '2026-11-05']);
        $this->withHeaders($this->headers())
            ->getJson("/api/trips/{$this->trip->id}/participants")
            ->assertOk()
            ->assertJsonPath('data.0.invoice_issued_at', '2026-11-05');
    }

    public function test_trip_store_update_destroy_idempotent(): void
    {
        $payload = [
            'name' => 'Trip Idempotent',
            'departure_date' => now()->addDays(40)->toDateString(),
            'price_per_person' => 150000,
            'seat_quota' => 10,
        ];
        $first = $this->withHeaders($this->headers('trip-store-1'))
            ->postJson('/api/trips', $payload)->assertCreated();
        $tripId = $first->json('data.id');

        $this->withHeaders($this->headers('trip-store-1'))
            ->postJson('/api/trips', $payload)
            ->assertCreated()
            ->assertHeader('Idempotent-Replay', 'true')
            ->assertJsonPath('data.id', $tripId);
        $this->assertSame(1, Trip::where('name', 'Trip Idempotent')->count());

        // Kunci sama, isi beda: ditolak, tidak membuat trip lain.
        $this->withHeaders($this->headers('trip-store-1'))
            ->postJson('/api/trips', [...$payload, 'name' => 'Trip Lain'])
            ->assertStatus(409);
        $this->assertSame(0, Trip::where('name', 'Trip Lain')->count());

        // Update: kiriman ulang replay; kunci sama untuk trip lain
        // tetap diproses (scope terikat ID trip).
        $update = ['name' => 'Trip Idempotent Baru'];
        $this->withHeaders($this->headers('trip-update-1'))
            ->putJson("/api/trips/{$tripId}", $update)->assertOk();
        $this->withHeaders($this->headers('trip-update-1'))
            ->putJson("/api/trips/{$tripId}", $update)
            ->assertOk()->assertHeader('Idempotent-Replay', 'true');
        $this->withHeaders($this->headers('trip-update-1'))
            ->putJson("/api/trips/{$this->trip->id}", $update)
            ->assertOk()->assertHeaderMissing('Idempotent-Replay');
        $this->assertSame('Trip Idempotent Baru', $this->trip->fresh()->name);

        // Destroy: kiriman ulang setelah soft-delete replay respons
        // pertama, bukan 404; kunci sama untuk trip lain memproses.
        $this->withHeaders($this->headers('trip-destroy-1'))
            ->deleteJson("/api/trips/{$tripId}")->assertOk();
        $this->withHeaders($this->headers('trip-destroy-1'))
            ->deleteJson("/api/trips/{$tripId}")
            ->assertOk()->assertHeader('Idempotent-Replay', 'true');
        $this->assertNotNull(Trip::withTrashed()->find($tripId)?->deleted_at);

        $other = $this->makeTrip('Trip Hapus Lain');
        $this->withHeaders($this->headers('trip-destroy-1'))
            ->deleteJson("/api/trips/{$other->id}")
            ->assertOk()->assertHeaderMissing('Idempotent-Replay');
        $this->assertNotNull(Trip::withTrashed()->find($other->id)?->deleted_at);
    }

    public function test_peserta_store_update_destroy_idempotent(): void
    {
        $payload = ['name' => 'Peserta Idem', 'whatsapp' => '081234567802', 'pax' => 2];
        $first = $this->withHeaders($this->headers('peserta-store-1'))
            ->postJson("/api/trips/{$this->trip->id}/participants", $payload)
            ->assertCreated();
        $participantId = $first->json('data.id');

        $this->withHeaders($this->headers('peserta-store-1'))
            ->postJson("/api/trips/{$this->trip->id}/participants", $payload)
            ->assertCreated()
            ->assertHeader('Idempotent-Replay', 'true')
            ->assertJsonPath('data.id', $participantId);
        $this->assertSame(1, Participant::where('whatsapp', '081234567802')->count());

        // Kunci + isi sama ke trip lain: peserta baru, bukan replay.
        $otherTrip = $this->makeTrip('Trip Peserta Lain');
        $this->withHeaders($this->headers('peserta-store-1'))
            ->postJson("/api/trips/{$otherTrip->id}/participants", $payload)
            ->assertCreated()->assertHeaderMissing('Idempotent-Replay');
        $this->assertSame(2, Participant::where('whatsapp', '081234567802')->count());

        $update = [...$payload, 'name' => 'Peserta Idem Baru'];
        $this->withHeaders($this->headers('peserta-update-1'))
            ->putJson("/api/participants/{$participantId}", $update)->assertOk();
        $this->withHeaders($this->headers('peserta-update-1'))
            ->putJson("/api/participants/{$participantId}", $update)
            ->assertOk()->assertHeader('Idempotent-Replay', 'true');

        $this->withHeaders($this->headers('peserta-destroy-1'))
            ->deleteJson("/api/participants/{$participantId}")->assertOk();
        $this->withHeaders($this->headers('peserta-destroy-1'))
            ->deleteJson("/api/participants/{$participantId}")
            ->assertOk()->assertHeader('Idempotent-Replay', 'true');
        $this->assertNotNull(
            Participant::withTrashed()->find($participantId)?->deleted_at);
    }

    public function test_refund_dan_reschedule_idempotent(): void
    {
        $p = $this->participant('Peserta Refund', '081234567803');

        // Tanpa idempotency refund kedua ditolak; kiriman ulang
        // dengan kunci sama harus replay sukses pertama.
        $this->withHeaders($this->headers('refund-1'))
            ->postJson("/api/participants/{$p->id}/refund", ['refund_amount' => 0])
            ->assertOk();
        $this->withHeaders($this->headers('refund-1'))
            ->postJson("/api/participants/{$p->id}/refund", ['refund_amount' => 0])
            ->assertOk()->assertHeader('Idempotent-Replay', 'true');
        $this->assertSame(1, $p->histories()->where('type', 'refund')->count());

        // Kunci sama untuk peserta lain tetap diproses.
        $q = $this->participant('Peserta Refund Lain', '081234567804');
        $this->withHeaders($this->headers('refund-1'))
            ->postJson("/api/participants/{$q->id}/refund", ['refund_amount' => 0])
            ->assertOk()->assertHeaderMissing('Idempotent-Replay');

        $target = $this->makeTrip('Trip Tujuan Reschedule');
        $r = $this->participant('Peserta Reschedule', '081234567805');
        $this->withHeaders($this->headers('reschedule-1'))
            ->postJson("/api/participants/{$r->id}/reschedule",
                ['to_trip_id' => $target->id])
            ->assertOk();
        // Kiriman ulang: tanpa replay ini akan ditolak karena
        // peserta sudah berada di trip tujuan.
        $this->withHeaders($this->headers('reschedule-1'))
            ->postJson("/api/participants/{$r->id}/reschedule",
                ['to_trip_id' => $target->id])
            ->assertOk()->assertHeader('Idempotent-Replay', 'true');
        $this->assertSame(1, $r->histories()->where('type', 'reschedule')->count());
        $this->assertSame($target->id, (int) $r->fresh()->trip_id);
    }

    public function test_backup_idempotent(): void
    {
        $name = null;
        try {
            $first = $this->withHeaders($this->headers('backup-1'))
                ->postJson('/api/backup')->assertCreated();
            $name = $first->json('data.name');

            $this->withHeaders($this->headers('backup-1'))
                ->postJson('/api/backup')
                ->assertCreated()
                ->assertHeader('Idempotent-Replay', 'true')
                ->assertJsonPath('data.name', $name);
        } finally {
            if ($name) {
                $path = DatabaseBackup::directory().'/'.$name;
                File::delete([$path, $path.'.sha256', $path.'.meta.json']);
            }
        }
    }

    public function test_trash_trip_peserta_restore_force_delete_idempotent(): void
    {
        $p = $this->participant('Peserta Sampah', '081234567806');
        $p->delete();

        $this->withHeaders($this->headers('trash-p-restore-1'))
            ->postJson("/api/trash/participants/{$p->id}/restore")->assertOk();
        $this->withHeaders($this->headers('trash-p-restore-1'))
            ->postJson("/api/trash/participants/{$p->id}/restore")
            ->assertOk()->assertHeader('Idempotent-Replay', 'true');
        $this->assertNull(Participant::find($p->id)?->deleted_at);

        $p->fresh()->delete();
        $this->withHeaders($this->headers('trash-p-force-1'))
            ->deleteJson("/api/trash/participants/{$p->id}")->assertOk();
        // Kiriman ulang setelah hapus permanen: replay, bukan 404.
        $this->withHeaders($this->headers('trash-p-force-1'))
            ->deleteJson("/api/trash/participants/{$p->id}")
            ->assertOk()->assertHeader('Idempotent-Replay', 'true');
        $this->assertNull(Participant::withTrashed()->find($p->id));

        $trip = $this->makeTrip('Trip Sampah');
        $trip->delete();
        $this->withHeaders($this->headers('trash-t-restore-1'))
            ->postJson("/api/trash/trips/{$trip->id}/restore")->assertOk();
        $this->withHeaders($this->headers('trash-t-restore-1'))
            ->postJson("/api/trash/trips/{$trip->id}/restore")
            ->assertOk()->assertHeader('Idempotent-Replay', 'true');

        $trip->fresh()->delete();
        $this->withHeaders($this->headers('trash-t-force-1'))
            ->deleteJson("/api/trash/trips/{$trip->id}")->assertOk();
        $this->withHeaders($this->headers('trash-t-force-1'))
            ->deleteJson("/api/trash/trips/{$trip->id}")
            ->assertOk()->assertHeader('Idempotent-Replay', 'true');
        $this->assertNull(Trip::withTrashed()->find($trip->id));
    }

    public function test_cabut_token_idempotent(): void
    {
        [$victim] = ApiToken::issue($this->admin, 'HP Lama');
        $this->withHeaders($this->headers('token-revoke-1'))
            ->deleteJson("/api/tokens/{$victim->id}")->assertOk();
        // Kiriman ulang: replay, bukan 404 token sudah hilang.
        $this->withHeaders($this->headers('token-revoke-1'))
            ->deleteJson("/api/tokens/{$victim->id}")
            ->assertOk()->assertHeader('Idempotent-Replay', 'true');

        // Kunci sama untuk token lain tetap mencabut token itu.
        [$victim2] = ApiToken::issue($this->admin, 'HP Lain');
        $this->withHeaders($this->headers('token-revoke-1'))
            ->deleteJson("/api/tokens/{$victim2->id}")
            ->assertOk()->assertHeaderMissing('Idempotent-Replay');
        $this->assertNull(ApiToken::find($victim2->id));

        ApiToken::issue($this->admin, 'HP A');
        ApiToken::issue($this->admin, 'HP B');
        $first = $this->withHeaders($this->headers('token-revoke-others-1'))
            ->postJson('/api/tokens/revoke-others')->assertOk();
        $this->assertSame(2, $first->json('data.revoked'));
        // Kiriman ulang mengembalikan hitungan pertama (replay),
        // bukan 0 dari pemrosesan kedua.
        $this->withHeaders($this->headers('token-revoke-others-1'))
            ->postJson('/api/tokens/revoke-others')
            ->assertOk()
            ->assertHeader('Idempotent-Replay', 'true')
            ->assertJsonPath('data.revoked', 2);
    }

    public function test_seat_map_update_idempotent_terikat_trip(): void
    {
        $payload = ['preset' => 'hiace'];
        $this->withHeaders($this->headers('seat-map-1'))
            ->putJson("/api/trips/{$this->trip->id}/seat-map", $payload)
            ->assertOk()->assertJsonPath('data.total_seats', 15);
        $this->withHeaders($this->headers('seat-map-1'))
            ->putJson("/api/trips/{$this->trip->id}/seat-map", $payload)
            ->assertOk()->assertHeader('Idempotent-Replay', 'true');

        // Kunci + isi sama untuk trip lain tetap diproses.
        $other = $this->makeTrip('Trip Denah Lain');
        $this->withHeaders($this->headers('seat-map-1'))
            ->putJson("/api/trips/{$other->id}/seat-map", $payload)
            ->assertOk()
            ->assertHeaderMissing('Idempotent-Replay')
            ->assertJsonPath('data.total_seats', 15);

        // Kunci sama, isi beda untuk trip yang sama: 409.
        $this->withHeaders($this->headers('seat-map-1'))
            ->putJson("/api/trips/{$this->trip->id}/seat-map",
                ['preset' => 'bus_medium'])
            ->assertStatus(409);
    }
}
