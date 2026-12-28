<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\MenuCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Menu utama per user: diatur di Settings, dibatasi role. */
class MenuPreferencesTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_operasional_dashboard_trip_pantau_paket(): void
    {
        $user = User::factory()->operasional()->create();

        // Teh Syifa (operasional) sama-sama memantau lokasi tour
        // leader seperti Pak Rizal (owner), jadi Pantau masuk
        // dock utama; Buku Panduan ada di panel Lainnya.
        $this->assertSame(
            ['dashboard', 'trips', 'pantau', 'packages'],
            MenuCatalog::mainKeysFor($user)
        );
        $this->assertContains('guidebooks', MenuCatalog::moreKeysFor($user));
        $owner = User::factory()->owner()->create();
        $this->assertSame('pantau', MenuCatalog::mainKeysFor($owner)[0]);
        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('more-grid', false)
            ->assertSee('Keuangan')
            ->assertSee('Settings');
    }

    public function test_ikon_panel_lainnya_tidak_terjepit_padding(): void
    {
        // Regresi 28 Des 2026: aturan lama nav a svg (padding 10px)
        // menimpa svg 20px di .nav-icon panel Lainnya; dengan
        // box-sizing:border-box gambar ikon habis, tersisa
        // lingkaran kosong. Aturan final wajib menetralkannya.
        $user = User::factory()->operasional()->create();

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('body.app-shell nav.mainnav .nav-icon svg{width:21px;height:21px;', false)
            ->assertSee('padding:0;background:none;border:0;box-shadow:none;', false)
            ->assertSee('body.app-shell nav.mainnav .more-item .nav-icon{width:46px;height:46px;', false)
            // Panel Catat pembayaran / edit peserta kontras tinggi.
            ->assertSee('details.participant-actions:not([open]){display:none}', false)
            ->assertSee('details.participant-actions>summary{display:flex;', false)
            ->assertSee('html[data-theme="dark"] details.participant-actions>summary,', false);
    }

    public function test_user_menyimpan_menu_utama_pilihannya(): void
    {
        $user = User::factory()->operasional()->create();

        $this->actingAs($user)
            ->post(route('settings.menu.update'), ['menu' => ['keuangan', 'dashboard', 'invoice']])
            ->assertRedirect()
            ->assertSessionHas('success');

        // Urutan tampil mengikuti katalog.
        $this->assertSame(
            ['dashboard', 'keuangan', 'invoice'],
            MenuCatalog::mainKeysFor($user->fresh())
        );
        $this->assertContains('trips', MenuCatalog::moreKeysFor($user->fresh()));
    }

    public function test_menu_role_lain_dan_lebih_dari_empat_ditolak(): void
    {
        $operasional = User::factory()->operasional()->create();
        $this->actingAs($operasional)
            ->post(route('settings.menu.update'), ['menu' => ['marketing']])
            ->assertSessionHasErrors('menu.0');

        $this->actingAs($operasional)
            ->post(route('settings.menu.update'), [
                'menu' => ['dashboard', 'trips', 'guidebooks', 'packages', 'keuangan'],
            ])
            ->assertSessionHasErrors('menu');

        $marketing = User::factory()->marketing()->create();
        $this->actingAs($marketing)
            ->post(route('settings.menu.update'), ['menu' => ['trips']])
            ->assertSessionHasErrors('menu.0');
    }

    public function test_reset_menu_kembali_ke_bawaan_dan_tamu_ditolak(): void
    {
        $user = User::factory()->operasional()->create([
            'menu_preferences' => ['keuangan'],
        ]);
        $this->assertSame(['keuangan'], MenuCatalog::mainKeysFor($user));

        $this->actingAs($user)
            ->post(route('settings.menu.reset'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNull($user->fresh()->menu_preferences);
        $this->assertSame(
            MenuCatalog::defaultsFor($user),
            MenuCatalog::mainKeysFor($user->fresh())
        );

        auth()->logout();
        $this->post(route('settings.menu.update'), ['menu' => ['dashboard']])
            ->assertRedirect(route('login'));
    }

    public function test_preferensi_rusak_tidak_bocorkan_menu_role_lain(): void
    {
        $user = User::factory()->marketing()->create([
            'menu_preferences' => ['trips', 'keuangan', 'ngawur'],
        ]);

        // Semua key tidak diizinkan marketing -> jatuh ke bawaan.
        $this->assertSame(
            ['marketing', 'ideas', 'strategy', 'report'],
            MenuCatalog::mainKeysFor($user)
        );
    }
}
