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
            ->assertSee('Selamat datang')
            ->assertSee('eagle-login.svg', false)
            ->assertSee('eagle-eye--left', false)
            ->assertSee('eagle-eye--right', false)
            ->assertSee('Mata Eagle LIVE', false)
            ->assertSee('berkedip', false)
            ->assertSee('lirikKetik', false)
            ->assertSee('login-sea', false)
            ->assertSee('LOGIN EAGLE v9', false)
            ->assertDontSee('eagle-camera-flash', false)
            ->assertDontSee('jepretKamera', false)
            ->assertDontSee('bunyiKamera', false)
            ->assertDontSee('userSudahInteraksi', false)
            ->assertDontSee('login-camera-flash', false)
            ->assertSee('id="login-password-toggle"', false)
            ->assertSee('autocomplete="current-password"', false);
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
            ->assertSee('manifest-theme-v2', false)
            ->assertSee('seat-progress', false)
            ->assertSee('prefers-reduced-motion', false)
            ->assertSee('class="logout" type="submit"', false)->assertSee(route('logout'), false)
            // Batch2: sidebar desktop semua menu, panel Lainnya
            // scroll, label dashboard total (bukan "hari ini").
            ->assertSee('id="nav-lainnya"', false)
            ->assertSee('aria-label="Menu lainnya"', false)
            ->assertSee('theme-animating', false)
            ->assertSee('dock-more-links', false)
            ->assertSee('viewport-fit=cover', false)
            ->assertSee('startViewTransition', false)
            ->assertSee('theme-animating', false)
            ->assertSee('sidebar-extra', false)
            ->assertSee('nav-toggle-lainnya', false)
            ->assertSee('Ringkasan Admin keseluruhan')
            ->assertDontSee('Ringkasan Admin hari ini')
            ->assertDontSee('Ringkasan operasional')
            ->assertSee('Belum ada keberangkatan terdekat');

        // Island React CDN dihapus (CSP script-src 'self'):
        // daftar trip murni Blade, tanpa script pihak ketiga.
        $this->actingAs($user)->get('/daftar-trip')->assertOk()
            ->assertSee('Daftar Trip')
            ->assertSee('trip-dashboard', false)
            ->assertDontSee('cdn.jsdelivr.net', false)
            ->assertDontSee('react-manifest.js', false)
            ->assertDontSee('react-trip', false);

        // Form Buku Panduan responsif, tanpa kolom 300px yang overflow.
        $this->actingAs($user)->get(route('guidebooks.create'))->assertOk()
            ->assertSee('gb-layout', false)
            ->assertSee('gb-seat-editor', false)
            ->assertDontSee('minmax(300px', false);

        // Panel Elena: tanpa titik online palsu & nama env var,
        // chat diumumkan ke screen reader.
        $this->actingAs($user)->get(route('packages.index'))->assertOk()
            ->assertSee('aria-live="polite"', false)
            ->assertDontSee('elena-online', false)
            ->assertDontSee('GEMINI_API_KEYS', false)
            ->assertDontSee('GROQ_API_KEYS', false)
            ->assertDontSee('OPENROUTER_API_KEYS', false);

        // Shell invoice mandiri: bar brand + cari + toggle tema.
        $this->actingAs($user)->get(route('invoices.advance.create'))->assertOk()
            ->assertSee('invoice-standalone', false)
            ->assertSee('invoice-shell-bar', false)
            ->assertSee('data-theme-toggle', false)
            ->assertSee(route('search.index'), false);
    }
}
