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

    public function test_live_operasional_json_trip_peserta_bukan_marketing(): void
    {
        $trip = Trip::create([
            'name' => 'zahran house', 'departure_date' => '2027-01-17',
            'price_per_person' => 345000, 'seat_quota' => 36,
        ]);
        $trip->participants()->create([
            'name' => 'Zahran Abdillah', 'whatsapp' => '081299988877', 'pax' => 1,
            'lead_source' => 'Instagram', 'invoice_no' => 'INV-ZHR-001',
        ]);
        ContentItem::create([
            'title' => 'Konten Zahran Rahasia', 'platform' => 'Instagram',
            'format' => 'Reels', 'status' => 'draft',
        ]);

        $operasional = User::factory()->operasional()->create();
        $response = $this->actingAs($operasional)
            ->getJson(route('search.live', ['q' => 'zahran']))
            ->assertOk()
            ->assertJsonPath('groups.0.label', 'Trip')
            ->assertJsonPath('groups.0.items.0.title', 'zahran house')
            ->assertJsonPath('groups.1.label', 'Peserta');

        $this->assertStringNotContainsString('Konten Zahran Rahasia', $response->getContent());
        $this->assertStringContainsString('Invoice INV-ZHR-001', $response->getContent());
    }

    public function test_live_marketing_json_konten_bukan_operasional_dan_tamu_ditolak(): void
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

        $marketing = User::factory()->marketing()->create();
        $response = $this->actingAs($marketing)
            ->getJson(route('search.live', ['q' => 'Dufan']))
            ->assertOk()
            ->assertJsonPath('groups.0.label', 'Konten')
            ->assertJsonPath('groups.0.items.0.title', 'Konten Dufan Seru');

        $this->assertStringNotContainsString('Sinta Dufan', $response->getContent());
        $this->assertStringNotContainsString('Open Trip Dufan Spesial', $response->getContent());

        auth()->logout();
        $this->getJson(route('search.live', ['q' => 'Dufan']))->assertUnauthorized();
        // Query terlalu pendek: grup kosong, bukan error.
        $this->actingAs($marketing)
            ->getJson(route('search.live', ['q' => 'D']))
            ->assertOk()
            ->assertExactJson(['q' => 'D', 'groups' => []]);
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
