<?php
namespace Tests\Feature;
use App\Models\Guidebook;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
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
        $this->actingAs($user)->get("/buku-panduan/{$g->id}/cetak")->assertOk()->assertSee('DENAH DUDUK')->assertSee('guidebook-fixed/doa1.jpg', false)->assertSee('DENAH KAMAR')->assertSee('Hotel Uji')->assertSee('css/guidebook-bg.css', false);
        $this->actingAs($user)->get("/buku-panduan/{$g->id}/docx")->assertOk();
    }

    public function test_tampilan_persis_pdf_contoh(): void
    {
        // Latar cover/halaman putih asli PDF tertanam di CSS (logo
        // ASITA/Wonderful Indonesia + bingkai hexagon ikut), teks PT
        // tidak dobel, font Tahoma seperti PDF, baris kursi belakang
        // 5 menyatu. Regresi: sebelumnya cover tanpa logo ASITA,
        // subjudul ketutup foto, logo PT dobel, halaman crew meluber.
        $css = file_get_contents(public_path('css/guidebook-bg.css'));
        $this->assertStringContainsString('.gb-cover{background-image:url("data:image/jpeg;base64,', $css);
        $this->assertStringContainsString('.gb-white{background-image:url("data:image/jpeg;base64,', $css);
        $user = $this->operasional();
        $g = Guidebook::create(['title' => 'Panduan Persis', 'content' => Guidebook::defaultContent()]);
        $html = $this->actingAs($user)->get("/buku-panduan/{$g->id}/cetak")->assertOk()->getContent();
        $this->assertStringContainsString('font-family:Tahoma', $html);
        $this->assertStringNotContainsString('gb-pt', $html);
        $this->assertStringContainsString('cfg.back', $html);
        $this->assertStringContainsString('gb-hex1{left:49.9%;top:23.7%', $html);
        $this->assertStringContainsString('gb-hex1', $html);
    }
    public function test_nomor_kursi_bisa_disesuaikan_per_bus(): void
    {
        $user = $this->operasional();
        // Bus penomoran mulai 5, konfigurasi 2-3, belakang 6.
        $this->actingAs($user)->post('/buku-panduan', [
            'title' => 'Panduan Kursi Custom',
            'content' => ['total_seats' => '40', 'seat_start' => '5',
                'seats_left' => '2', 'seats_right' => '3', 'back_row_seats' => '6'],
            'seat_names' => ['Peserta Awal'],
        ])->assertRedirect();
        $g = Guidebook::first();
        $this->assertSame(['start' => 5, 'left' => 2, 'right' => 3, 'back' => 6], $g->seatConfig());
        $this->assertSame(5, $g->seatNumber(1));
        $this->assertSame(44, $g->seatNumber(40));
        $html = $this->actingAs($user)->get("/buku-panduan/{$g->id}/cetak")->assertOk()->getContent();
        $this->assertStringContainsString('"start":5', $html);
        $this->actingAs($user)->get("/buku-panduan/{$g->id}/edit")->assertOk()
            ->assertSee('Nomor Kursi Awal')->assertSee('Kursi Baris Belakang');
        $xml = $this->docxXml($user, $g);
        $this->assertStringContainsString('>44<', $xml);
        // Kiri+kanan 0 ditolak, nilai di luar batas ditolak.
        $this->actingAs($user)->post('/buku-panduan', [
            'title' => 'Kursi Nol',
            'content' => ['seats_left' => '0', 'seats_right' => '0'],
        ])->assertSessionHasErrors('content.seats_left');
        $this->actingAs($user)->post('/buku-panduan', [
            'title' => 'Kursi Mustahil',
            'content' => ['seat_start' => '100'],
        ])->assertSessionHasErrors('content.seat_start');
        // Data lama tanpa pengaturan tetap bawaan PDF 1 / 2-2 / 5.
        $lama = new Guidebook(['content' => ['total_seats' => '51']]);
        $this->assertSame(['start' => 1, 'left' => 2, 'right' => 2, 'back' => 5], $lama->seatConfig());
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
    /** PNG 1x1 valid sebagai upload uji. */
    private function pngUpload(string $name = 'foto.png'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'gbpng');
        File::put($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8Xw8AAwMCAO+ip1sAAAAASUVORK5CYII='));
        return new UploadedFile($path, $name, 'image/png', null, true);
    }
    private function writeGuidebookPhoto(string $name): string
    {
        File::ensureDirectoryExists(public_path('images/guidebooks'));
        File::put(public_path('images/guidebooks/'.$name),
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8Xw8AAwMCAO+ip1sAAAAASUVORK5CYII='));
        return 'images/guidebooks/'.$name;
    }
    public function test_foto_diganti_dihapus_manual_dan_ikut_hilang_saat_buku_dihapus(): void
    {
        $user = $this->operasional();
        $hotelLama = $this->writeGuidebookPhoto('uji-hotel-lama.png');
        $crewLama = $this->writeGuidebookPhoto('uji-crew-lama.png');
        $g = Guidebook::create(['title' => 'Panduan Foto', 'content' => array_merge(
            Guidebook::defaultContent(),
            ['hotel_photo' => $hotelLama, 'crew_photos' => [$crewLama]])]);
        try {
            // Form menawarkan hapus foto manual.
            $this->actingAs($user)->get("/buku-panduan/{$g->id}/edit")->assertOk()
                ->assertSee('remove_photos[hotel_photo]', false)
                ->assertSee('crew_photo_remove[0]', false)
                ->assertSee('Hapus foto ini');
            // Ganti foto hotel: file lama yatim harus terhapus.
            $this->actingAs($user)->call('PUT', "/buku-panduan/{$g->id}", [
                'title' => 'Panduan Foto',
                'crew_members' => [['name' => 'Crew Satu']],
                'crew_photo_refs' => [0],
            ], [], ['hotel_photo' => $this->pngUpload('hotel-baru.png')])->assertRedirect();
            $g->refresh();
            $this->assertNotSame($hotelLama, $g->content['hotel_photo']);
            $this->assertFileDoesNotExist(public_path($hotelLama));
            $hotelBaru = $g->content['hotel_photo'];
            $this->assertFileExists(public_path($hotelBaru));
            // Hapus manual foto hotel + crew: content kosong, file hilang,
            // halaman kamar tidak lagi dipaksa tampil oleh foto.
            $this->actingAs($user)->put("/buku-panduan/{$g->id}", [
                'title' => 'Panduan Foto',
                'content' => ['hotel_name' => '', 'rooms' => ''],
                'remove_photos' => ['hotel_photo' => '1'],
                'crew_members' => [['name' => 'Crew Satu']],
                'crew_photo_refs' => [0],
                'crew_photo_remove' => ['1'],
            ])->assertRedirect();
            $g->refresh();
            $this->assertSame('', $g->content['hotel_photo']);
            $this->assertSame('', $g->content['crew_photos'][0]);
            $this->assertFileDoesNotExist(public_path($hotelBaru));
            $this->assertFileDoesNotExist(public_path($crewLama));
            // Hapus buku panduan: foto yang tersisa ikut terhapus.
            $cover = $this->writeGuidebookPhoto('uji-cover-hapus.png');
            $g->update(['content' => array_merge($g->content, ['cover_photo_1' => $cover])]);
            $this->actingAs($user)->delete("/buku-panduan/{$g->id}")->assertRedirect();
            $this->assertFileDoesNotExist(public_path($cover));
        } finally {
            foreach ([$hotelLama, $crewLama] as $p) @unlink(public_path($p));
            if (isset($hotelBaru)) @unlink(public_path($hotelBaru));
            if (isset($cover)) @unlink(public_path($cover));
        }
    }
    public function test_foto_guidebook_di_gitignore(): void
    {
        $this->assertStringContainsString('/public/images/guidebooks/*',
            File::get(base_path('.gitignore')));
        $this->assertFileExists(public_path('images/guidebooks/.gitignore'));
        $this->assertFileExists(public_path('images/guidebooks/.htaccess'));
    }
    public function test_submit_dobel_tidak_membuat_buku_panduan_duplikat(): void
    {
        $user = $this->operasional();
        $payload = ['title' => 'Panduan Dobel', '_idem' => 'token-uji-dobel-1',
            'crew_members' => [['name' => 'Crew Satu']]];
        $this->actingAs($user)->post('/buku-panduan', $payload)->assertRedirect();
        $this->actingAs($user)->post('/buku-panduan', $payload)->assertRedirect();
        $this->assertSame(1, Guidebook::where('title', 'Panduan Dobel')->count());
        // Form membawa token + pengunci tombol submit.
        $this->actingAs($user)->get('/buku-panduan/buat')->assertOk()
            ->assertSee('name="_idem"', false)->assertSee('gb-submit', false);
    }
    public function test_error_validasi_mempertahankan_isian_kursi_dan_crew(): void
    {
        $user = $this->operasional();
        $crew = collect(range(1, 7))->map(fn ($i) => ['name' => "Crew Isian {$i}"])->all();
        $this->actingAs($user)->from('/buku-panduan/buat')->post('/buku-panduan', [
            'title' => 'Panduan Isian',
            'content' => ['total_seats' => '4'],
            'seat_names' => ['Kursi Isian Satu', '', 'Kursi Isian Tiga'],
            'crew_members' => $crew,
        ])->assertSessionHasErrors('crew_members');
        // Form berikutnya menampilkan isian terakhir, bukan versi kosong/tersimpan.
        $this->actingAs($user)->get('/buku-panduan/buat')->assertOk()
            ->assertSee('Kursi Isian Satu')->assertSee('Kursi Isian Tiga')
            ->assertSee('Crew Isian 7')->assertSee('Panduan Isian');
    }
    private function docxXml(User $user, Guidebook $g): string
    {
        $response = $this->actingAs($user)->get("/buku-panduan/{$g->id}/docx")->assertOk();
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        $this->assertIsString($xml);
        return $xml;
    }
    public function test_docx_halaman_hotel_tampil_tanpa_denah_kamar_dan_foto_tidak_gepeng(): void
    {
        $user = $this->operasional();
        // PNG lebar 1000x250 (header IHDR cukup untuk getimagesize).
        File::ensureDirectoryExists(public_path('images/guidebooks'));
        $wide = public_path('images/guidebooks/uji-hotel-lebar.png');
        $ihdr = pack('NNCCCCC', 1000, 250, 8, 2, 0, 0, 0);
        File::put($wide, "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.$ihdr.pack('N', crc32('IHDR'.$ihdr)));
        $g = Guidebook::create(['title' => 'Panduan Hotel', 'content' => array_merge(
            Guidebook::defaultContent(),
            ['hotel_name' => 'Hotel Tanpa Kamar', 'rooms' => '',
             'hotel_photo' => 'images/guidebooks/uji-hotel-lebar.png',
             'crew' => "Crew A | 081 | GUIDE\nCrew B | 082 | DOKUMENTASI\nCrew C | 083 | CREW\nCrew D | 084 | CREW"])]);
        try {
            $xml = $this->docxXml($user, $g);
            $this->assertStringContainsString('DENAH KAMAR', $xml);
            $this->assertStringContainsString('Hotel Tanpa Kamar', $xml);
            // Ada gambar dengan rasio aspek lebar terjaga (~4:1), bukan gepeng tetap.
            preg_match_all('/<wp:extent cx="(\d+)" cy="(\d+)"/', $xml, $m, PREG_SET_ORDER);
            $this->assertNotEmpty($m);
            // Foto hotel 1000x250 di kotak maks 5486400x2743200 harus
            // jadi 5486400x1371600 (rasio 4:1), bukan gepeng 2:1.
            $wideFound = collect($m)->contains(fn ($e) => (int) $e[1] === 5486400 && (int) $e[2] === 1371600);
            $this->assertTrue($wideFound, 'foto lebar mempertahankan rasio aspek di DOCX');
            // Crew sebagai grid tabel: itinerary + denah duduk + grid crew.
            $this->assertGreaterThanOrEqual(3, substr_count($xml, '<w:tbl>'));
            foreach (['Crew A', 'Crew B', 'Crew C', 'Crew D'] as $name) {
                $this->assertStringContainsString($name, $xml);
            }
        } finally {
            @unlink($wide);
        }
    }
    public function test_preview_isi_panjang_tumbuh_tidak_dipotong(): void
    {
        $user = $this->operasional();
        $names = collect(range(1, 80))->map(fn ($i) => "Peserta Nomor {$i}")->implode("\n");
        $itinerary = collect(range(1, 30))->map(fn ($i) => "0{$i}.00 | Agenda Panjang {$i} | Keterangan agenda yang cukup panjang {$i}")->implode("\n");
        $g = Guidebook::create(['title' => 'Panduan Panjang', 'content' => array_merge(
            Guidebook::defaultContent(),
            ['total_seats' => '80', 'participants' => $names, 'itinerary' => $itinerary])]);
        $this->actingAs($user)->get("/buku-panduan/{$g->id}/cetak")->assertOk()
            ->assertSee('min-height:141.42cqw', false)
            ->assertSee('overflow:visible', false)
            ->assertSee('Peserta Nomor 80')
            ->assertSee('Agenda Panjang 30');
    }
    public function test_total_kursi_divalidasi_1_sampai_80_tanpa_seat_names(): void
    {
        $user = $this->operasional();
        // Tanpa seat_names pun nilai mustahil tidak boleh tersimpan
        // (sebelumnya 9999 lolos lalu preview/DOCX merender ribuan kursi).
        foreach (['9999', '81', '0', '-1', 'abc', '4.5'] as $total) {
            $this->actingAs($user)->post('/buku-panduan', [
                'title' => 'Panduan Kursi Mustahil',
                'content' => ['total_seats' => $total],
            ])->assertSessionHasErrors('content.total_seats');
        }
        $this->assertSame(0, Guidebook::count());
        // Batas atas yang sah tersimpan apa adanya.
        $this->actingAs($user)->post('/buku-panduan', [
            'title' => 'Panduan Kursi Delapan Puluh',
            'content' => ['total_seats' => '80'],
        ])->assertRedirect();
        $g = Guidebook::first();
        $this->assertSame('80', $g->content['total_seats']);
        $this->assertSame(80, $g->totalSeats());
        // Update mustahil ditolak dan data lama tidak berubah.
        $this->actingAs($user)->put("/buku-panduan/{$g->id}", [
            'title' => 'Panduan Kursi Delapan Puluh',
            'content' => ['total_seats' => '9999'],
        ])->assertSessionHasErrors('content.total_seats');
        $this->assertSame('80', $g->refresh()->content['total_seats']);
        // Kosong kembali ke bawaan 51, bukan tersimpan kosong.
        $this->actingAs($user)->post('/buku-panduan', [
            'title' => 'Panduan Kursi Kosong',
            'content' => ['total_seats' => ''],
        ])->assertRedirect();
        $this->assertSame('51', Guidebook::latest('id')->first()->content['total_seats']);
        // Form konsisten: input angka berbatas 1–80.
        $this->actingAs($user)->get('/buku-panduan/buat')->assertOk()
            ->assertSee('type="number"', false)
            ->assertSee('min="1"', false)
            ->assertSee('max="80"', false);
    }
    public function test_total_kursi_lama_di_luar_batas_dijepit_di_preview_dan_docx(): void
    {
        $user = $this->operasional();
        $this->assertSame(1, (new Guidebook(['content' => ['total_seats' => '-5']]))->totalSeats());
        $this->assertSame(51, (new Guidebook(['content' => ['total_seats' => '']]))->totalSeats());
        $this->assertSame(51, (new Guidebook(['content' => ['total_seats' => 'abc']]))->totalSeats());
        // Data lama 9999 yang sudah terlanjur tersimpan tidak boleh
        // meledakkan preview cetak maupun tabel DOCX.
        $g = Guidebook::create(['title' => 'Panduan Kursi Lama', 'content' => array_merge(
            Guidebook::defaultContent(), ['total_seats' => '9999'])]);
        $this->actingAs($user)->get("/buku-panduan/{$g->id}/cetak")->assertOk()
            ->assertSee('var total = 80;', false)
            ->assertDontSee('9999');
        $xml = $this->docxXml($user, $g);
        $this->assertStringContainsString('>80<', $xml);
        $this->assertStringNotContainsString('>81<', $xml);
        $this->assertStringNotContainsString('>9999<', $xml);
    }
    public function test_keterangan_itinerary_berisi_tanda_pipa_tidak_terpotong(): void
    {
        $user = $this->operasional();
        $this->actingAs($user)->post('/buku-panduan', [
            'title' => 'Panduan Pipa',
            'content' => [
                'total_seats' => '4',
                'itinerary' => "08.00 | Wisata | Keterangan | masih utuh | sampai akhir\n09.00 | Pulang",
            ],
        ])->assertRedirect();
        $g = Guidebook::first();
        // Hanya dua pemisah pertama yang memisah waktu|agenda|keterangan.
        $this->assertSame(['08.00', 'Wisata', 'Keterangan | masih utuh | sampai akhir'], $g->itineraryRows()[0]);
        $this->assertSame(['09.00', 'Pulang', ''], $g->itineraryRows()[1]);
        $this->actingAs($user)->get("/buku-panduan/{$g->id}/cetak")->assertOk()
            ->assertSee('Keterangan | masih utuh | sampai akhir');
        $this->assertStringContainsString('Keterangan | masih utuh | sampai akhir', $this->docxXml($user, $g));
        // Preview form memakai aturan yang sama.
        $this->actingAs($user)->get("/buku-panduan/{$g->id}/edit")->assertOk()
            ->assertSee("parts.slice(2).join('|')", false);
    }
    public function test_preview_hotel_sinkron_dan_tombol_simpan_reset_di_bfcache(): void
    {
        $user = $this->operasional();
        $g = Guidebook::create(['title' => 'Panduan Hotel Saja', 'content' => array_merge(
            Guidebook::defaultContent(),
            ['hotel_name' => 'Hotel Saja', 'rooms' => '', 'hotel_photo' => ''])]);
        // Nama hotel saja cukup menampilkan halaman kamar.
        $html = $this->actingAs($user)->get("/buku-panduan/{$g->id}/cetak")->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/id="gb-rooms-page"\s+style="display:none"/', $html);
        // Semua kosong: halaman kamar disembunyikan.
        $this->actingAs($user)->put("/buku-panduan/{$g->id}", [
            'title' => 'Panduan Hotel Saja',
            'content' => ['hotel_name' => '', 'rooms' => ''],
        ])->assertRedirect();
        $html = $this->actingAs($user)->get("/buku-panduan/{$g->id}/cetak")->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="gb-rooms-page"\s+style="display:none"/', $html);
        // Preview form menghitung ulang dari kamar/nama/foto yang
        // tidak dihapus pada setiap perubahan terkait, bukan
        // memaksa tampil saat nama hotel diketik/dikosongkan.
        $this->actingAs($user)->get("/buku-panduan/{$g->id}/edit")->assertOk()
            ->assertSee('function syncHotelPage()', false)
            ->assertSee("if(key==='rooms'||key==='hotel_name') syncHotelPage();", false)
            ->assertSee('if(isHotel) syncHotelPage();', false)
            ->assertSee("if(img.id==='gb-hotel-photo') syncHotelPage();", false)
            ->assertDontSee("document.getElementById('gb-rooms-page').style.display='block';", false)
            // Tombol Simpan hidup lagi setelah Back dari bfcache.
            ->assertSee("window.addEventListener('pageshow'", false)
            ->assertSee('if(!ev.persisted) return;', false)
            ->assertSee('btn.disabled=false;', false);
    }
}
