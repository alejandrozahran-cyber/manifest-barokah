<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\ContentItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiMarketingReportExportTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $user): array
    {
        [, $token] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_native_csv_matches_browser_for_exact_month_and_escapes_formula_cells(): void
    {
        $marketing = User::factory()->marketing()->create();
        ContentItem::create([
            'title' => '=1+2', 'platform' => 'Instagram', 'format' => 'Carousel',
            'status' => 'posted', 'posted_at' => '2026-12-06 10:00:00',
            'views' => 1234, 'likes' => 23, 'comments' => 7,
        ]);
        ContentItem::create([
            'title' => 'Bulan Lain', 'platform' => 'TikTok', 'format' => 'Video',
            'status' => 'posted', 'posted_at' => '2027-01-06 10:00:00', 'views' => 999,
        ]);
        ContentItem::create([
            'title' => 'Draft Tidak Termasuk', 'platform' => 'Instagram',
            'status' => 'draft', 'scheduled_at' => '2026-12-06 10:00:00',
        ]);
        $headers = $this->headers($marketing);
        $this->putJson('/api/marketing/monthly-stat', [
            'month' => '2026-12', 'new_followers' => 13,
            'total_followers' => 42, 'notes' => 'Catatan uji',
        ], $headers)->assertOk();
        $this->getJson('/api/marketing/report?month=2026-12', $headers)
            ->assertOk()->assertJsonPath('new_followers_manual', 13)
            ->assertJsonPath('monthly_notes', 'Catatan uji')
            ->assertJsonPath('contents_posted', 1)
            ->assertJsonPath('views', 1234);
        $api = $this->get('/api/marketing/report.csv?month=2026-12', $headers)
            ->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('laporan-marketing-2026-12.csv', $api->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $api->headers->get('Cache-Control'));
        $bytes = $api->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF\"Laporan Digital Marketing Barokah Tour Indonesia\",", $bytes);
        $this->assertStringContainsString("'=1+2", $bytes);
        $this->assertStringContainsString('1234', $bytes);
        $this->assertStringContainsString('Per sumber digital', $bytes);
        $this->assertStringNotContainsString('Bulan Lain', $bytes);
        $this->assertStringNotContainsString('Draft Tidak Termasuk', $bytes);
        $this->assertSame($bytes, $this->actingAs($marketing)->get(route('marketing.report.csv', [
            'month' => '2026-12',
        ]))->assertOk()->streamedContent());
    }

    public function test_native_csv_has_the_same_read_only_owner_and_role_denials_as_web(): void
    {
        $uri = '/api/marketing/report.csv?month=2026-12';
        $this->getJson($uri)->assertUnauthorized();
        $this->getJson($uri, $this->headers(User::factory()->operasional()->create()))->assertForbidden();
        $this->getJson($uri, $this->headers(User::factory()->tourLeader()->create()))->assertForbidden();
        $this->get($uri, $this->headers(User::factory()->owner()->create()))->assertOk();
    }
}
