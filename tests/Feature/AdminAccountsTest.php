<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Dua akun admin Barokah Manifest: adminsyifa (Teh Syifa) dan
 * adminzahran (Zahran). Login memakai username, bukan email.
 */
class AdminAccountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_membuat_dua_akun_admin_dengan_password_ter_hash(): void
    {
        $this->seed(DatabaseSeeder::class);

        $syifa = User::where('username', 'adminsyifa')->first();
        $zahran = User::where('username', 'adminzahran')->first();

        $this->assertNotNull($syifa);
        $this->assertNotNull($zahran);
        $this->assertSame('Teh Syifa', $syifa->name);
        $this->assertSame('Zahran', $zahran->name);
        // Password tersimpan ter-hash, bukan teks asli.
        $this->assertNotSame('adminsyifa', $syifa->password);
        $this->assertNotSame('adminzahran', $zahran->password);
        $this->assertTrue(Hash::check('adminsyifa', $syifa->password));
        $this->assertTrue(Hash::check('adminzahran', $zahran->password));
    }

    public function test_kedua_admin_bisa_login_web_dengan_username(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->post('/login', [
            'username' => 'adminsyifa',
            'password' => 'adminsyifa',
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs(User::where('username', 'adminsyifa')->first());

        $this->post('/logout');

        $this->post('/login', [
            'username' => 'adminzahran',
            'password' => 'adminzahran',
        ])->assertRedirect(route('marketing.index'));
        $this->assertAuthenticatedAs(User::where('username', 'adminzahran')->first());
    }

    public function test_kedua_admin_bisa_login_api_dengan_username_dan_password_salah_ditolak(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach (['adminsyifa', 'adminzahran'] as $username) {
            $this->postJson('/api/login', [
                'username' => $username,
                'password' => $username,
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
