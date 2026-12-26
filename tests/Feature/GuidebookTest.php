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
    public function test_crew_dinamis_empat_orang_dan_batas_enam(): void
    {
        $user = $this->operasional();
        $crew = collect(range(1, 4))->map(fn ($i) => ['name' => "Crew {$i}", 'phone' => "0812-000{$i}", 'role' => $i === 1 ? 'TOUR GUIDE' : 'DOKUMENTASI'])->all();
        $this->actingAs($user)->post('/buku-panduan', ['title' => 'Panduan Crew', 'crew_members' => $crew])->assertRedirect();
        $g = Guidebook::first();
        $this->assertCount(4, $g->crewRows());
        $this->assertSame('Crew 4', $g->crewRows()[3][0]);
        $this->actingAs($user)->get("/buku-panduan/{$g->id}/edit")->assertOk()->assertSee('Tambah Crew')->assertSee('Crew 4');
        $this->actingAs($user)->get("/buku-panduan/{$g->id}/cetak")->assertOk()->assertSee('gb-crew-count-4', false);
        $tujuh = collect(range(1, 7))->map(fn ($i) => ['name' => "Crew {$i}"])->all();
        $this->actingAs($user)->post('/buku-panduan', ['title' => 'Terlalu Banyak', 'crew_members' => $tujuh])->assertSessionHasErrors('crew_members');
    }
    public function test_editor_kursi_per_nomor_dan_foto_hotel(): void
    {
        $user = $this->operasional();
        $this->actingAs($user)->post('/buku-panduan', [
            'title' => 'Panduan Kursi',
            'content' => ['total_seats' => '4', 'hotel_name' => 'Hotel Kursi', 'rooms' => '101 | Peserta Tiga'],
            'seat_names' => ['Peserta Satu', '', 'Peserta Tiga', ''],
        ])->assertRedirect();
        $g = Guidebook::first();
        $this->assertSame(['Peserta Satu', '', 'Peserta Tiga'], $g->participantNames());
        $this->actingAs($user)->get("/buku-panduan/{$g->id}/edit")->assertOk()->assertSee('Nama Peserta per Kursi')->assertSee('Foto Hotel');
        $this->actingAs($user)->get("/buku-panduan/{$g->id}/cetak")->assertOk()->assertSee('gb-hotel-photo', false)->assertSee('Hotel Kursi');
        $this->actingAs($user)->get("/buku-panduan/{$g->id}/docx")->assertOk();
    }
    public function test_tamu_ditolak(): void
    {
        $this->get('/buku-panduan')->assertRedirect('/login');
    }
}
