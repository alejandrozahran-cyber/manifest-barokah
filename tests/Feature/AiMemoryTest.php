<?php
namespace Tests\Feature;

use App\Models\AiMemory;
use App\Models\TourPackage;
use App\Models\User;
use App\Support\AiMemoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiMemoryTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $username, string $role = 'operasional'): User
    {
        return User::create(['name' => $username, 'username' => $username,
            'email' => $username.'@example.test', 'password' => bcrypt('rahasia-uji'), 'role' => $role]);
    }

    public function test_memori_manual_terlihat_dan_bisa_dihapus(): void
    {
        $user = $this->user('syifa');
        $this->actingAs($user)->post('/memori-elena', [
            'category' => 'style', 'scope' => 'organization',
            'content' => 'Gaya penawaran Barokah hangat, awali salam, tutup yel-yel.',
        ])->assertRedirect();
        $memory = AiMemory::first();
        $this->assertNotNull($memory);
        $this->actingAs($user)->get('/memori-elena')->assertOk()
            ->assertSee('Memori Elena Travel ✈️')->assertSee('yel-yel');
        $this->actingAs($user)->post("/memori-elena/{$memory->id}/toggle")->assertRedirect();
        $this->assertFalse($memory->fresh()->is_active);
        $this->actingAs($user)->delete("/memori-elena/{$memory->id}")->assertRedirect();
        $this->assertSame(0, AiMemory::count());
    }

    public function test_memori_sensitif_ditolak(): void
    {
        $user = $this->user('syifa');
        foreach ([
            'WA peserta 081234567890 minta dihubungi',
            'Rekening pembayaran 1234567890123 atas nama pelanggan',
            'API key gemini contoh-kunci-palsu',
            'Password admin jangan lupa',
        ] as $content) {
            $this->actingAs($user)->post('/memori-elena', [
                'category' => 'preference', 'scope' => 'organization', 'content' => $content,
            ])->assertSessionHasErrors('content');
        }
        $this->assertSame(0, AiMemory::count());
        $this->assertNull(AiMemoryService::sanitize('email pelanggan a@b.com'));
    }

    public function test_memori_user_lain_tidak_terlihat_dan_marketing_ditolak(): void
    {
        $syifa = $this->user('syifa');
        $lain = $this->user('operasional2');
        AiMemoryService::remember($syifa, 'preference', 'Preferensi pribadi Syifa soal bus.', 'user');
        AiMemoryService::remember($syifa, 'destination', 'Destinasi favorit organisasi Pangalengan.', 'organization');

        $this->actingAs($lain)->get('/memori-elena')->assertOk()
            ->assertSee('Pangalengan')->assertDontSee('Preferensi pribadi Syifa');
        $pribadi = AiMemory::where('scope', 'user')->first();
        $this->actingAs($lain)->delete("/memori-elena/{$pribadi->id}")->assertForbidden();
        $marketing = $this->user('zahran', 'marketing');
        $this->actingAs($marketing)->get('/memori-elena')
            ->assertRedirect(route($marketing->homeRouteName()))->assertSessionHas('error');
        $this->actingAs($marketing)->getJson('/memori-elena')->assertForbidden();
        $this->actingAs($marketing)->post('/memori-elena', [
            'category' => 'preference', 'scope' => 'organization', 'content' => 'Percobaan akses marketing.',
        ])->assertForbidden();
        $this->assertSame(2, AiMemory::count());
    }

    public function test_paket_deal_jadi_memori_tanpa_data_pelanggan(): void
    {
        $user = $this->user('syifa');
        $this->actingAs($user)->post('/buat-paket', [
            'title' => 'Pangalengan Rafting', 'destination' => 'Pangalengan',
            'departure_city' => 'Sukabumi', 'customer_name' => 'Nama Pelanggan Rahasia',
            'duration_text' => '1 hari', 'participants' => 42, 'days' => 1, 'nights' => 0,
            'margin_type' => 'percent_price', 'margin_value' => 10,
            'fee_type' => 'none', 'fee_value' => 0, 'dp_type' => 'percent', 'dp_value' => 30,
            'status' => 'deal',
        ])->assertRedirect();
        $memory = AiMemory::where('category', 'deal_history')->first();
        $this->assertNotNull($memory);
        $this->assertStringContainsString('Pangalengan', $memory->content);
        $this->assertStringNotContainsString('Nama Pelanggan Rahasia', $memory->content);
    }

    public function test_prompt_memakai_memori_dan_ai_bisa_mengusulkan_memori(): void
    {
        config(['services.ai.gemini_keys' => 'key-uji', 'services.ai.gemini_key' => null,
            'services.ai.groq_keys' => null, 'services.ai.groq_key' => null,
            'services.ai.openrouter_keys' => null, 'services.ai.openrouter_key' => null]);
        $user = $this->user('syifa');
        AiMemoryService::remember($user, 'correction', 'Koreksi: jangan tawarkan rafting untuk TK.', 'organization');
        $package = TourPackage::create(['title' => 'Uji', 'destination' => 'Pangalengan',
            'participants' => 30, 'days' => 1, 'nights' => 0, 'status' => 'draft', 'created_by' => $user->id]);

        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode([
                'reply' => 'Siap', 'itinerary' => 'DAY 1: berangkat', 'includes' => 'Bus',
                'excludes' => 'Tip', 'notes' => '',
                'memories' => [
                    ['category' => 'preference', 'scope' => 'organization', 'content' => 'Rombongan sekolah minta makan 3x.'],
                    ['category' => 'preference', 'scope' => 'organization', 'content' => 'WA guru 081234567890'],
                ],
                'items' => [],
            ])]]]]],
        ])]);

        $this->actingAs($user)->postJson("/buat-paket/{$package->id}/ai-chat", ['message' => 'Buatkan paket sekolah'])
            ->assertOk()->assertJson(['memories_saved' => 1]);
        // Usulan AI = draft nonaktif milik user, belum masuk prompt
        // sampai diaktifkan manual (anti prompt injection).
        $this->assertDatabaseHas('ai_memories', ['content' => 'Rombongan sekolah minta makan 3x.',
            'source' => 'ai', 'scope' => 'user', 'is_active' => 0]);
        $this->assertSame([], array_filter(
            AiMemoryService::relevantFor($user, []),
            fn ($m) => str_contains($m['content'], 'makan 3x')));
        $this->assertSame(0, AiMemory::where('content', 'like', '%081234567890%')->count());
        Http::assertSent(fn ($request) => str_contains($request->body(), 'jangan tawarkan rafting untuk TK'));
    }
}
