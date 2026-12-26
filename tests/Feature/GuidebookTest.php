<?php
namespace Tests\Feature;
use App\Models\Guidebook;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class GuidebookTest extends TestCase
{
    use RefreshDatabase;
    private function operasional(): User
    {
        return User::create(['name' => 'Admin', 'username' => 'adminuji', 'email' => 'a@example.test', 'password' => bcrypt('rahasia-uji'), 'role' => 'operasional']);
    }
    public function test_operasional_bisa_buat_ubah_dan_unduh_buku_panduan(): void
    {
        $user = $this->operasional();
        $this->actingAs($user)->post('/buku-panduan', [
            'title' => 'Panduan Uji',
            'content' => ['cover_title' => 'ROMBONGAN UJI', 'destination' => 'PANGALENGAN', 'participants' => "Peserta Satu\nPeserta Dua", 'hotel_name' => 'Hotel Uji', 'rooms' => "101 | Peserta Satu, Peserta Dua", 'prayer' => 'DOA DIUBAH', 'about' => 'ABOUT DIUBAH'],
        ])->assertRedirect();
        $g = Guidebook::first();
        $this->assertNotNull($g);
        $this->assertArrayNotHasKey('prayer', $g->content);
        $this->assertArrayNotHasKey('about', $g->content);
        $this->actingAs($user)->get('/buku-panduan')->assertOk()->assertSee('Buku Panduan');
        $this->actingAs($user)->get("/buku-panduan/{$g->id}/edit")->assertOk()->assertSee('ROMBONGAN UJI');
        $this->actingAs($user)->get("/buku-panduan/{$g->id}/cetak")->assertOk()->assertSee('DENAH DUDUK')->assertSee('guidebook-fixed/doa1.jpg', false)->assertSee('DENAH KAMAR')->assertSee('Hotel Uji')->assertSee('guidebook-fixed/logo-barokah.png', false);
        $this->actingAs($user)->get("/buku-panduan/{$g->id}/docx")->assertOk();
    }
    public function test_tamu_ditolak(): void
    {
        $this->get('/buku-panduan')->assertRedirect('/login');
    }
}
