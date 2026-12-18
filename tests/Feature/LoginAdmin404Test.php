<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regresi: tombol "Login Admin" di halaman 404 (guest) harus menuju
 * halaman login yang benar — GET /login bernama 'login' — dengan URL
 * relatif host yang sama, bukan URL absolut yang bisa salah host
 * (APP_URL/proxy) lalu 404 lagi. Tidak ada route /admin/login.
 */
class LoginAdmin404Test extends TestCase
{
    use RefreshDatabase;

    public function test_tombol_login_admin_di_404_guest_menuju_login_relatif(): void
    {
        $this->get('/halaman-yang-tidak-ada')
            ->assertNotFound()
            ->assertSee('Login Admin')
            ->assertSee('href="/login"', false)
            ->assertDontSee('/admin/login', false);

        // Tujuan tombol itu sendiri hidup dan menampilkan form login
        // yang POST ke /login host yang sama.
        $this->get('/login')
            ->assertOk()
            ->assertSee('Masuk sebagai Admin')
            ->assertSee('action="/login"', false);
    }

    public function test_guest_dari_halaman_terproteksi_diarahkan_ke_login(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/marketing')->assertRedirect('/login');
    }

    public function test_404_saat_sudah_login_tidak_menampilkan_tombol_login_admin(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->get('/halaman-yang-tidak-ada')
            ->assertNotFound()
            ->assertSee('Ke Daftar Trip')
            ->assertDontSee('Login Admin');

        // Sudah login membuka /login: diarahkan ke daftar trip, bukan 404.
        $this->actingAs($admin)->get('/login')->assertRedirect('/');
    }
}
