<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\ContentItem;
use App\Models\IdempotencyKey;
use App\Models\Participant;
use App\Models\Trip;
use App\Models\User;
use App\Support\WeeklyStrategy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Perbaikan backend/API misc 26 Des 2026: platform YouTube,
 * destination trip, idempotency sensitif, token lama fail-closed,
 * throttle ganti password, session import web sekali pakai.
 */
class AuditMiscBackend20261226Test extends TestCase
{
    use RefreshDatabase;

    private function auth(string $plain, ?string $key = null): array
    {
        $headers = ['Authorization' => 'Bearer '.$plain];
        if ($key !== null) {
            $headers['Idempotency-Key'] = $key;
        }

        return $headers;
    }

    private function tripPayload(array $extra = []): array
    {
        return array_merge([
            'name' => 'Open Trip Uji',
            'departure_date' => now()->addDays(30)->toDateString(),
            'price_per_person' => 100000,
            'seat_quota' => 20,
        ], $extra);
    }

    public function test_youtube_diterima_platform_url_follower_dan_strategi(): void
    {
        $admin = User::factory()->marketing()->create();
        [, $plain] = ApiToken::issue($admin);

        $this->withHeaders($this->auth($plain))->postJson('/api/marketing/contents', [
            'title' => 'Shorts Dufan', 'platform' => 'YouTube', 'format' => 'Video',
            'status' => 'posted', 'posted_at' => now()->toDateTimeString(),
            'post_url' => 'https://www.youtube.com/shorts/contoh123',
        ])->assertCreated()
            ->assertJsonPath('data.platform', 'YouTube')
            ->assertJsonPath('data.post_url', 'https://www.youtube.com/shorts/contoh123');
        $this->assertDatabaseHas('content_items', ['platform' => 'YouTube']);

        // URL bila diisi tetap wajib URL valid.
        $this->withHeaders($this->auth($plain))->postJson('/api/marketing/contents', [
            'title' => 'URL Rusak', 'platform' => 'YouTube', 'format' => 'Video',
            'status' => 'draft', 'post_url' => 'bukan-url',
        ])->assertUnprocessable()->assertJsonValidationErrors(['post_url']);

        $this->withHeaders($this->auth($plain))->postJson('/api/marketing/followers', [
            'platform' => 'YouTube', 'followers' => 1234,
            'recorded_at' => now()->toDateString(),
        ])->assertCreated()->assertJsonPath('data.platform', 'YouTube');

        $this->withHeaders($this->auth($plain))
            ->getJson('/api/marketing/contents?platform=YouTube')
            ->assertOk()->assertJsonPath('data.0.platform', 'YouTube');

        // Strategi mingguan tidak boleh error untuk platform baru.
        $yt = collect(WeeklyStrategy::build()['best_times'])
            ->firstWhere('platform', 'YouTube');
        $this->assertNotNull($yt);
        $this->assertNotEmpty($yt['windows']);
        $this->assertContains('YouTube', ContentItem::PLATFORMS);
    }

