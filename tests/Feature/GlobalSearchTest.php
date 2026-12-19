<?php

namespace Tests\Feature;

use App\Models\ContentIdea;
use App\Models\ContentItem;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pencarian global satu kolom, hasil ketat per role. */
class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_operasional_mencari_trip_peserta_invoice_bukan_marketing(): void
    {
        $trip = Trip::create([
            'name' => 'Open Trip Dufan Spesial', 'departure_date' => '2026-12-20',
            'price_per_person' => 335000, 'seat_quota' => 50,
        ]);
        $trip->participants()->create([
            'name' => 'Sinta Dufan', 'whatsapp' => '081299988877', 'pax' => 1,
            'lead_source' => 'Instagram',
        ]);
        ContentItem::create([
            'title' => 'Konten Dufan Rahasia', 'platform' => 'Instagram',
            'format' => 'Reels', 'status' => 'draft',
        ]);

        $operasional = User::factory()->operasional()->create();
        $this->actingAs($operasional)->get(route('search.index', ['q' => 'Dufan']))
            ->assertOk()
            ->assertSee('Open Trip Dufan Spesial')
            ->assertSee('Sinta Dufan')
            ->assertDontSee('Konten Dufan Rahasia');
    }

    public function test_marketing_mencari_konten_ide_bukan_operasional(): void
    {
        $trip = Trip::create([
            'name' => 'Open Trip Dufan Spesial', 'departure_date' => '2026-12-20',
            'price_per_person' => 335000, 'seat_quota' => 50,
        ]);
        $trip->participants()->create([
            'name' => 'Sinta Dufan', 'whatsapp' => '081299988877', 'pax' => 1,
            'lead_source' => 'Instagram',
        ]);
        ContentItem::create([
            'title' => 'Konten Dufan Seru', 'platform' => 'Instagram',
            'format' => 'Reels', 'status' => 'draft',
        ]);
        ContentIdea::create([
            'title' => 'Ide Dufan Lucu', 'type' => 'hook',
            'category' => 'Relatable', 'status' => 'baru',
        ]);

        $marketing = User::factory()->marketing()->create();
        $this->actingAs($marketing)->get(route('search.index', ['q' => 'Dufan']))
            ->assertOk()
            ->assertSee('Konten Dufan Seru')
            ->assertSee('Ide Dufan Lucu')
            ->assertDontSee('Sinta Dufan')
            ->assertDontSee('Open Trip Dufan Spesial');
    }

    public function test_peserta_trip_sampah_tidak_tampil_di_pencarian(): void
    {
        $tripAktif = Trip::create([
            'name' => 'Open Trip Aktif', 'departure_date' => '2026-12-20',
            'price_per_person' => 335000, 'seat_quota' => 50,
        ]);
        $tripAktif->participants()->create([
            'name' => 'Rina Aktif', 'whatsapp' => '081299988871', 'pax' => 1,
            'lead_source' => 'Instagram',
        ]);
        $tripSampah = Trip::create([
            'name' => 'Open Trip Sampah', 'departure_date' => '2026-12-21',
            'price_per_person' => 335000, 'seat_quota' => 50,
        ]);
        $tripSampah->participants()->create([
            'name' => 'Rina Sampah', 'whatsapp' => '081299988872', 'pax' => 1,
            'lead_source' => 'Instagram',
        ]);
        $tripSampah->delete();

        $operasional = User::factory()->operasional()->create();
        $this->actingAs($operasional)->get(route('search.index', ['q' => 'Rina']))
            ->assertOk()
            ->assertSee('Rina Aktif')
            ->assertDontSee('Rina Sampah');
    }
}
