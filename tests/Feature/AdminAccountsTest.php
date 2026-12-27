<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

/**
 * Dua akun admin Barokah Manifest: adminsyifa (Teh Syifa) dan
 * adminzahran (Zahran). Login memakai username, bukan email.
 *
 * Password TIDAK ada bawaannya di repo publik: seeder fail-closed
 * membaca ADMIN_SYIFA_PASSWORD / ADMIN_ZAHRAN_PASSWORD dari env.
 * Tes ini memasang password khusus tes lewat env, persis seperti
 * .env server, dan mengembalikannya sesudah tes.
 */
class AdminAccountsTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD_SYIFA = 'password-uji-syifa-bukan-live';

    private const PASSWORD_ZAHRAN = 'password-uji-zahran-bukan-live';

    /** @var array<string, string|false> */
    private array $envAsli = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->pasangEnvPassword(self::PASSWORD_SYIFA, self::PASSWORD_ZAHRAN);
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

    private function pasangEnvPassword(?string $syifa, ?string $zahran): void
    {
        foreach (['ADMIN_SYIFA_PASSWORD' => $syifa, 'ADMIN_ZAHRAN_PASSWORD' => $zahran] as $key => $value) {
            if (! array_key_exists($key, $this->envAsli)) {
                $this->envAsli[$key] = getenv($key);
            }
            if ($value === null) {
                unset($_ENV[$key], $_SERVER[$key]);
                putenv($key);
            } else {
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
                putenv($key.'='.$value);
            }
        }
    }

    public function test_seeder_membuat_dua_akun_admin_dengan_password_ter_hash(): void
    {
        $this->seed(DatabaseSeeder::class);

        $syifa = User::where('username', 'adminsyifa')->first();
        $zahran = User::where('username', 'adminzahran')->first();

        $this->assertNotNull($syifa);
        $this->assertNotNull($zahran);
        $this->assertSame('Teh Syifa', $syifa->name);
        $this->assertSame('Zahran', $zahran->name);
        // Password tersimpan ter-hash, bukan teks asli, dan bukan
        // tebakan sama-dengan-username.
        $this->assertNotSame(self::PASSWORD_SYIFA, $syifa->password);
        $this->assertNotSame(self::PASSWORD_ZAHRAN, $zahran->password);
        $this->assertTrue(Hash::check(self::PASSWORD_SYIFA, $syifa->password));
        $this->assertTrue(Hash::check(self::PASSWORD_ZAHRAN, $zahran->password));
        $this->assertFalse(Hash::check('adminsyifa', $syifa->password));
        $this->assertFalse(Hash::check('adminzahran', $zahran->password));
    }

    public function test_seeder_tanpa_env_password_gagal_jelas_dan_tidak_membuat_akun(): void
    {
        $this->pasangEnvPassword(null, null);

        try {
            (new DatabaseSeeder)->run();
            $this->fail('Seeder tanpa env password harus berhenti dengan error.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('ADMIN_SYIFA_PASSWORD', $e->getMessage());
            $this->assertStringContainsString('ADMIN_ZAHRAN_PASSWORD', $e->getMessage());
        }
        $this->assertSame(0, User::count());
    }

    public function test_seeder_menolak_password_sama_dengan_username(): void
    {
        $this->pasangEnvPassword('adminsyifa', self::PASSWORD_ZAHRAN);

        $this->expectException(RuntimeException::class);
        try {
            (new DatabaseSeeder)->run();
        } finally {
            // Tidak ada akun setengah jadi.
            $this->assertSame(0, User::count());
        }
    }

    public function test_seeder_akun_existing_tanpa_env_password_tidak_menimpa_password(): void
    {
        $this->seed(DatabaseSeeder::class);
        $hashSyifa = User::where('username', 'adminsyifa')->value('password');
        $hashZahran = User::where('username', 'adminzahran')->value('password');

        // Seed ulang (mis. di server live) tanpa env password:
        // akun existing cukup, password tidak berubah.
        $this->pasangEnvPassword(null, null);
        (new DatabaseSeeder)->run();

        $this->assertSame(2, User::count());
        $this->assertSame($hashSyifa, User::where('username', 'adminsyifa')->value('password'));
        $this->assertSame($hashZahran, User::where('username', 'adminzahran')->value('password'));
    }

    public function test_kedua_admin_bisa_login_web_dengan_username(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->post('/login', [
            'username' => 'adminsyifa',
            'password' => self::PASSWORD_SYIFA,
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs(User::where('username', 'adminsyifa')->first());

        $this->post('/logout');

        $this->post('/login', [
            'username' => 'adminzahran',
            'password' => self::PASSWORD_ZAHRAN,
        ])->assertRedirect(route('marketing.index'));
        $this->assertAuthenticatedAs(User::where('username', 'adminzahran')->first());
    }

    public function test_kedua_admin_bisa_login_api_dengan_username_dan_password_salah_ditolak(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach (['adminsyifa' => self::PASSWORD_SYIFA, 'adminzahran' => self::PASSWORD_ZAHRAN] as $username => $password) {
            $this->postJson('/api/login', [
                'username' => $username,
                'password' => $password,
            ])->assertOk()
                ->assertJsonPath('user.username', $username)
                ->assertJsonStructure(['token', 'user' => ['id', 'name', 'username', 'email', 'role']]);
        }

        $this->postJson('/api/login', [
            'username' => 'adminsyifa',
            'password' => 'password-salah',
        ])->assertUnauthorized();

        $this->post('/login', [
            'username' => 'adminzahran',
            'password' => 'password-salah',
        ])->assertSessionHasErrors('username');
        $this->assertGuest();
    }
}