    public function test_destination_trip_tersimpan_api_dan_web(): void
    {
        $admin = User::factory()->create();
        [, $plain] = ApiToken::issue($admin);

        $created = $this->withHeaders($this->auth($plain))->postJson('/api/trips',
            $this->tripPayload(['destination' => 'Pangalengan, Bandung']))
            ->assertCreated()
            ->assertJsonPath('data.destination', 'Pangalengan, Bandung');
        $tripId = $created->json('data.id');
        $this->assertDatabaseHas('trips', [
            'id' => $tripId, 'destination' => 'Pangalengan, Bandung',
        ]);

        $this->withHeaders($this->auth($plain))->putJson("/api/trips/{$tripId}", [
            'destination' => 'Dieng, Wonosobo',
        ])->assertOk()->assertJsonPath('data.destination', 'Dieng, Wonosobo');

        $this->withHeaders($this->auth($plain))->getJson('/api/trips')
            ->assertOk()->assertJsonPath('data.0.destination', 'Dieng, Wonosobo');

        // Dikirim null (Flutter saat field kosong) = dikosongkan.
        $this->withHeaders($this->auth($plain))->putJson("/api/trips/{$tripId}", [
            'destination' => null,
        ])->assertOk()->assertJsonPath('data.destination', null);
        $this->assertNull(Trip::findOrFail($tripId)->destination);

        $this->withHeaders($this->auth($plain))->postJson('/api/trips',
            $this->tripPayload(['destination' => str_repeat('a', 256)]))
            ->assertUnprocessable()->assertJsonValidationErrors(['destination']);

        // Web: form trip menyimpan + menampilkan tujuan.
        $this->actingAs($admin)->post(route('trips.store'),
            $this->tripPayload(['name' => 'Trip Web', 'destination' => 'Lembang']))
            ->assertRedirect();
        $webTrip = Trip::where('name', 'Trip Web')->firstOrFail();
        $this->assertSame('Lembang', $webTrip->destination);
        $this->actingAs($admin)->get(route('trips.edit', $webTrip))
            ->assertOk()->assertSee('value="Lembang"', false);
        $this->actingAs($admin)->get(route('trips.show', $webTrip))
            ->assertOk()->assertSee('Tujuan: Lembang');
    }

    public function test_idempotency_tidak_menyimpan_password_auth(): void
    {
        $admin = User::factory()->create(['password' => Hash::make('password-lama')]);
        [, $plain] = ApiToken::issue($admin);

        // Baris lama scope change-password (hash sensitif sebelum
        // perbaikan) harus ikut dibersihkan, bukan menunggu pruning.
        IdempotencyKey::create([
            'user_id' => $admin->id, 'scope' => 'api:POST:api.changePassword',
            'key' => 'kunci-lama', 'request_hash' => hash('sha256', 'password-lama'),
            'response_status' => 200, 'response_body' => '{"ok":true}',
        ]);

        $this->withHeaders($this->auth($plain, 'ganti-password-1'))
            ->postJson('/api/change-password', [
                'current_password' => 'password-lama',
                'password' => 'password-baru-123',
                'password_confirmation' => 'password-baru-123',
            ])->assertOk();
        $this->assertSame(0, IdempotencyKey::count());

        // Request ber-field password* ke endpoint lain pun tidak
        // meninggalkan hash/body tersimpan.
        [, $plain2] = ApiToken::issue($admin->fresh());
        $this->withHeaders($this->auth($plain2, 'trip-password-1'))
            ->postJson('/api/trips', $this->tripPayload([
                'password' => 'jangan-disimpan',
            ]))->assertCreated();
        $this->assertSame(0, IdempotencyKey::count());
    }

    public function test_token_lama_tanpa_abilities_atau_expiry_ditolak_token_baru_jalan(): void
    {
        $admin = User::factory()->create();
        $buat = fn (string $plain, mixed $abilities, mixed $expiresAt) => ApiToken::create([
            'user_id' => $admin->id, 'name' => 'Token Uji',
            'token_hash' => hash('sha256', $plain),
            'abilities' => $abilities, 'expires_at' => $expiresAt,
        ]);

        $tanpaAbilities = $buat('bm_lama_tanpa_abilities', null, now()->addDays(10));
        $abilitiesKosong = $buat('bm_lama_abilities_kosong', [], now()->addDays(10));
        $tanpaExpiry = $buat('bm_lama_tanpa_expiry', ApiToken::ABILITIES, null);

        $this->assertFalse($tanpaAbilities->can('manifest:admin'));
        $this->assertFalse($abilitiesKosong->can('manifest:admin'));
        $this->assertNull(ApiToken::findByPlainText('bm_lama_tanpa_expiry'));

        foreach (['bm_lama_tanpa_abilities', 'bm_lama_abilities_kosong', 'bm_lama_tanpa_expiry'] as $plain) {
            $this->withHeaders($this->auth($plain))->getJson('/api/me')
                ->assertUnauthorized();
        }

        // Token baru hasil login/issue tetap jalan.
        [$tokenBaru, $plainBaru] = ApiToken::issue($admin);
        $this->assertSame(ApiToken::ABILITIES, $tokenBaru->abilities);
        $this->assertNotNull($tokenBaru->expires_at);
        $this->withHeaders($this->auth($plainBaru))->getJson('/api/me')->assertOk();

        // Daftar token melaporkan token tanpa expiry sebagai kedaluwarsa.
        $daftar = $this->withHeaders($this->auth($plainBaru))
            ->getJson('/api/tokens')->assertOk()->json('data');
        $lama = collect($daftar)->firstWhere('id', $tanpaExpiry->id);
        $this->assertTrue($lama['is_expired']);
    }

