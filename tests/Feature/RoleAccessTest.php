<?php

namespace Tests\Feature;

use App\Models\AdminNotification;
use App\Models\ApiToken;
use App\Models\ContentItem;
use App\Models\Trip;
use App\Models\User;
use App\Support\DatabaseBackup;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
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

    // Seeder fail-closed: password akun baru wajib dari env
    // (tidak ada bawaan di repo publik). Tes memasang password
    // khusus tes lalu mengembalikan env asli sesudahnya.
    private const PASSWORD_SYIFA = 'password-uji-syifa-bukan-live';

    private const PASSWORD_ZAHRAN = 'password-uji-zahran-bukan-live';

    /** @var array<string, string|false> */
    private array $envAsli = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['ADMIN_SYIFA_PASSWORD' => self::PASSWORD_SYIFA,
            'ADMIN_ZAHRAN_PASSWORD' => self::PASSWORD_ZAHRAN] as $key => $value) {
            $this->envAsli[$key] = getenv($key);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
            putenv($key.'='.$value);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->envAsli as $key => $value) {
            if ($value === false) {
                unset($_ENV[$key], $_SERVER[$key]);
                putenv($key);
            } else {
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
                putenv($key.'='.$value);
            }
        }
        parent::tearDown();
    }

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
        // Pantau Lapangan + notifikasi SOS boleh untuk Zahran
        // (ikut memantau tour leader), operasional lain tetap tertutup.
        $this->actingAs($zahran)->get(route('pantau.index'))->assertOk();
        $this->actingAs($zahran)->get(route('notifications.index'))->assertOk();
        foreach (['trips.index', 'reminders.index',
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
                ->assertRedirect(route('dashboard'));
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
            'username' => 'adminzahran', 'password' => self::PASSWORD_ZAHRAN,
        ])->assertRedirect(route('marketing.index'));
        $this->post(route('logout'));

        $this->post('/login', [
            'username' => 'adminsyifa', 'password' => self::PASSWORD_SYIFA,
        ])->assertRedirect(route('dashboard'));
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
        // Web parity: marketing only sees its own SOS/sharelock notices.
        $this->withHeaders($hz)->getJson('/api/notifications')->assertOk()->assertJsonCount(0, 'data');
        foreach (['/api/trips', '/api/invoices', '/api/manual-invoices',
            '/api/reminders', '/api/backups',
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

    public function test_replay_idempotency_tidak_melewati_cek_role(): void
    {
        // Request pertama sah saat operasional, lalu role akun
        // berubah jadi marketing: replay kunci yang sama ke endpoint
        // operasional harus 403, BUKAN replay respons 201 tersimpan.
        $user = User::factory()->operasional()->create();
        [, $token] = ApiToken::issue($user);
        $headers = ['Authorization' => 'Bearer '.$token,
            'Idempotency-Key' => 'replay-role-1'];
        $payload = ['name' => 'Trip Replay Role',
            'departure_date' => '2027-01-17',
            'price_per_person' => 100000, 'seat_quota' => 10];

        $this->withHeaders($headers)->postJson('/api/trips', $payload)
            ->assertCreated();
        // Replay selagi role masih sah: tetap replay seperti biasa.
        $this->withHeaders($headers)->postJson('/api/trips', $payload)
            ->assertCreated()->assertHeader('Idempotent-Replay', 'true');

        $user->update(['role' => 'marketing']);
        $this->withHeaders($headers)->postJson('/api/trips', $payload)
            ->assertForbidden()->assertHeaderMissing('Idempotent-Replay');
        $this->assertSame(1, Trip::where('name', 'Trip Replay Role')->count());

        // Arah sebaliknya: konten marketing lalu role jadi operasional.
        $headers['Idempotency-Key'] = 'replay-role-2';
        $konten = ['title' => 'Konten Replay Role', 'platform' => 'Instagram',
            'format' => 'Carousel', 'status' => 'draft'];
        $this->withHeaders($headers)->postJson('/api/marketing/contents', $konten)
            ->assertCreated();
        $user->update(['role' => 'operasional']);
        $this->withHeaders($headers)->postJson('/api/marketing/contents', $konten)
            ->assertForbidden()->assertHeaderMissing('Idempotent-Replay');
        $this->assertSame(1,
            ContentItem::where('title', 'Konten Replay Role')->count());
    }

    public function test_role_tidak_valid_fail_safe_tanpa_loop_dan_me_jujur(): void
    {
        foreach (['', 'admin', 'superuser'] as $roleAneh) {
            $user = User::factory()->create(['role' => $roleAneh]);
            $this->assertFalse($user->isMarketing());
            $this->assertFalse($user->isOperasional());
            $this->assertFalse($user->hasValidRole());
            $this->assertSame('password.edit', $user->homeRouteName());

            // Web: halaman role mana pun 403 ramah (bukan redirect
            // loop), beranda aman ganti password tetap bisa dibuka.
            $this->actingAs($user)->get(route('trips.index'))
                ->assertForbidden()->assertSee('Role akun ini tidak valid')
                ->assertSee('Ke Ganti Password');
            $this->actingAs($user)->get(route('marketing.index'))
                ->assertForbidden();
            $this->actingAs($user)->get(route('password.edit'))->assertOk();
            $this->actingAs($user)->get('/login')
                ->assertRedirect(route('password.edit'));

            // API: /api/me jujur (role null, bukan 'operasional'),
            // endpoint kedua role sama-sama 403.
            [, $token] = ApiToken::issue($user);
            $headers = ['Authorization' => 'Bearer '.$token];
            $this->withHeaders($headers)->getJson('/api/me')->assertOk()
                ->assertJsonPath('data.role', null)
                ->assertJsonPath('data.role_valid', false)
                ->assertJsonPath('data.role_label', 'Role tidak valid');
            $this->withHeaders($headers)->getJson('/api/trips')->assertForbidden();
            $this->withHeaders($headers)->getJson('/api/marketing/dashboard')
                ->assertForbidden();
        }

        // Kapitalisasi/spasi role sah tetap dikenali ternormalisasi.
        $kapital = User::factory()->create(['role' => ' Marketing ']);
        $this->assertTrue($kapital->isMarketing());
        $this->actingAs($kapital)->get(route('marketing.index'))->assertOk();
    }

    public function test_notifikasi_hanya_untuk_operasional(): void
    {
        $operasional = User::factory()->operasional()->create();
        $marketing = User::factory()->marketing()->create();
        $aneh = User::factory()->create(['role' => 'admin']);
        $trip = Trip::create(['name' => 'Trip Notifikasi Role',
            'departure_date' => now()->addDays(3)->toDateString(),
            'price_per_person' => 100000, 'seat_quota' => 10]);
        $participant = $trip->participants()->create([
            'name' => 'Peserta Notifikasi', 'whatsapp' => '081200000099', 'pax' => 1,
        ]);
        $participant->payments()->create([
            'amount' => 50000, 'paid_at' => now()->toDateString(),
        ]);
        AdminNotification::syncReminders(force: true);

        $penerima = AdminNotification::query()->pluck('user_id')->unique()->all();
        $this->assertSame([$operasional->id], array_values($penerima));
        $this->assertSame(0, AdminNotification::unreadCount($marketing->id));
        $this->assertSame(0, AdminNotification::unreadCount($aneh->id));
        $this->assertGreaterThan(0, AdminNotification::unreadCount($operasional->id));
    }

    public function test_root_marketing_redirect_diam_dan_404_sesuai_role(): void
    {
        $zahran = User::factory()->marketing()->create();
        // Root '/': redirect ke Pusat Konten TANPA banner error.
        $this->actingAs($zahran)->get('/')
            ->assertRedirect(route('marketing.index'))
            ->assertSessionMissing('error');
        // Halaman operasional lain tetap dengan penjelasan.
        $this->actingAs($zahran)->get(route('reminders.index'))
            ->assertRedirect(route('marketing.index'))
            ->assertSessionHas('error');

        $this->actingAs($zahran)->get('/halaman-yang-tidak-ada')
            ->assertNotFound()->assertSee('Ke Pusat Konten')
            ->assertDontSee('Ke Daftar Trip')
            ->assertDontSee('Ke Notifikasi')
            ->assertDontSee('Cek Sampah');

        $syifa = User::factory()->operasional()->create();
        $this->actingAs($syifa)->get('/halaman-yang-tidak-ada')
            ->assertNotFound()->assertSee('Ke Daftar Trip')
            ->assertDontSee('Ke Pusat Konten');
    }

    public function test_seeder_email_bentrok_tidak_crash_dan_akun_kedua_tetap_dibuat(): void
    {
        // Email internal adminsyifa sudah dipakai akun ber-username lain.
        $lama = User::factory()->create([
            'username' => 'akun-lama',
            'email' => 'adminsyifa@barokahtour.local',
            'role' => 'marketing',
        ]);

        (new DatabaseSeeder)->run();

        // Akun lama disamakan jadi operasional adminsyifa, dan
        // adminzahran tetap dibuat (seed tidak berhenti di tengah).
        $this->assertSame('adminsyifa', $lama->fresh()->username);
        $this->assertSame('operasional', $lama->fresh()->role);
        $this->assertSame('marketing',
            User::where('username', 'adminzahran')->value('role'));
        $this->assertSame(2, User::count());
    }

    public function test_migration_backfill_case_insensitive_dan_silang_tidak_operasional(): void
    {
        $kapital = User::factory()->create([
            'username' => 'AdminZahran', 'email' => 'lain@barokahtour.local',
            'role' => 'operasional',
        ]);
        // Identitas silang: username operasional, email marketing.
        $silang = User::factory()->create([
            'username' => 'adminsyifa',
            'email' => 'AdminZahran@BarokahTour.local',
            'role' => 'operasional',
        ]);
        $roleKapital = User::factory()->create([
            'username' => 'akun-lain', 'email' => 'lain2@barokahtour.local',
            'role' => ' Marketing ',
        ]);

        $migration = require database_path(
            'migrations/2026_12_18_000003_normalize_user_roles.php');
        $migration->up();

        $this->assertSame('marketing', $kapital->fresh()->role);
        $this->assertSame('marketing', $silang->fresh()->role);
        $this->assertSame('marketing', $roleKapital->fresh()->role);
    }

    public function test_restore_backup_normalisasi_role_username_kustom_dan_silang(): void
    {
        $envLama = $_ENV['ADMIN_ZAHRAN_USERNAME'] ?? null;
        $_ENV['ADMIN_ZAHRAN_USERNAME'] = 'BosMarketing';
        $_SERVER['ADMIN_ZAHRAN_USERNAME'] = 'BosMarketing';
        putenv('ADMIN_ZAHRAN_USERNAME=BosMarketing');
        $path = null;
        try {
            // Username kustom .env (kapital beda) + role payload
            // 'operasional': identitas marketing harus menang.
            User::factory()->create([
                'username' => 'BOSMARKETING',
                'email' => 'bos@barokahtour.local',
                'role' => 'operasional',
            ]);
            // Identitas silang: username syifa, email zahran.
            User::factory()->create([
                'username' => 'adminsyifa',
                'email' => 'adminzahran@barokahtour.local',
                'role' => 'operasional',
            ]);
            // Role payload kapital/spasi untuk akun tak dikenal.
            User::factory()->create([
                'username' => 'akun-lain',
                'email' => 'lain@barokahtour.local',
                'role' => ' Marketing ',
            ]);

            $path = DatabaseBackup::create();
            DatabaseBackup::restore($path);

            $this->assertSame('marketing',
                User::where('username', 'BOSMARKETING')->value('role'));
            $this->assertSame('marketing',
                User::where('username', 'adminsyifa')->value('role'));
            $this->assertSame('marketing',
                User::where('username', 'akun-lain')->value('role'));
        } finally {
            if ($path !== null) {
                File::delete([$path, $path.'.sha256', $path.'.meta.json']);
            }
            if ($envLama === null) {
                unset($_ENV['ADMIN_ZAHRAN_USERNAME'], $_SERVER['ADMIN_ZAHRAN_USERNAME']);
                putenv('ADMIN_ZAHRAN_USERNAME');
            } else {
                $_ENV['ADMIN_ZAHRAN_USERNAME'] = $envLama;
                $_SERVER['ADMIN_ZAHRAN_USERNAME'] = $envLama;
                putenv('ADMIN_ZAHRAN_USERNAME='.$envLama);
            }
        }
    }
}
