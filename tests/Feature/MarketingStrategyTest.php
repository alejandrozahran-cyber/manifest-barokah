<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\ContentIdea;
use App\Models\ContentItem;
use App\Models\User;
use App\Support\WeeklyStrategy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Panel Strategi Mingguan: web + API, khusus role marketing. */
class MarketingStrategyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 13:00:00'); // Jumat
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_strategi_dari_data_asli_dan_hook_bank_ide(): void
    {
        foreach (range(1, 4) as $i) {
            ContentItem::create([
                'title' => "Reels {$i}", 'platform' => 'Instagram', 'format' => 'Reels',
                'status' => 'posted', 'posted_at' => "2026-12-1{$i} 19:00",
                'views' => 5000, 'likes' => 200, 'comments' => 20, 'shares' => 10, 'saves' => 30,
            ]);
        }
        ContentIdea::create([
            'title' => 'Hook dari bank ideku', 'type' => 'hook',
            'category' => 'Relatable / Lucu', 'description' => 'Buka dengan keluhan pekerja.',
            'status' => 'baru',
        ]);

        $s = WeeklyStrategy::build();
        $this->assertSame('Reels', $s['formats'][0]['format']);
        $this->assertSame('data akun 90 hari', $s['formats'][0]['basis']);
        $ig = collect($s['best_times'])->firstWhere('platform', 'Instagram');
        $this->assertSame(['19.00–20.00'], $ig['windows']);
        $this->assertStringContainsString('data akun', $ig['basis']);
        $this->assertSame('Hook dari bank ideku', $s['hooks'][0]['hook']);
        $this->assertSame('Bank Ide', $s['hooks'][0]['source']);
        $this->assertNotEmpty($s['recommendations']);
        $this->assertSame(4, $s['this_week']['kpi_posted']);
    }

    public function test_data_kosong_pakai_patokan_umum_berlabel(): void
    {
        $s = WeeklyStrategy::build();
        $this->assertSame('patokan umum', $s['formats'][0]['basis']);
        foreach ($s['best_times'] as $j) {
            $this->assertStringContainsString('patokan umum', $j['basis']);
            $this->assertNotEmpty($j['windows']);
        }
        $this->assertCount(5, $s['hooks']);
        $this->assertStringContainsString('belum cukup', $s['data_basis']);
    }

    public function test_web_dan_api_hanya_role_marketing(): void
    {
        $marketing = User::factory()->marketing()->create();
        $operasional = User::factory()->operasional()->create();

        $this->actingAs($marketing)->get(route('marketing.strategy'))
            ->assertOk()->assertSee('Strategi Mingguan')
            ->assertSee('Jam Posting Terbaik')->assertSee('Ide Hook Tren Wisata');
        $this->actingAs($operasional)->get(route('marketing.strategy'))
            ->assertRedirect();

        [, $tokenM] = ApiToken::issue($marketing, 'test');
        $this->withHeader('Authorization', 'Bearer '.$tokenM)
            ->getJson('/api/marketing/strategy')->assertOk()
            ->assertJsonStructure(['week_label', 'this_week', 'recommendations',
                'best_times', 'formats', 'hooks', 'data_basis']);

        [, $tokenO] = ApiToken::issue($operasional, 'test');
        $this->withHeader('Authorization', 'Bearer '.$tokenO)
            ->getJson('/api/marketing/strategy')->assertForbidden();
    }
}
