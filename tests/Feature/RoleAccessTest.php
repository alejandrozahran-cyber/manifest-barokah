<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Role akun Manifest (keputusan Zahran 18 Des 2026):
 * - adminzahran: HANYA Digital Marketing, bukan akses penuh.
 * - adminsyifa: operasional, Digital Marketing dihilangkan.
 * Ditegakkan middleware role di web + API, bukan cuma menu.
 */
class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_dua_akun_bukan_duplikat_dan_role_benar(): void
    {
        (new DatabaseSeeder)->run();
        (new DatabaseSeeder)->run(); // seed ulang tidak menggandakan

        $this->assertSame(2, User::count());
        $this->assertSame(1, User::where('username', 'adminzahran')->count());
        $this->assertSame(1, User::where('username', 'adminsyifa')->count());
        $this->assertSame('marketing',
            User::where('username', 'adminzahran')->value('role'));
        $this->assertSame('operasional',
            User::where('username', 'adminsyifa')->value('role'));
    }

    public function test_web_marketing_hanya_digital_marketing(): void
    {
        $zahran = User::factory()->marketing()->create(['username' => 'adminzahran']);

        $this->actingAs($zahran)->get(route('marketing.index'))
            ->assertOk()->assertSee('Digital Marketing')
            ->assertDontSee('Daftar Trip');
        $this->actingAs($zahran)->get(route('marketing.ideas.index'))
            ->assertOk();
        $this->actingAs($zahran)->get(route('marketing.report'))->assertOk();

        // Halaman operasional: diarahkan pulang ke Pusat Konten.
        foreach (['trips.index', 'reminders.index', 'notifications.index',
            'invoices.dashboard', 'invoices.advance.index', 'backups.index',
            'audit-log.index', 'trash.index', 'invoice-settings.edit'] as $name) {
            $this->actingAs($zahran)->get(route($name))
                ->assertRedirect(route('marketing.index'));
        }

        // Mutasi operasional ditolak 403 dan tidak dijalankan.
        $this->actingAs($zahran)->post(route('trips.store'), [
            'name' => 'Trip Ilegal', 'departure_date' => '2027-01-17',
            'price_per_person' => 100000, 'seat_quota' => 10,
        ])->assertForbidden();
        $this->assertDatabaseMissing('trips', ['name' => 'Trip Ilegal']);

        // Akun sendiri tetap boleh: ganti password + token API.
        $this->actingAs($zahran)->get(route('password.edit'))->assertOk();
        $this->actingAs($zahran)->get(route('api-tokens.index'))->assertOk();
    }

    public function test_web_operasional_tanpa_digital_marketing(): void
    {
        $syifa = User::factory()->operasional()->create(['username' => 'adminsyifa']);

        $this->actingAs($syifa)->get(route('trips.index'))
            ->assertOk()->assertDontSee('Digital Marketing')
            ->assertDontSee('Pengingat Posting Hari Ini');
        $this->actingAs($syifa)->get(route('invoices.dashboard'))->assertOk();
        $this->actingAs($syifa)->get(route('backups.index'))->assertOk();

        foreach (['marketing.index', 'marketing.ideas.index', 'marketing.report'] as $name) {
            $this->actingAs($syifa)->get(route($name))
                ->assertRedirect(route('trips.index'));
        }
        $this->actingAs($syifa)->post(route('marketing.contents.store'), [
            'title' => 'Konten Ilegal', 'platform' => 'Instagram',
            'format' => 'Carousel', 'status' => 'draft',
        ])->assertForbidden();
        $this->assertDatabaseMissing('content_items', ['title' => 'Konten Ilegal']);

        $this->actingAs($syifa)->get(route('password.edit'))->assertOk();
        $this->actingAs($syifa)->get(route('api-tokens.index'))->assertOk();
    }

    public function test_login_mendarat_di_beranda_role(): void
    {
        (new DatabaseSeeder)->run();

        $this->post('/login', [
            'username' => 'adminzahran', 'password' => 'adminzahran',
        ])->assertRedirect(route('marketing.index'));
        $this->post(route('logout'));

        $this->post('/login', [
            'username' => 'adminsyifa', 'password' => 'adminsyifa',
        ])->assertRedirect(route('trips.index'));
    }

    public function test_api_role_ditegakkan(): void
    {
        $zahran = User::factory()->marketing()->create();
        [, $tokenZ] = ApiToken::issue($zahran);
        $hz = ['Authorization' => 'Bearer '.$tokenZ];

        $this->withHeaders($hz)->getJson('/api/me')
            ->assertOk()->assertJsonPath('data.role', 'marketing');
        $this->withHeaders($hz)->getJson('/api/marketing/dashboard')->assertOk();
        $this->withHeaders($hz)->getJson('/api/marketing/contents')->assertOk();
        foreach (['/api/trips', '/api/invoices', '/api/manual-invoices',
            '/api/reminders', '/api/notifications', '/api/backups',
            '/api/audit-log', '/api/trash', '/api/invoice-settings'] as $url) {
            $this->withHeaders($hz)->getJson($url)->assertForbidden();
        }
        $this->withHeaders($hz)->postJson('/api/trips', [
            'name' => 'Trip Ilegal', 'departure_date' => '2027-01-17',
            'price_per_person' => 100000, 'seat_quota' => 10,
        ])->assertForbidden();
        // Token sendiri tetap boleh kedua role.
        $this->withHeaders($hz)->getJson('/api/tokens')->assertOk();

        $syifa = User::factory()->operasional()->create();
        [, $tokenS] = ApiToken::issue($syifa);
        $hs = ['Authorization' => 'Bearer '.$tokenS];

        $this->withHeaders($hs)->getJson('/api/me')
            ->assertOk()->assertJsonPath('data.role', 'operasional');
        $this->withHeaders($hs)->getJson('/api/trips')->assertOk();
        foreach (['/api/marketing/dashboard', '/api/marketing/contents',
            '/api/marketing/ideas', '/api/marketing/report'] as $url) {
            $this->withHeaders($hs)->getJson($url)->assertForbidden();
        }
        $this->withHeaders($hs)->postJson('/api/marketing/ideas', [
            'title' => 'Ide Ilegal', 'type' => 'ide',
        ])->assertForbidden();
        $this->assertDatabaseMissing('content_ideas', ['title' => 'Ide Ilegal']);
        $this->withHeaders($hs)->getJson('/api/tokens')->assertOk();
    }
}
