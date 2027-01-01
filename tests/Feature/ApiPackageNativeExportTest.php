<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\TourPackage;
use App\Models\User;
use App\Models\VendorPrice;
use App\Support\Rupiah;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApiPackageNativeExportTest extends TestCase
{
    use RefreshDatabase;

    private function auth(User $user): array
    {
        [, $token] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$token];
    }

    private function verifiedPackage(array $headers): array
    {
        $vendor = VendorPrice::create([
            'category' => 'tiket', 'name' => 'Tiket Uji', 'vendor_name' => 'Vendor Uji',
            'unit' => 'per_pax', 'price' => 250000,
            'source_note' => 'Verifikasi uji', 'verified_at' => now()->toDateString(),
        ]);
        $response = $this->postJson('/api/packages', [
            'title' => 'Paket Sintetis', 'destination' => 'Tujuan Uji',
            'participants' => 20, 'days' => 1, 'nights' => 0,
            'margin_type' => 'percent_price', 'margin_value' => 10,
            'fee_type' => 'none', 'dp_type' => 'percent', 'dp_value' => 25,
            'itinerary' => 'DAY 1: Agenda Uji Rp999999',
            'includes' => 'Tiket objek wisata', 'excludes' => 'Pengeluaran pribadi',
            'items' => [['name' => 'Tiket Uji', 'vendor_price_id' => $vendor->id]],
        ], $headers)->assertCreated()->assertJsonPath('data.can_export', true);

        return [$vendor, TourPackage::findOrFail($response->json('data.id')), $response->json('data.calc')];
    }

    public function test_native_print_uses_server_price_inline_private_image_and_revalidates(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $ownerRead = $this->auth(User::factory()->owner()->create());
        $ops = $this->auth(User::factory()->operasional()->create());
        [$vendor, $package, $calc] = $this->verifiedPackage($ops);
        $file = UploadedFile::fake()->image('safe.png', 60, 40);
        $bytes = file_get_contents($file->getPathname());
        $path = 'package-media/native-test.png';
        Storage::disk('local')->put($path, $bytes);
        $package->update(['promo_image_path' => $path]);
        $uri = "/api/packages/{$package->id}/print?native=1";
        $this->getJson($uri)->assertUnauthorized();
        $this->getJson($uri, $this->auth(User::factory()->marketing()->create()))->assertForbidden();
        $this->get($uri, $ownerRead)->assertOk();

        $response = $this->get($uri, $ops)->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=utf-8')
            ->assertSee(Rupiah::format($calc['price_per_pax']), false)
            ->assertSee(Rupiah::format($calc['dp_per_pax']), false)
            ->assertSee('Penawaran Paket Paket Sintetis', false)
            ->assertSee('Content-Security-Policy', false)
            ->assertSee('data:image/png;base64,', false)
            ->assertDontSee('999999', false)
            ->assertDontSee('<script', false)
            ->assertDontSee('window.print', false)
            ->assertDontSee('/promo-image', false);
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString(base64_encode($bytes), $response->getContent());

        // Normal web print still uses the established route for image and
        // window.print; API native mode does not break browser clients.
        $this->get("/api/packages/{$package->id}/print", $ops)->assertOk()
            ->assertSee('window.print', false)
            ->assertSee('/promo-image', false);
        Storage::disk('local')->delete($path);
        $this->get($uri, $ops)->assertOk()
            ->assertSee('Gambar promosi tidak tersedia saat dokumen dibuat.')
            ->assertDontSee('<img src=', false);

        // A formerly exportable package must be blocked by current server
        // verification, even if the Flutter detail screen kept old data.
        $vendor->update(['verified_at' => now()->subDays(45)]);
        $this->getJson($uri, $ops)->assertUnprocessable()
            ->assertJsonStructure(['blocking']);
    }

    public function test_native_media_provider_is_fake_and_role_denied_before_call(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Http::preventStrayRequests();
        $fakeKey = 'test-'.Str::random(16);
        config(['services.ai.gemini_keys' => $fakeKey, 'services.ai.gemini_key' => null]);
        $file = UploadedFile::fake()->image('promo.png', 120, 80);
        $bytes = file_get_contents($file->getPathname());
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [
                    ['inlineData' => ['mimeType' => 'image/png', 'data' => base64_encode($bytes)]],
                ]]]],
            ]),
        ]);
        $ops = $this->auth(User::factory()->operasional()->create());
        [, $package] = $this->verifiedPackage($ops);
        $base = "/api/packages/{$package->id}";
        $marketing = $this->auth(User::factory()->marketing()->create());
        $owner = $this->auth(User::factory()->owner()->create());
        $this->postJson($base.'/ai-image')->assertUnauthorized();
        $this->postJson($base.'/ai-image', [], $marketing)->assertForbidden();
        $this->postJson($base.'/ai-image', [], $owner)->assertForbidden();
        $this->postJson($base.'/ai-video-prompt', [], $marketing)->assertForbidden();
        Http::assertNothingSent();

        $this->postJson($base.'/ai-image', [], $ops)->assertOk()
            ->assertJsonPath('data.has_promo_image', true);
        $path = $package->fresh()->promo_image_path;
        Storage::disk('local')->assertExists($path);
        Storage::disk('public')->assertMissing($path);
        $this->getJson($base.'/promo-image', $marketing)->assertForbidden();
        $this->getJson($base.'/promo-image')->assertUnauthorized();
        $download = $this->get($base.'/promo-image', $ops)->assertOk();
        $this->assertSame(Storage::disk('local')->get($path), $download->streamedContent());

        $prompt = $this->postJson($base.'/ai-video-prompt', [], $ops)->assertOk()
            ->assertSee('Generate video otomatis belum aktif')
            ->json('data.promo_video_prompt');
        $this->assertStringContainsString('DILARANG menampilkan harga', $prompt);
        $detail = $this->getJson($base, $ops)->assertOk()
            ->assertJsonPath('data.has_promo_image', true)
            ->assertJsonPath('data.ai_image_configured', true)
            ->assertJsonPath('data.promo_video_prompt', $prompt)
            ->assertJsonStructure(['data' => ['calc' => ['scenarios'], 'advisor' => ['variants', 'warnings', 'schedule', 'savings']]]);
        $this->assertStringNotContainsString($fakeKey, $detail->getContent());
        // Creating a video prompt is deterministic, not a provider call.
        Http::assertSentCount(1);
    }

    public function test_templates_are_outline_only_and_missing_gemini_is_honest(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        config(['services.ai.gemini_keys' => null, 'services.ai.gemini_key' => null]);
        $ops = $this->auth(User::factory()->operasional()->create());
        [, $package] = $this->verifiedPackage($ops);
        $body = $this->getJson('/api/packages/meta', $ops)->assertOk()->json('data.templates');
        $this->assertNotEmpty($body);
        foreach ($body as $template) {
            $this->assertArrayHasKey('itinerary', $template);
            $this->assertArrayNotHasKey('participants', $template);
            $this->assertArrayNotHasKey('price', $template);
            $this->assertArrayNotHasKey('items', $template);
        }
        $this->getJson("/api/packages/{$package->id}", $ops)->assertOk()
            ->assertJsonPath('data.ai_image_configured', false);
        $this->postJson("/api/packages/{$package->id}/ai-image", [], $ops)
            ->assertUnprocessable()->assertSee('Generate gambar belum aktif');
        $this->assertNull($package->fresh()->promo_image_path);
        Http::assertNothingSent();
    }
}
