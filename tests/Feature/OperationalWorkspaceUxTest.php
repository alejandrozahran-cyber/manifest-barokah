<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperationalWorkspaceUxTest extends TestCase
{
    use RefreshDatabase;

    private function trip(string $name, int $days, string $destination = 'Bandung'): Trip
    {
        return Trip::create([
            'name' => $name,
            'destination' => $destination,
            'departure_date' => today()->addDays($days)->toDateString(),
            'price_per_person' => 300000,
            'seat_quota' => 100,
        ]);
    }

    public function test_trip_filters_find_upcoming_first_and_preserve_global_count(): void
    {
        $this->actingAs(User::factory()->operasional()->create());
        $old = $this->trip('Trip Riwayat Lama', -10);
        $recent = $this->trip('Trip Riwayat Baru', -2);
        $near = $this->trip('Trip Besok', 1, 'Bogor');
        $today = $this->trip('Trip Hari Ini', 0);
        $far = $this->trip('Trip Bulan Depan', 35);

        $this->get(route('trips.index'))->assertOk()
            ->assertViewHas('trips', fn ($trips) => $trips->pluck('id')->all() === [$today->id, $near->id, $far->id, $recent->id, $old->id]);
        $this->get(route('trips.index', ['q' => 'Bogor', 'period' => 'upcoming']))->assertOk()
            ->assertViewHas('tripCount', 5)
            ->assertViewHas('trips', fn ($trips) => $trips->pluck('id')->all() === [$near->id]);
        $this->get(route('trips.index', ['period' => 'past']))->assertOk()
            ->assertViewHas('trips', fn ($trips) => $trips->pluck('id')->all() === [$recent->id, $old->id]);
        $this->get(route('trips.index', ['q' => 'Tidak Ada']))->assertOk()
            ->assertSee('Trip tidak ditemukan')->assertViewHas('tripCount', 5);
        $this->get('/daftar-trip?q[]=salah&period[]=salah')->assertOk();
    }

    public function test_trip_filter_paginates_with_search_parameters(): void
    {
        $this->actingAs(User::factory()->operasional()->create());
        for ($i = 1; $i <= 21; $i++) {
            $this->trip('Batch '.$i, $i);
        }
        $this->trip('Bukan batch yang dicari', -1);

        $this->get(route('trips.index', ['q' => 'Batch', 'period' => 'upcoming']))->assertOk()
            ->assertViewHas('trips', fn ($trips) => $trips->total() === 21
                && str_contains($trips->nextPageUrl(), 'q=Batch')
                && str_contains($trips->nextPageUrl(), 'period=upcoming'));
        $this->get(route('trips.index', ['q' => 'Batch', 'period' => 'upcoming', 'page' => 2]))->assertOk()
            ->assertViewHas('trips', fn ($trips) => $trips->pluck('name')->all() === ['Batch 21']);
    }

    public function test_participant_filters_use_same_snapshot_and_refund_semantics_as_status(): void
    {
        $this->actingAs(User::factory()->operasional()->create());
        $trip = $this->trip('Trip Pengujian', 3);
        $other = $this->trip('Trip Lain', 4);
        $make = function (string $name, string $wa, int $amount, array $extra = []) use ($trip): Participant {
            $p = $trip->participants()->create(array_merge(['name' => $name, 'whatsapp' => $wa, 'pax' => 1], $extra));
            if ($amount > 0) {
                $p->payments()->create(['amount' => $amount, 'paid_at' => today()->toDateString()]);
            }

            return $p;
        };

        $belum = $make('Nama Belum', '081200000001', 0);
        $dp = $make('Nama DP', '081200000002', 170000, ['refund_amount' => 100000]);
        $lunas = $make('Nama Lunas Snapshot', '081200000003', 200000, ['invoice_price_per_person' => 200000]);
        $gratis = $make('Nama Gratis', '081200000004', 0, ['invoice_price_per_person' => 0]);
        $refund = $make('Nama Refund', '081200000005', 300000, ['booking_status' => 'refund', 'refund_amount' => 300000]);
        $other->participants()->create(['name' => 'Nama Belum Lain', 'whatsapp' => '081200000006', 'pax' => 1]);
        $deleted = $make('Nama Terhapus', '081200000007', 0);
        $deleted->delete();

        $expect = [
            'belum' => [$belum->id],
            'dp' => [$dp->id],
            'lunas' => [$lunas->id, $gratis->id],
            'outstanding' => [$belum->id, $dp->id],
            'refund' => [$refund->id],
        ];
        foreach ($expect as $status => $ids) {
            $this->get(route('trips.show', [$trip, 'status' => $status]))->assertOk()
                ->assertViewHas('participants', fn ($participants) => $participants->pluck('id')->all() === $ids)
                ->assertViewHas('stats', fn ($stats) => (int) $stats->participants_count === 5);
        }
        $this->get(route('trips.show', [$trip, 'q' => '081200000002', 'status' => 'dp']))->assertOk()
            ->assertViewHas('participants', fn ($participants) => $participants->pluck('id')->all() === [$dp->id]);
        $this->get(route('trips.show', [$trip, 'q' => '+62 812-0000-0002', 'status' => 'dp']))->assertOk()
            ->assertViewHas('participants', fn ($participants) => $participants->pluck('id')->all() === [$dp->id]);
        $this->get(route('trips.show', [$trip, 'q' => 'Nama Belum Lain']))->assertOk()
            ->assertSee('Tidak ada peserta yang cocok')->assertViewHas('participants', fn ($participants) => $participants->isEmpty());
    }

    public function test_operational_dashboard_and_manifest_place_work_before_analysis(): void
    {
        $this->actingAs(User::factory()->operasional()->create());
        $trip = $this->trip('Trip Uji UX', 3);
        $participant = $trip->participants()->create(['name' => 'Nama Peserta UX', 'whatsapp' => '081200000009', 'pax' => 1]);

        $this->get('/')->assertOk()->assertSeeInOrder(['Mulai kerja hari ini', 'Keberangkatan Terdekat', 'Ringkasan keseluruhan', 'Grafik Keuangan']);
        $html = $this->get(route('trips.show', $trip))->assertOk()->getContent();
        $this->assertLessThan(strpos($html, 'id="manifest-peserta"'), strpos($html, 'id="tambah-peserta"'));
        $this->assertLessThan(strpos($html, 'id="manifest-peserta"'), strpos($html, 'id="impor-peserta"'));
        $this->assertStringContainsString('aria-controls="participant-actions-'.$participant->id.'"', $html);
        $this->assertStringContainsString('Catatan, edit data dan tindakan lainnya', $html);
    }
}
