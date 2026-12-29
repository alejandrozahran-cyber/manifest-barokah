<?php

namespace Tests\Feature;

use App\Models\AiMemory;
use App\Models\ApiToken;
use App\Models\Guidebook;
use App\Models\SosAlert;
use App\Models\TourPackage;
use App\Models\Trip;
use App\Models\User;
use App\Models\VendorPrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Paritas API Flutter untuk Elena/Paket, Harga Vendor, Memori
 * Elena, Buku Panduan, dan Pantau Lapangan.
 *
 * Role: paket/vendor/memori/panduan = Admin (operasional),
 * owner read-only GET seperti web, marketing/TL 403.
 * Pantau: baca = monitor (owner/Admin/marketing), kelola =
 * owner+Admin, marketing read-only, TL ditolak.
 * Database testing :memory: — tidak menyentuh data utama.
 */
class ApiParityElenaPantauTest extends TestCase
{
    use RefreshDatabase;

    private User $ops;

    private User $owner;

    private User $marketing;

    private User $leader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ops = User::factory()->operasional()->create(['name' => 'Teh Syifa Uji']);
        $this->owner = User::factory()->owner()->create(['name' => 'Owner Uji']);
        $this->marketing = User::factory()->marketing()->create(['name' => 'Marketing Uji']);
        $this->leader = User::factory()->tourLeader()->create([
            'name' => 'Leader Uji', 'username' => 'leaderuji',
        ]);
    }

    private function auth(User $user): array
    {
        [, $token] = ApiToken::issue($user);

        return ['Authorization' => 'Bearer '.$token];
    }

    private function vendor(array $over = []): VendorPrice
    {
        return VendorPrice::create($over + [
            'category' => 'tiket', 'name' => 'Tiket Uji', 'destination' => 'Lampung',
            'vendor_name' => 'Vendor Uji', 'unit' => 'per_pax', 'price' => 300000,
            'source_note' => 'WA vendor uji', 'verified_at' => now()->format('Y-m-d'),
        ]);
    }

    private function packagePayload(array $over = []): array
    {
        return $over + [
            'title' => 'Paket Uji', 'destination' => 'Lampung',
            'departure_city' => 'Sukabumi', 'duration_text' => '3H1M',
            'participants' => 38, 'days' => 3, 'nights' => 1,
            'margin_type' => 'percent_price', 'margin_value' => 10,
            'fee_type' => 'none', 'fee_value' => 0,
            'dp_type' => 'percent', 'dp_value' => 30,
        ];
    }

    public function test_tamu_ditolak_semua_endpoint_baru(): void
    {
        $this->getJson('/api/packages')->assertUnauthorized();
        $this->getJson('/api/packages/meta')->assertUnauthorized();
        $this->postJson('/api/packages', [])->assertUnauthorized();
        $this->postJson('/api/packages/ai-chat', ['message' => 'halo'])->assertUnauthorized();
        $this->getJson('/api/packages/1')->assertUnauthorized();
        $this->getJson('/api/vendor-prices')->assertUnauthorized();
        $this->postJson('/api/vendor-prices', [])->assertUnauthorized();
        $this->getJson('/api/ai-memories')->assertUnauthorized();
        $this->postJson('/api/ai-memories', [])->assertUnauthorized();
        $this->getJson('/api/guidebooks')->assertUnauthorized();
        $this->postJson('/api/guidebooks', [])->assertUnauthorized();
        $this->getJson('/api/guidebooks/1/docx')->assertUnauthorized();
        $this->getJson('/api/pantau/data')->assertUnauthorized();
        $this->postJson('/api/pantau/sos/1/ack')->assertUnauthorized();
        $this->postJson('/api/pantau/sos/1/resolve')->assertUnauthorized();
        $this->postJson('/api/pantau/assign', [])->assertUnauthorized();
        $this->postJson('/api/pantau/accounts', [])->assertUnauthorized();
        $this->postJson('/api/pantau/profile/1', [])->assertUnauthorized();
    }

    public function test_role_paket_vendor_memori_panduan_hanya_admin(): void
    {
        $vendor = $this->vendor();
        $package = TourPackage::create(['title' => 'Uji', 'participants' => 10, 'days' => 1]);
        $guidebook = Guidebook::create([
            'title' => 'Panduan Uji', 'content' => Guidebook::defaultContent(),
        ]);

        foreach ([$this->marketing, $this->leader] as $denied) {
            $headers = $this->auth($denied);
            $this->getJson('/api/packages', $headers)->assertForbidden();
            $this->postJson('/api/packages', $this->packagePayload(), $headers)
                ->assertForbidden();
            $this->postJson('/api/packages/ai-chat', ['message' => 'halo'], $headers)
                ->assertForbidden();
            $this->getJson("/api/packages/{$package->id}", $headers)->assertForbidden();
            $this->getJson('/api/vendor-prices', $headers)->assertForbidden();
            $this->postJson('/api/vendor-prices', [], $headers)->assertForbidden();
            $this->getJson('/api/ai-memories', $headers)->assertForbidden();
            $this->postJson('/api/ai-memories', [], $headers)->assertForbidden();
            $this->getJson('/api/guidebooks', $headers)->assertForbidden();
            $this->postJson('/api/guidebooks', ['title' => 'X'], $headers)
                ->assertForbidden();
            $this->getJson("/api/guidebooks/{$guidebook->id}/docx", $headers)
                ->assertForbidden();
        }
        $this->assertSame(1, TourPackage::count());
        $this->assertSame(1, VendorPrice::count());
        $this->assertSame(1, Guidebook::count());

        // Owner seperti web: boleh membaca, tidak boleh mengubah.
        $owner = $this->auth($this->owner);
        $this->getJson('/api/packages', $owner)->assertOk();
        $this->getJson('/api/vendor-prices', $owner)->assertOk();
        $this->getJson('/api/guidebooks', $owner)->assertOk();
        $this->postJson('/api/packages', $this->packagePayload(), $owner)
            ->assertForbidden();
        $this->deleteJson("/api/vendor-prices/{$vendor->id}", [], $owner)
            ->assertForbidden();
        $this->assertTrue($vendor->fresh()->is_active);
    }

    public function test_harga_vendor_crud_dan_sumber_wajib(): void
    {
        $headers = $this->auth($this->ops);

        // Tanpa catatan sumber: ditolak (harga tidak terverifikasi).
        $this->postJson('/api/vendor-prices', [
            'category' => 'tiket', 'name' => 'Tiket X', 'vendor_name' => 'Vendor X',
            'unit' => 'per_pax', 'price' => 100000,
            'verified_at' => now()->format('Y-m-d'),
        ], $headers)->assertUnprocessable()->assertJsonValidationErrors('source_note');

        $this->postJson('/api/vendor-prices', [
            'category' => 'tiket', 'name' => 'Tiket X', 'destination' => 'Lampung',
            'vendor_name' => 'Vendor X', 'unit' => 'per_pax', 'price' => 100000,
            'source_note' => 'WA vendor, untuk 38 pax',
            'verified_at' => now()->format('Y-m-d'),
        ], $headers)->assertCreated()
            ->assertJsonPath('data.is_verified', true)
            ->assertJsonPath('data.is_stale', false)
            ->assertJsonPath('data.updated_by', $this->ops->id);
        $price = VendorPrice::firstOrFail();

        $this->getJson('/api/vendor-prices?q=Tiket', $headers)->assertOk()
            ->assertJsonPath('data.vendor_prices.0.id', $price->id);
        $this->getJson("/api/vendor-prices/{$price->id}", $headers)->assertOk();

        // Verifikasi lama: basi + tidak terverifikasi.
        $this->putJson("/api/vendor-prices/{$price->id}", [
            'category' => 'tiket', 'name' => 'Tiket X', 'vendor_name' => 'Vendor X',
            'unit' => 'per_pax', 'price' => 110000,
            'source_note' => 'WA vendor lama',
            'verified_at' => now()->subDays(45)->format('Y-m-d'),
        ], $headers)->assertOk()
            ->assertJsonPath('data.price', 110000)
            ->assertJsonPath('data.is_stale', true)
            ->assertJsonPath('data.is_verified', false);

        // Hapus = nonaktifkan, baris tetap ada untuk audit.
        $this->deleteJson("/api/vendor-prices/{$price->id}", [], $headers)
            ->assertOk()->assertJsonPath('data.is_active', false);
        $this->assertDatabaseHas('vendor_prices', ['id' => $price->id, 'is_active' => 0]);
    }

    public function test_paket_snapshot_harga_server_dan_export(): void
    {
        $headers = $this->auth($this->ops);
        $vendor = $this->vendor();

        // Harga kiriman klien (unit_price 1) tidak dipercaya:
        // snapshot selalu dari Harga Vendor, total dihitung server.
        $response = $this->postJson('/api/packages', $this->packagePayload([
            'items' => [[
                'name' => 'diabaikan', 'category' => 'tiket',
                'vendor_price_id' => $vendor->id, 'unit_price' => 1,
            ]],
        ]), $headers)->assertCreated()
            ->assertJsonPath('data.items.0.unit_price', 300000)
            ->assertJsonPath('data.items.0.is_verified', true)
            ->assertJsonPath('data.can_export', true);
        $packageId = $response->json('data.id');
        $this->assertGreaterThan(0, $response->json('data.calc.price_per_pax'));
        $this->assertGreaterThan(0, $response->json('data.calc.total_cost'));

        $this->getJson('/api/packages', $headers)->assertOk()
            ->assertJsonPath('data.packages.0.id', $packageId);
        $this->getJson('/api/packages/meta', $headers)->assertOk()
            ->assertJsonPath('data.vendors.0.id', $vendor->id);
        $this->getJson("/api/packages/{$packageId}", $headers)->assertOk()
            ->assertJsonStructure(['data' => ['calc', 'advisor', 'items', 'ai_messages']]);

        // Export segar boleh: teks WA + HTML cetak.
        $this->get("/api/packages/{$packageId}/whatsapp", $headers)
            ->assertOk()->assertSee('Harga:', false);
        $this->get("/api/packages/{$packageId}/print", $headers)
            ->assertOk()->assertSee('Penawaran Paket', false);

        // Harga vendor berubah/basi: snapshot lama memblokir export.
        $vendor->update(['verified_at' => now()->subDays(45)]);
        $this->getJson("/api/packages/{$packageId}/whatsapp", $headers)
            ->assertUnprocessable()->assertJsonStructure(['blocking']);
        $this->getJson("/api/packages/{$packageId}/print", $headers)
            ->assertUnprocessable();
        $this->getJson("/api/packages/{$packageId}", $headers)->assertOk()
            ->assertJsonPath('data.can_export', false);

        // Ubah, duplikat, hapus (soft-delete).
        $this->putJson("/api/packages/{$packageId}", $this->packagePayload([
            'title' => 'Paket Uji Revisi',
            'items' => [['name' => 'Tiket Uji', 'category' => 'tiket',
                'vendor_price_id' => $vendor->id]],
        ]), $headers)->assertOk()->assertJsonPath('data.title', 'Paket Uji Revisi');
        $copy = $this->postJson("/api/packages/{$packageId}/duplicate", [], $headers)
            ->assertCreated()->assertJsonPath('data.status', 'draft');
        $this->assertNotSame($packageId, $copy->json('data.id'));
        $this->deleteJson("/api/packages/{$packageId}", [], $headers)->assertOk();
        $this->getJson("/api/packages/{$packageId}", $headers)->assertNotFound();
        $this->assertDatabaseHas('tour_packages', ['id' => $packageId, 'status' => 'deleted']);
    }

    public function test_elena_ai_chat_draft_dan_paket(): void
    {
        config([
            'services.ai.gemini_key' => null, 'services.ai.gemini_keys' => null,
            'services.ai.groq_key' => 'kunci-uji-groq', 'services.ai.groq_keys' => null,
            'services.ai.openrouter_key' => null, 'services.ai.openrouter_keys' => null,
        ]);
        $headers = $this->auth($this->ops);
        $vendor = $this->vendor();
        $aiJson = json_encode([
            'reply' => 'Siap, paket disusun.', 'title' => 'Paket Elena Uji',
            'destination' => 'Lampung', 'duration_text' => '3H1M',
            'participants' => 38, 'days' => 3, 'nights' => 1,
            'itinerary' => 'DAY 1: Berangkat', 'includes' => 'Tiket',
            'excludes' => 'Tipping', 'notes' => '',
            'items' => [['name' => 'Tiket', 'category' => 'tiket',
                'vendor_price_id' => $vendor->id, 'unit_price' => 1]],
        ]);
        Http::fake([
            'api.groq.com/*' => Http::response([
                'choices' => [['message' => ['content' => $aiJson]]],
            ]),
        ]);

        // Chat sebelum paket ada: jadi draft, harga snapshot DB.
        $draft = $this->postJson('/api/packages/ai-chat', [
            'message' => 'Buatkan paket Lampung 3H1M untuk 38 peserta',
        ], $headers)->assertOk()
            ->assertJsonPath('provider', 'groq')
            ->assertJsonStructure(['package_id', 'reply', 'calc', 'blocking']);
        $package = TourPackage::findOrFail($draft->json('package_id'));
        $this->assertSame('draft', $package->status);
        $this->assertSame(300000, $package->items->first()->unit_price);

        // Chat revisi pada paket yang sudah ada.
        $this->postJson("/api/packages/{$package->id}/ai-chat", [
            'message' => 'Revisi itinerary-nya ya',
        ], $headers)->assertOk()->assertJsonPath('provider', 'groq');
        $this->assertNotEmpty($package->fresh()->ai_messages);
    }

    public function test_memori_elena_crud_dan_saringan(): void
    {
        $headers = $this->auth($this->ops);

        $created = $this->postJson('/api/ai-memories', [
            'category' => 'preference', 'scope' => 'organization',
            'content' => 'Rombongan sekolah suka berangkat malam Jumat',
        ], $headers)->assertCreated()->assertJsonPath('data.is_active', true);
        $memoryId = $created->json('data.id');

        // Data sensitif ditolak saringan yang sama dengan web.
        $this->postJson('/api/ai-memories', [
            'category' => 'preference', 'scope' => 'organization',
            'content' => 'Hubungi peserta di 081234567890 untuk pembayaran',
        ], $headers)->assertUnprocessable();

        $this->getJson('/api/ai-memories', $headers)->assertOk()
            ->assertJsonPath('data.memories.0.id', $memoryId);
        $this->putJson("/api/ai-memories/{$memoryId}", [
            'category' => 'style', 'scope' => 'organization',
            'content' => 'Penawaran dibuka dengan sapaan hangat',
        ], $headers)->assertOk()->assertJsonPath('data.category', 'style');
        $this->postJson("/api/ai-memories/{$memoryId}/toggle", [], $headers)
            ->assertOk()->assertJsonPath('data.is_active', false);

        // Memori scope user milik orang lain tidak bisa disentuh.
        $other = User::factory()->operasional()->create();
        $private = AiMemory::create([
            'scope' => 'user', 'user_id' => $other->id,
            'category' => 'preference', 'content' => 'Memori pribadi orang lain',
            'source' => 'manual', 'is_active' => true,
        ]);
        $this->postJson("/api/ai-memories/{$private->id}/toggle", [], $headers)
            ->assertForbidden();
        $this->deleteJson("/api/ai-memories/{$private->id}", [], $headers)
            ->assertForbidden();

        $this->deleteJson("/api/ai-memories/{$memoryId}", [], $headers)->assertOk();
        $this->assertDatabaseMissing('ai_memories', ['id' => $memoryId]);
    }

    public function test_buku_panduan_crud_cetak_docx(): void
    {
        $headers = $this->auth($this->ops);

        $this->getJson('/api/guidebooks/defaults', $headers)->assertOk()
            ->assertJsonStructure(['data' => ['title', 'content', 'editable']]);

        $created = $this->postJson('/api/guidebooks', [
            'title' => 'Panduan Uji API',
            'content' => ['destination' => 'PANGALENGAN UJI', 'total_seats' => 40],
        ], $headers)->assertCreated()
            ->assertJsonPath('data.content.destination', 'PANGALENGAN UJI')
            ->assertJsonPath('data.content.total_seats', '40');
        $guidebookId = $created->json('data.id');

        $this->getJson('/api/guidebooks', $headers)->assertOk()
            ->assertJsonPath('data.guidebooks.0.id', $guidebookId);
        $this->getJson("/api/guidebooks/{$guidebookId}", $headers)->assertOk();

        $this->putJson("/api/guidebooks/{$guidebookId}", [
            'title' => 'Panduan Uji API Revisi',
            'content' => ['destination' => 'LEMBANG UJI'],
        ], $headers)->assertOk()
            ->assertJsonPath('data.title', 'Panduan Uji API Revisi')
            ->assertJsonPath('data.content.destination', 'LEMBANG UJI');

        // Kursi di luar batas ditolak validasi yang sama dengan web.
        $this->putJson("/api/guidebooks/{$guidebookId}", [
            'title' => 'Panduan Uji API Revisi',
            'content' => ['total_seats' => 9999],
        ], $headers)->assertUnprocessable();

        $this->get("/api/guidebooks/{$guidebookId}/print", $headers)
            ->assertOk()->assertSee('LEMBANG UJI', false);
        $docx = $this->get("/api/guidebooks/{$guidebookId}/docx", $headers)
            ->assertOk();
        $zipPath = $docx->baseResponse->getFile()->getPathname();
        $this->assertStringStartsWith('PK', (string) file_get_contents($zipPath, false, null, 0, 2));

        $this->deleteJson("/api/guidebooks/{$guidebookId}", [], $headers)->assertOk();
        $this->assertDatabaseMissing('guidebooks', ['id' => $guidebookId]);
    }

    public function test_pantau_baca_monitor_kelola_owner_admin(): void
    {
        $trip = Trip::create([
            'name' => 'Trip Pantau Uji', 'destination' => 'Pangalengan',
            'departure_date' => now()->addDays(3)->format('Y-m-d'),
            'price_per_person' => 100000, 'seat_quota' => 40,
        ]);
        $sos = SosAlert::create([
            'user_id' => $this->leader->id, 'trip_id' => $trip->id,
            'status' => 'aktif', 'message' => 'bus mogok uji',
        ]);

        // Marketing memantau (read-only), TL ditolak Pantau.
        $marketing = $this->auth($this->marketing);
        $this->getJson('/api/pantau/data', $marketing)->assertOk()
            ->assertJsonPath('data.can_manage', false)
            ->assertJsonPath('data.sos.0.id', $sos->id);
        $this->getJson('/api/pantau/data', $this->auth($this->leader))
            ->assertForbidden();

        foreach ([$marketing, $this->auth($this->leader)] as $denied) {
            $this->postJson("/api/pantau/sos/{$sos->id}/ack", [], $denied)
                ->assertForbidden();
            $this->postJson("/api/pantau/sos/{$sos->id}/resolve", [], $denied)
                ->assertForbidden();
            $this->postJson('/api/pantau/assign', [
                'trip_id' => $trip->id, 'user_id' => $this->leader->id,
            ], $denied)->assertForbidden();
            $this->postJson('/api/pantau/accounts', [
                'name' => 'Tidak Boleh', 'username' => 'tidakboleh',
                'password' => 'KataSandiUji123', 'password_confirmation' => 'KataSandiUji123',
            ], $denied)->assertForbidden();
            $this->postJson("/api/pantau/profile/{$this->leader->id}", [
                'name' => 'Diganti Paksa',
            ], $denied)->assertForbidden();
        }
        $this->assertSame('aktif', $sos->fresh()->status);
        $this->assertDatabaseMissing('users', ['username' => 'tidakboleh']);

        // Owner + Admin mengelola: ack, resolve, assign, unassign, profil.
        $owner = $this->auth($this->owner);
        $this->getJson('/api/pantau/data', $owner)->assertOk()
            ->assertJsonPath('data.can_manage', true);
        $this->postJson("/api/pantau/sos/{$sos->id}/ack", [], $owner)
            ->assertOk()->assertJsonPath('data.status', 'ditangani');
        $this->assertSame($this->owner->id, $sos->fresh()->acknowledged_by);

        $ops = $this->auth($this->ops);
        $this->postJson("/api/pantau/sos/{$sos->id}/resolve", [], $ops)
            ->assertOk()->assertJsonPath('data.status', 'selesai');
        $this->assertNotNull($sos->fresh()->resolved_at);

        $this->postJson('/api/pantau/assign', [
            'trip_id' => $trip->id, 'user_id' => $this->leader->id,
        ], $ops)->assertOk()->assertJsonPath('data.user_id', $this->leader->id);
        $this->assertTrue($trip->tourLeaders()->where('users.id', $this->leader->id)->exists());
        // Akun bukan tour leader tidak bisa ditugaskan.
        $this->postJson('/api/pantau/assign', [
            'trip_id' => $trip->id, 'user_id' => $this->marketing->id,
        ], $ops)->assertStatus(422);
        $this->deleteJson("/api/pantau/assign/{$trip->id}/{$this->leader->id}", [], $ops)
            ->assertOk();
        $this->assertFalse($trip->tourLeaders()->where('users.id', $this->leader->id)->exists());

        $this->postJson("/api/pantau/profile/{$this->leader->id}", [
            'name' => 'Leader Uji Baru', 'whatsapp' => '081234567890',
            'experience' => 'Guide Pangalengan sejak 2020',
        ], $ops)->assertOk()->assertJsonPath('data.name', 'Leader Uji Baru');
        $this->assertSame('Leader Uji Baru', $this->leader->fresh()->name);
    }

    public function test_buat_akun_api_password_wajib_diketik_admin(): void
    {
        $ops = $this->auth($this->ops);

        // Tanpa password: ditolak, tidak ada password bawaan.
        $this->postJson('/api/pantau/accounts', [
            'name' => 'Budi Uji', 'username' => 'budiuji',
        ], $ops)->assertUnprocessable()->assertJsonValidationErrors('password');

        // Minta password awal bawaan: ditolak eksplisit di API.
        $this->postJson('/api/pantau/accounts', [
            'username' => 'Risman', 'use_initial_password' => true,
        ], $ops)->assertUnprocessable()
            ->assertJsonValidationErrors('use_initial_password');

        // Pola turunan username yang mudah ditebak: ditolak.
        $this->postJson('/api/pantau/accounts', [
            'username' => 'OwnerBarokah',
            'password' => 'OwnerBarokah',
            'password_confirmation' => 'OwnerBarokah',
        ], $ops)->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertDatabaseMissing('users', ['username' => 'OwnerBarokah']);
        $this->assertDatabaseMissing('users', ['username' => 'Risman']);

        // Password diketik admin: dibuat, wajib ganti login pertama.
        $this->postJson('/api/pantau/accounts', [
            'name' => 'Budi Uji', 'username' => 'budiuji',
            'password' => 'KataSandiAwalUji123',
            'password_confirmation' => 'KataSandiAwalUji123',
        ], $ops)->assertCreated()
            ->assertJsonPath('data.username', 'budiuji')
            ->assertJsonPath('data.role', 'tour_leader')
            ->assertJsonPath('data.must_change_password', true);
        $created = User::where('username', 'budiuji')->firstOrFail();
        $this->assertTrue((bool) $created->must_change_password);

        // Duplikat tidak ditimpa.
        $this->postJson('/api/pantau/accounts', [
            'name' => 'Budi Lagi', 'username' => 'BudiUji',
            'password' => 'KataSandiLainUji123',
            'password_confirmation' => 'KataSandiLainUji123',
        ], $ops)->assertUnprocessable()->assertJsonValidationErrors('username');
        $this->assertSame(1, User::whereRaw('LOWER(username) = ?', ['budiuji'])->count());
    }
}