    public function test_ganti_password_api_dan_web_di_throttle(): void
    {
        $admin = User::factory()->create(['password' => Hash::make('password-lama')]);
        [, $plain] = ApiToken::issue($admin);
        $salah = [
            'current_password' => 'salah-terus',
            'password' => 'password-baru-123',
            'password_confirmation' => 'password-baru-123',
        ];

        for ($i = 0; $i < 5; $i++) {
            $this->withHeaders($this->auth($plain))
                ->postJson('/api/change-password', $salah)->assertUnprocessable();
        }
        $this->withHeaders($this->auth($plain))
            ->postJson('/api/change-password', $salah)->assertStatus(429);

    }

    public function test_ganti_password_web_di_throttle(): void
    {
        $web = User::factory()->create(['password' => Hash::make('password-lama')]);
        $salah = [
            'current_password' => 'salah-terus',
            'password' => 'password-baru-123',
            'password_confirmation' => 'password-baru-123',
        ];
        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($web)->put(route('password.update'), $salah)
                ->assertSessionHasErrors('current_password');
        }
        $this->actingAs($web)->put(route('password.update'), $salah)
            ->assertStatus(429);
    }

    public function test_import_web_wajib_preview_dan_session_sekali_pakai(): void
    {
        $admin = User::factory()->create();
        $trip = Trip::create($this->tripPayload());

        // Kunci session lama tanpa preview tidak bisa diimpor.
        $this->actingAs($admin)
            ->withSession(['import_rows_'.$trip->id => [
                ['name' => 'Penyusup', 'whatsapp' => '081111111111', 'pax' => 1],
            ]])
            ->post(route('participants.import.store', $trip))
            ->assertRedirect(route('trips.show', $trip))
            ->assertSessionHas('error');
        $this->assertSame(0, Participant::count());
        $this->assertFalse(session()->has('import_rows_'.$trip->id));

        $csv = "nama,whatsapp,jumlah,titik_kumpul,sumber_lead\n"
            ."Baru Satu,081111111111,1,Sukaraja,TikTok\n";
        $preview = $this->actingAs($admin)->post(
            route('participants.import.preview', $trip),
            ['file' => UploadedFile::fake()->createWithContent('peserta.csv', $csv)]
        )->assertOk();
        $this->assertSame(1, preg_match(
            '/name="preview_token" value="([A-Za-z0-9]{32})"/',
            $preview->getContent(), $m));
        $token = $m[1];
        $this->assertFalse(session()->has('import_rows_'.$trip->id));

        $this->actingAs($admin)->post(route('participants.import.store', $trip), [
            'preview_token' => $token,
        ])->assertRedirect(route('trips.show', $trip))
            ->assertSessionHas('success');
        $this->assertSame(1, Participant::count());
        $this->assertFalse(session()->has('import_rows_'.$trip->id.'_'.$token));
        $this->assertFalse(session()->has('import_rows_'.$trip->id));

        // Token yang sama tidak bisa impor ulang tanpa preview baru.
        $this->actingAs($admin)->post(route('participants.import.store', $trip), [
            'preview_token' => $token,
        ])->assertRedirect(route('trips.show', $trip))
            ->assertSessionHas('error');
        $this->assertSame(1, Participant::count());
    }
}
