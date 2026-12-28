<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/**
 * Lupa sandi: tautan reset lewat email, anti-enumerasi, token
 * sekali pakai, sesi/token API dicabut setelah reset.
 */
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_lupa_sandi_dan_tautan_di_login(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('Lupa sandi?');
        $this->get(route('password.request'))->assertOk()
            ->assertSee('Lupa Sandi');
    }

    public function test_minta_reset_anti_enumerasi_dan_hanya_email_asli(): void
    {
        $leader = User::factory()->tourLeader()->create([
            'name' => 'Asep', 'username' => 'asep',
            'email' => 'asep@example.com',
        ]);
        $internal = User::factory()->tourLeader()->create([
            'name' => 'Risman', 'username' => 'risman',
            'email' => 'risman@barokah.local',
        ]);

        $pesan = 'Kalau email itu terdaftar';
        $this->post(route('password.email'), ['email' => 'asep@example.com'])
            ->assertRedirect()->assertSessionHas('success', fn ($m) => str_contains($m, $pesan));
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'asep@example.com']);

        // Email tidak terdaftar: jawaban sama persis, tanpa token.
        $this->post(route('password.email'), ['email' => 'tidakada@example.com'])
            ->assertRedirect()->assertSessionHas('success', fn ($m) => str_contains($m, $pesan));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'tidakada@example.com']);

        // Email internal @barokah.local tidak pernah dikirimi.
        $this->post(route('password.email'), ['email' => 'risman@barokah.local'])
            ->assertRedirect()->assertSessionHas('success', fn ($m) => str_contains($m, $pesan));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'risman@barokah.local']);
        $this->assertNotNull($leader->fresh());
        $this->assertNotNull($internal->fresh());
    }

    public function test_reset_sandi_sekali_pakai_dan_mencabut_token_api(): void
    {
        $leader = User::factory()->tourLeader()->create([
            'name' => 'Syahrul', 'username' => 'syahrul',
            'email' => 'syahrul@example.com',
            'password' => Hash::make('sandi-lama-123'),
        ]);
        $leader->apiTokens()->create([
            'name' => 'HP', 'token_hash' => hash('sha256', 'token-uji'),
        ]);
        $token = Password::createToken($leader);

        $this->get(route('password.reset', ['token' => $token, 'email' => $leader->email]))
            ->assertOk()->assertSee('Reset Sandi');

        $this->post(route('password.reset.store'), [
            'token' => $token, 'email' => $leader->email,
            'password' => 'sandi-baru-456',
            'password_confirmation' => 'sandi-baru-456',
        ])->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('sandi-baru-456', $leader->fresh()->password));
        $this->assertSame(0, $leader->apiTokens()->count());

        // Token yang sama tidak bisa dipakai kedua kali.
        $this->post(route('password.reset.store'), [
            'token' => $token, 'email' => $leader->email,
            'password' => 'sandi-lain-789',
            'password_confirmation' => 'sandi-lain-789',
        ])->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('sandi-baru-456', $leader->fresh()->password));
    }

    public function test_tour_leader_bisa_atur_profil_sendiri(): void
    {
        $leader = User::factory()->tourLeader()->create([
            'name' => 'Asep', 'username' => 'asep',
            'email' => 'asep@example.com',
        ]);
        $this->actingAs($leader)->get(route('tour-leader.profile'))
            ->assertOk()->assertSee('Profil Saya');
    }
}
