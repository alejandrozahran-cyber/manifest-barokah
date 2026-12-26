<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ThemeRedesignTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_punya_toggle_mode_gelap_dan_logo_barokah(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('data-theme-toggle', false)
            ->assertSee('manifest-theme-v2', false)
            ->assertSee('logo-barokah.png', false)
            ->assertSee('Log in')
            ->assertSee('eagle-login.svg', false)
            ->assertSee('eagle-eye--left', false)
            ->assertSee('eagle-eye--right', false)
            ->assertSee('Mata Eagle LIVE', false)
            ->assertSee('berkedip', false)
            ->assertSee('lirikKetik', false)
            ->assertSee('login-sea', false)
            ->assertSee('LOGIN EAGLE v9', false)
            ->assertSee('LOGIN EAGLE v10', false)
            ->assertSee('eagle-camera-flash', false)
            ->assertSee('jepretKamera', false)
            ->assertSee('bunyiKamera', false)
            ->assertSee('userSudahInteraksi', false);
    }

    public function test_halaman_app_punya_toggle_mode_gelap_tersimpan(): void
    {
        $user = User::create(['name' => 'Syifa', 'username' => 'syifa',
            'email' => 'syifa@example.test', 'password' => bcrypt('rahasia-uji'), 'role' => 'operasional']);

        $this->actingAs($user)->get('/')->assertOk()
            ->assertSee('data-theme-toggle', false)
            ->assertSee('html[data-theme="dark"]', false)
            ->assertSee('Dashboard')
            ->assertSee('app-shell', false)
            ->assertSee('tailwind-utilities.css', false)
            ->assertSee('header-search', false)
            ->assertSee('dock-primary', false)
            ->assertSee('dock-secondary', false)
            ->assertSee('dock-more-links', false)
            ->assertSee('PREMIUM v7', false)
            ->assertSee('seat-progress', false)
            ->assertSee('prefers-reduced-motion', false)
            ->assertSee('Tombol Keluar sidebar', false);

        $this->actingAs($user)->get('/daftar-trip')->assertOk()
            ->assertSee('Daftar Trip')
            ->assertSee('react-trip-dashboard', false)
            ->assertSee('react-manifest.js', false);
    }
}
