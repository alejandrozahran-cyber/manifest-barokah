<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\ContentIdea;
use App\Models\ContentItem;
use App\Models\Trip;
use App\Models\User;
use App\Support\MarketingReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Fitur digital marketing pilihan Zahran 1, 6, 4, 3:
 * pusat konten, pengingat posting, bank ide & hook, laporan bulanan.
 * Tanpa log lead manual.
 */
class MarketingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-16 19:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_pusat_konten_kalender_dan_kpi(): void
    {
        $admin = User::factory()->marketing()->create();

        $this->actingAs($admin)->post(route('marketing.contents.store'), [
            'title' => 'Kerja Terus Carousel', 'platform' => 'Instagram', 'format' => 'Carousel',
            'status' => 'scheduled', 'scheduled_at' => '2026-12-16 19:30',
            'caption' => 'Caption siap copas',
        ])->assertRedirect()->assertSessionHas('success');

        // 3 konten terposting bulan ini.
        foreach (range(1, 3) as $i) {
            ContentItem::create([
                'title' => "Konten {$i}", 'platform' => 'TikTok', 'format' => 'Video',
                'status' => 'posted', 'posted_at' => "2026-12-0{$i} 19:00",
                'views' => 1000 * $i, 'likes' => 100, 'comments' => 10, 'shares' => 5, 'saves' => 5,
                'new_followers' => 10,
            ]);
        }

        $kpi = ContentItem::kpiProgress('2026-12');
        $this->assertSame(3, $kpi['posted']);
        $this->assertSame(20, $kpi['target_min']);
        $this->assertSame(25, $kpi['target_max']);
        $this->assertSame(17, $kpi['remaining_to_min']);
        $this->assertSame(4, $kpi['planned']); // 3 terposting + 1 terjadwal

        $this->actingAs($admin)->get(route('marketing.index', ['month' => '2026-12']))
            ->assertOk()
            ->assertSee('Pusat Konten')
            ->assertSee('Kerja Terus Carousel')
            ->assertSee('3 terposting dari target 20–25');
    }

    public function test_pengingat_hari_ini_terlewat_dan_tandai_terposting(): void
    {
        $admin = User::factory()->marketing()->create();
        $today = ContentItem::create([
            'title' => 'Posting Malam Ini', 'platform' => 'Instagram',
            'status' => 'scheduled', 'scheduled_at' => '2026-12-16 20:00',
        ]);
        $overdue = ContentItem::create([
            'title' => 'Lupa Posting Kemarin', 'platform' => 'TikTok',
            'status' => 'scheduled', 'scheduled_at' => '2026-12-15 19:00',
        ]);
        ContentItem::create([
            'title' => 'Sudah Naik', 'platform' => 'Facebook',
            'status' => 'posted', 'posted_at' => '2026-12-15 19:00',
            'scheduled_at' => '2026-12-15 19:00',
        ]);

        $this->assertSame([$today->id], ContentItem::dueToday()->pluck('id')->all());
        $this->assertSame([$overdue->id], ContentItem::overdue()->pluck('id')->all());

        // Pengingat muncul di pusat konten (role marketing).
        // Dashboard trip operasional BUKAN hak akun marketing lagi:
        // diarahkan pulang ke Pusat Konten.
        $this->actingAs($admin)->get(route('marketing.index'))
            ->assertOk()->assertSee('Pengingat Posting')->assertSee('Terlewat');
        $this->actingAs($admin)->get(route('trips.index'))
            ->assertRedirect(route('marketing.index'));

        $this->actingAs($admin)->post(route('marketing.contents.markPosted', $today), [
            'post_url' => 'https://www.instagram.com/p/contoh/',
        ])->assertRedirect();
        $today->refresh();
        $this->assertSame('posted', $today->status);
        $this->assertNotNull($today->posted_at);
        $this->assertSame('https://www.instagram.com/p/contoh/', $today->post_url);
        $this->assertCount(0, ContentItem::dueToday()->get());
    }

    public function test_bank_ide_hook_audio_jadi_konten(): void
    {
        $admin = User::factory()->marketing()->create();

        $this->actingAs($admin)->post(route('marketing.ideas.store'), [
            'title' => 'POV gaji masuk', 'type' => 'hook', 'category' => 'Relatable / Lucu',
            'description' => 'Kerja terus, tapi liburannya kapan?',
        ])->assertRedirect();
        $this->actingAs($admin)->post(route('marketing.ideas.store'), [
            'title' => 'Audio happy', 'type' => 'audio', 'audio_name' => 'Lagu Contoh – Penyanyi Contoh',
        ])->assertRedirect();

        $hook = ContentIdea::where('type', 'hook')->firstOrFail();
        $this->actingAs($admin)->post(route('marketing.ideas.convert', $hook), [
            'platform' => 'TikTok', 'scheduled_at' => '2026-12-17 19:00',
        ])->assertRedirect();

        $item = ContentItem::firstOrFail();
        $this->assertSame('POV gaji masuk', $item->title);
        $this->assertSame('TikTok', $item->platform);
        $this->assertSame('scheduled', $item->status);
        $this->assertSame('Kerja terus, tapi liburannya kapan?', $item->script);
        $this->assertSame($hook->id, $item->content_idea_id);
        $this->assertSame('dipakai', $hook->fresh()->status);

        $audio = ContentIdea::where('type', 'audio')->firstOrFail();
        $audioItem = $audio->convertToContentItem();
        $this->assertStringContainsString('Audio trending: Lagu Contoh', $audioItem->notes);
        $this->assertSame('draft', $audioItem->status);
    }

    public function test_laporan_bulanan_dari_konten_dan_manifest_digital(): void
    {
        $admin = User::factory()->marketing()->create();
        ContentItem::create([
            'title' => 'Reels Dufan', 'platform' => 'Instagram', 'format' => 'Reels',
            'status' => 'posted', 'posted_at' => '2026-12-10 19:00',
            'views' => 50000, 'likes' => 3000, 'comments' => 200, 'shares' => 300, 'saves' => 500,
            'new_followers' => 120,
        ]);
        ContentItem::create([
            'title' => 'Video TikTok', 'platform' => 'TikTok', 'format' => 'Video',
            'status' => 'posted', 'posted_at' => '2026-12-12 19:00',
            'views' => 20000, 'likes' => 1000, 'comments' => 50, 'shares' => 100, 'saves' => 50,
            'new_followers' => 80,
        ]);

        $trip = Trip::create([
            'name' => 'Open Trip Dufan Ancol', 'departure_date' => '2027-01-17',
            'price_per_person' => 345000, 'seat_quota' => 50,
        ]);
        $ig = $trip->participants()->create([
            'name' => 'Peserta IG', 'whatsapp' => '081200000010', 'pax' => 2,
            'lead_source' => 'Instagram',
        ]);
        $ig->payments()->create(['amount' => 690000, 'paid_at' => '2026-12-11']);
        $wa = $trip->participants()->create([
            'name' => 'Peserta WA', 'whatsapp' => '081200000011', 'pax' => 1,
            'lead_source' => 'WhatsApp',
        ]);
        $wa->payments()->create(['amount' => 345000, 'paid_at' => '2026-12-11']);

        $r = MarketingReport::build('2026-12');
        $this->assertSame(2, $r['contents_posted']);
        $this->assertSame(70000, $r['views']);
        $this->assertSame(5200, $r['engagement']);
        $this->assertSame(200, $r['new_followers']); // jumlah per konten
        $this->assertSame('Reels Dufan', $r['best_content']->title);
        // WhatsApp tidak dihitung sumber digital.
        $this->assertSame(1, $r['digital_participants']);
        $this->assertSame(2, $r['digital_pax']);
        $this->assertSame(690000, $r['digital_money_in']);
        $this->assertStringContainsString('LAPORAN DIGITAL MARKETING', MarketingReport::text($r));

        // Total follower manual menang atas jumlah per konten.
        $this->actingAs($admin)->put(route('marketing.report.stat'), [
            'month' => '2026-12', 'new_followers' => 350, 'total_followers' => 5200,
        ])->assertRedirect();
        $r2 = MarketingReport::build('2026-12');
        $this->assertSame(350, $r2['new_followers']);
        $this->assertSame(5200, $r2['total_followers']);

        $this->actingAs($admin)->get(route('marketing.report', ['month' => '2026-12']))
            ->assertOk()->assertSee('Laporan Digital Marketing')->assertSee('Reels Dufan');
        $csv = $this->actingAs($admin)->get(route('marketing.report.csv', ['month' => '2026-12']));
        $csv->assertOk();
        $this->assertStringContainsString('Reels Dufan', $csv->streamedContent());
        $this->assertStringContainsString('690000', $csv->streamedContent());
    }

    public function test_api_marketing_untuk_flutter(): void
    {
        $admin = User::factory()->marketing()->create();
        [, $token] = ApiToken::issue($admin);
        $headers = ['Authorization' => 'Bearer '.$token];

        $this->withHeaders($headers)->postJson('/api/marketing/ideas', [
            'title' => 'Ide dari HP', 'type' => 'ide', 'category' => 'Open Trip',
            'description' => 'Konsep singkat',
        ])->assertCreated()->assertJsonPath('data.title', 'Ide dari HP');

        $ideaId = ContentIdea::firstOrFail()->id;
        $this->withHeaders($headers)->postJson("/api/marketing/ideas/{$ideaId}/convert", [
            'platform' => 'Instagram', 'scheduled_at' => '2026-12-16 20:00',
        ])->assertCreated()->assertJsonPath('data.status', 'scheduled');

        $this->withHeaders($headers)->getJson('/api/marketing/dashboard')
            ->assertOk()
            ->assertJsonPath('kpi.target_min', 20)
            ->assertJsonCount(1, 'due_today');

        $contentId = ContentItem::firstOrFail()->id;
        $this->withHeaders($headers)->postJson("/api/marketing/contents/{$contentId}/mark-posted", [])
            ->assertOk()->assertJsonPath('data.status', 'posted');

        $this->withHeaders($headers)->getJson('/api/marketing/report?month=2026-12')
            ->assertOk()
            ->assertJsonPath('contents_posted', 1)
            ->assertJsonStructure(['text', 'per_platform', 'per_source', 'digital_money_in']);

        $this->withHeaders($headers)->putJson('/api/marketing/monthly-stat', [
            'month' => '2026-12', 'new_followers' => 99,
        ])->assertOk()->assertJsonPath('data.new_followers', 99);

        // Tanpa token ditolak.
        $this->flushHeaders();
        $this->getJson('/api/marketing/dashboard')->assertUnauthorized();
    }
}
