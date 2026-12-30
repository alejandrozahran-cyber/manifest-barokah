<?php
namespace Tests\Feature;

use App\Models\TourPackage;
use App\Models\User;
use App\Models\VendorPrice;
use App\Support\PackageAdvisor;
use App\Support\PackageCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TourPackageTest extends TestCase
{
    use RefreshDatabase;

    private function operasional(): User
    {
        return User::create(['name' => 'Syifa', 'username' => 'adminuji', 'email' => 'a@example.test',
            'password' => bcrypt('rahasia-uji'), 'role' => 'operasional']);
    }

    private function vendor(array $over = []): VendorPrice
    {
        return VendorPrice::create($over + [
            'category' => 'tiket', 'name' => 'Tiket Pahawang', 'destination' => 'Lampung',
            'vendor_name' => 'Andreas Resort', 'unit' => 'per_pax', 'price' => 300000,
            'source_note' => 'WA vendor uji', 'verified_at' => now()->format('Y-m-d'),
        ]);
    }

    public function test_kalkulator_harga_margin_fee_bep_skenario(): void
    {
        $items = [
            ['unit' => 'per_pax', 'unit_price' => 300000, 'multiplier' => 1],
            ['unit' => 'per_vehicle_day', 'unit_price' => 3000000, 'capacity' => 50, 'multiplier' => 1],
            ['unit' => 'per_room_night', 'unit_price' => 400000, 'occupancy' => 2, 'multiplier' => 1],
        ];
        $calc = PackageCalculator::calculate($items, [
            'participants' => 38, 'foc' => 2, 'crew' => 2, 'days' => 3, 'nights' => 1,
            'margin_type' => 'percent_price', 'margin_value' => 10,
            'fee_type' => 'per_pax', 'fee_value' => 50000,
            'dp_type' => 'percent', 'dp_value' => 30, 'child_percent' => 75, 'rounding' => 5000,
        ]);
        // 42 kepala biaya: 38 + 2 FOC + 2 crew; tiket 12,6jt, bus 9jt, kamar 21x400rb=8,4jt.
        $this->assertSame(30000000, $calc['total_cost']);
        $this->assertGreaterThan(0, $calc['profit']);
        $this->assertNotNull($calc['bep']);
        $this->assertArrayHasKey(40, $calc['scenarios']);
        $this->assertSame(200000, $calc['single_supplement']);
        $this->assertGreaterThan(0, $calc['dp_per_pax']);
    }

    public function test_harga_vendor_dan_paket_snapshot_dari_database(): void
    {
        $user = $this->operasional();
        $this->actingAs($user)->post('/harga-vendor', [
            'category' => 'tiket', 'name' => 'Tiket Pahawang', 'destination' => 'Lampung',
            'vendor_name' => 'Andreas Resort', 'unit' => 'per_pax', 'price' => 300000,
            'source_note' => 'WA vendor uji', 'verified_at' => now()->format('Y-m-d'), 'source_note' => 'WA vendor',
        ])->assertRedirect();
        $vendor = VendorPrice::first();
        $this->assertSame($user->id, $vendor->updated_by);

        $this->actingAs($user)->post('/buat-paket', [
            'title' => 'Pulau Pahawang', 'destination' => 'Lampung', 'departure_city' => 'Jakarta',
            'duration_text' => '3H1M', 'participants' => 38, 'days' => 3, 'nights' => 1,
            'margin_type' => 'percent_price', 'margin_value' => 10,
            'fee_type' => 'none', 'fee_value' => 0, 'dp_type' => 'percent', 'dp_value' => 30,
            'items' => [['name' => 'diabaikan', 'category' => 'tiket', 'vendor_price_id' => $vendor->id]],
        ])->assertRedirect();
        $package = TourPackage::first();
        $this->assertSame(300000, $package->items->first()->unit_price);
        $this->assertSame('Andreas Resort | sumber: WA vendor', $package->items->first()->source_vendor);
        $this->assertTrue($package->canExport());
        $this->actingAs($user)->get("/buat-paket/{$package->id}")->assertOk()->assertSee('Elena Travel ✈️');
        $this->actingAs($user)->get("/buat-paket/{$package->id}/cetak")->assertOk()->assertSee('Penawaran Paket');
    }

    public function test_export_diblokir_harga_belum_ada_dan_basi(): void
    {
        $user = $this->operasional();
        $stale = $this->vendor(['verified_at' => now()->subDays(45)->format('Y-m-d')]);
        $package = TourPackage::create(['title' => 'Uji', 'participants' => 30, 'days' => 1]);
        $package->items()->create(['vendor_price_id' => $stale->id, 'category' => 'tiket',
            'name' => $stale->name, 'unit' => 'per_pax', 'unit_price' => $stale->price,
            'source_vendor' => $stale->vendor_name, 'source_date' => $stale->verified_at]);
        $package->items()->create(['category' => 'hotel', 'name' => 'Hotel belum dicek',
            'unit' => 'per_room_night', 'unit_price' => 0]);
        $package->load('items');
        $this->assertFalse($package->canExport());
        $this->actingAs($user)->get("/buat-paket/{$package->id}/cetak")
            ->assertRedirect("/buat-paket/{$package->id}")->assertSessionHasErrors('export');
    }

    public function test_ai_fallback_gemini_gagal_groq_sukses_dan_harga_ai_diabaikan(): void
    {
        config(['services.ai.gemini_key' => 'kunci-uji-gemini', 'services.ai.groq_key' => 'kunci-uji-groq',
            'services.ai.openrouter_key' => null]);
        $user = $this->operasional();
        $vendor = $this->vendor();
        $package = TourPackage::create(['title' => 'Pahawang', 'participants' => 38, 'days' => 3, 'nights' => 1]);
        $aiJson = json_encode(['reply' => 'Siap, paket disusun.', 'itinerary' => 'DAY 1: 19.00 Check in',
            'includes' => 'Bus', 'excludes' => 'Tipping', 'notes' => '',
            'items' => [
                ['name' => 'Tiket', 'category' => 'tiket', 'vendor_price_id' => $vendor->id, 'unit_price' => 1],
                ['name' => 'Hotel misterius', 'category' => 'hotel', 'vendor_price_id' => null, 'unit' => 'per_room_night'],
            ]]);
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response('kuota habis', 429),
            'api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => $aiJson]]]]),
        ]);
        $this->actingAs($user)->postJson("/buat-paket/{$package->id}/ai-chat", ['message' => 'Buatkan paket'])
            ->assertOk()->assertJsonPath('provider', 'groq');
        $items = $package->fresh()->items;
        $this->assertSame(300000, $items[0]->unit_price); // bukan angka karangan AI
        $this->assertSame(0, $items[1]->unit_price); // belum ada harga = perlu cek
        $this->assertFalse($package->fresh()->load('items')->canExport());
    }

    public function test_ai_tanpa_key_memberi_pesan_ramah_tanpa_nama_env(): void
    {
        config(['services.ai.gemini_key' => null, 'services.ai.gemini_keys' => null, 'services.ai.groq_key' => null, 'services.ai.groq_keys' => null, 'services.ai.openrouter_key' => null, 'services.ai.openrouter_keys' => null]);
        $package = TourPackage::create(['title' => 'Uji', 'participants' => 10, 'days' => 1]);
        // Pesan untuk pengguna harus ramah dan TIDAK membocorkan
        // nama variabel env / detail konfigurasi server.
        $this->actingAs($this->operasional())->postJson("/buat-paket/{$package->id}/ai-chat", ['message' => 'Halo'])
            ->assertStatus(422)
            ->assertJsonPath('error', 'Elena belum aktif. Hubungi admin untuk mengaktifkan AI-nya ya.')
            ->assertJsonPath('error', fn ($e) => ! str_contains($e, 'GEMINI_API_KEYS')
                && ! str_contains($e, 'GROQ_API_KEYS')
                && ! str_contains($e, 'OPENROUTER_API_KEYS'));
    }

    public function test_advisor_jadwal_dan_variasi(): void
    {
        $problems = PackageAdvisor::scheduleProblems("DAY 1: 01.00 Berangkat wisata | 23.00 Selesai");
        $this->assertNotEmpty($problems);
        $this->assertNotEmpty(PackageAdvisor::templates());
    }

    public function test_marketing_dan_tamu_ditolak(): void
    {
        $marketing = User::create(['name' => 'Zahran', 'username' => 'marketinguji', 'email' => 'm@example.test',
            'password' => bcrypt('rahasia-uji'), 'role' => 'marketing']);
        $this->actingAs($marketing)->get('/buat-paket')->assertRedirect(route('marketing.index'));
        $this->actingAs($marketing)->getJson('/buat-paket')->assertForbidden();
        $this->actingAs($marketing)->post('/buat-paket', [])->assertForbidden();
        auth()->logout();
        $this->get('/buat-paket')->assertRedirect('/login');
    }

    public function test_stacking_key_rotasi_satu_provider_lalu_provider_berikutnya(): void
    {
        config(['services.ai.gemini_keys' => 'kunci-g1,kunci-g2', 'services.ai.gemini_key' => 'kunci-g3',
            'services.ai.groq_keys' => 'kunci-r1,kunci-r2', 'services.ai.groq_key' => null,
            'services.ai.openrouter_keys' => null, 'services.ai.openrouter_key' => null]);
        $package = TourPackage::create(['title' => 'Uji', 'participants' => 10, 'days' => 1]);
        $aiJson = json_encode(['reply' => 'Siap.', 'itinerary' => 'DAY 1: 08.00 Berangkat',
            'includes' => '', 'excludes' => '', 'notes' => '', 'items' => []]);
        $calls = 0;
        Http::fake(function ($request) use (&$calls, $aiJson) {
            $calls++;
            // 3 key Gemini limit, key Groq pertama limit, kedua sukses.
            if ($calls <= 4) {
                return Http::response('kuota habis', 429);
            }
            return Http::response(['choices' => [['message' => ['content' => $aiJson]]]]);
        });
        $this->actingAs($this->operasional())->postJson("/buat-paket/{$package->id}/ai-chat", ['message' => 'Halo'])
            ->assertOk()->assertJsonPath('provider', 'groq');
        $this->assertSame(5, $calls);
    }

    public function test_generate_gambar_dan_prompt_video_tanpa_harga_karangan(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        config(['services.ai.gemini_keys' => 'kunci-g1,kunci-g2', 'services.ai.gemini_key' => null]);
        $package = TourPackage::create(['title' => 'Pahawang', 'destination' => 'Lampung',
            'duration_text' => '3H1M', 'participants' => 38, 'days' => 3, 'nights' => 1]);
        $calls = 0;
        $promoImage = \Illuminate\Http\UploadedFile::fake()->image('promo.png', 400, 300);
        $promoBytes = file_get_contents($promoImage->getPathname());
        Http::fake(function () use (&$calls, $promoBytes) {
            $calls++;
            if ($calls === 1) {
                return Http::response('kuota habis', 429);
            }
            return Http::response(['candidates' => [['content' => ['parts' => [
                ['inlineData' => ['mimeType' => 'image/png', 'data' => base64_encode($promoBytes)]],
            ]]]]]);
        });
        $user = $this->operasional();
        $this->actingAs($user)->post("/buat-paket/{$package->id}/ai-image")->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(2, $calls);
        $this->assertNotNull($package->fresh()->promo_image_path);
        Storage::disk('local')->assertExists($package->fresh()->promo_image_path);
        Storage::disk('public')->assertMissing($package->fresh()->promo_image_path);
        $this->actingAs($user)->post("/buat-paket/{$package->id}/ai-video-prompt")->assertRedirect();
        $prompt = $package->fresh()->promo_video_prompt;
        $this->assertStringContainsString('Pahawang', $prompt);
        $this->assertStringContainsString('DILARANG menampilkan harga', $prompt);
    }

    public function test_panel_chat_elena_tampil_di_daftar_baru_dan_edit(): void
    {
        $user = $this->operasional();
        $package = TourPackage::create(['title' => 'Pahawang', 'participants' => 38, 'days' => 3, 'nights' => 1]);
        foreach (['/buat-paket', '/buat-paket/baru', "/buat-paket/{$package->id}/edit", "/buat-paket/{$package->id}"] as $url) {
            $this->actingAs($user)->get($url)->assertOk()
                ->assertSee('Chat Elena Travel ✈️')->assertSee('id="chat-input"', false)
                ->assertSee('images/elena-travel.svg', false)->assertSee('elena-avatar', false)
                ->assertSee('Kirim ke Elena Travel ✈️')->assertDontSee('Masbro');
        }
        // Halaman baru mengarah ke endpoint draft (paket belum ada), edit ke endpoint paketnya.
        $this->actingAs($user)->get('/buat-paket/baru')->assertSee(json_encode(route('packages.ai-chat-draft')), false);
        $this->actingAs($user)->get("/buat-paket/{$package->id}/edit")
            ->assertSee(json_encode(route('packages.ai-chat', $package)), false);
    }

    public function test_box_chat_elena_tidak_terisi_undefined_saat_gagal(): void
    {
        // Regresi: jalur error/koneksi gagal memulihkan pesan pengguna
        // dengan input.value=msg. Versi lama memakai variabel text
        // (balasan Elena) yang belum terdeklarasi di jalur itu,
        // sehingga box terisi "undefined", pesan hilang, dan jalur
        // .catch melempar ReferenceError.
        $source = file_get_contents(resource_path('views/packages/_masbro-chat.blade.php'));
        $this->assertSame(2, substr_count($source, 'input.value=msg;'));
        $this->assertStringNotContainsString('input.value=text', $source);
        // Balasan kosong/format tak terduga tidak boleh tampil
        // sebagai undefined/null/[object Object] di UI.
        $this->assertStringContainsString("typeof d.reply==='string'", $source);
        $this->assertStringContainsString('Number.isFinite(Number(d.calc.price_per_pax))', $source);
    }

    public function test_semua_blade_dapat_dikompilasi_ke_php_valid(): void
    {
        // Regresi 500 "unexpected end of file": periksa hasil kompilasi
        // PHP sesungguhnya, bukan pola regex yang juga menolak direktif
        // multi-baris valid pada Laravel versi ini.
        $compiler = app('blade.compiler');
        $views = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));
        $compiled = 0;
        foreach ($views as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            try {
                token_get_all($compiler->compileString(file_get_contents($file->getPathname())), TOKEN_PARSE);
                $compiled++;
            } catch (\ParseError $error) {
                $this->fail($file->getPathname().' tidak dapat dikompilasi: '.$error->getMessage());
            }
        }
        $this->assertGreaterThan(0, $compiled);
    }

    public function test_semua_blade_terkompilasi_tanpa_error_sintaks(): void
    {
        // Regresi 500 "syntax error, unexpected end of file" di detail paket:
        // kompilasi saja tidak cukup, hasil PHP-nya harus benar-benar bisa
        // di-parse. TOKEN_PARSE melempar ParseError bila ada blok tak tertutup.
        $views = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));
        foreach ($views as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $compiled = Blade::compileString(file_get_contents($file->getPathname()));
            try {
                token_get_all($compiled, TOKEN_PARSE);
            } catch (\ParseError $e) {
                $this->fail($file->getPathname().' terkompilasi dengan error sintaks: '.$e->getMessage());
            }
            $this->addToAssertionCount(1);
        }
    }

    public function test_chat_dari_halaman_baru_membuat_draft_paket(): void
    {
        config(['services.ai.gemini_key' => null, 'services.ai.gemini_keys' => null,
            'services.ai.groq_key' => 'kunci-uji-groq', 'services.ai.groq_keys' => null,
            'services.ai.openrouter_key' => null, 'services.ai.openrouter_keys' => null]);
        $user = $this->operasional();
        $vendor = $this->vendor();
        $aiJson = json_encode(['reply' => 'Siap, paket Pahawang disusun.', 'title' => 'Pulau Pahawang',
            'destination' => 'Lampung', 'departure_city' => 'Jakarta', 'duration_text' => '3H1M',
            'participants' => 38, 'days' => 3, 'nights' => 1,
            'itinerary' => 'DAY 1: 19.00 Check in Jakarta', 'includes' => 'Bus', 'excludes' => 'Tipping',
            'notes' => '', 'items' => [
                ['name' => 'Tiket', 'category' => 'tiket', 'vendor_price_id' => $vendor->id, 'unit_price' => 1],
            ]]);
        Http::fake(['api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => $aiJson]]]])]);
        $this->actingAs($user)->postJson('/buat-paket/ai-chat', [
            'message' => 'Buatkan paket Pahawang 3H1M 38 orang dari Jakarta',
        ])->assertOk()->assertJsonPath('provider', 'groq')
            ->assertJsonStructure(['package_id', 'redirect_url', 'reply', 'calc', 'blocking']);
        $package = TourPackage::first();
        $this->assertNotNull($package);
        $this->assertSame('Pulau Pahawang', $package->title);
        $this->assertSame(38, $package->participants);
        $this->assertSame('draft', $package->status);
        $this->assertSame(300000, $package->items->first()->unit_price); // snapshot DB, bukan angka AI
        $this->assertCount(2, $package->ai_messages);
    }
}
