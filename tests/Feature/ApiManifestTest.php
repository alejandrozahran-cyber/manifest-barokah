<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Tes API Barokah Manifest untuk aplikasi Flutter (role operasional).
 * Database testing terpisah (:memory:) — data contoh di sini tidak pernah
 * masuk database utama.
 */
class ApiManifestTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create([
            'email' => 'admin@barokah.test',
            'password' => Hash::make('password-admin-uji'),
        ]);
    }

    private function loginToken(): string
    {
        $response = $this->postJson('/api/login', [
            'email' => 'admin@barokah.test',
            'password' => 'password-admin-uji',
        ]);
        $response->assertOk()->assertJsonStructure(['token', 'token_type', 'user' => ['id', 'name', 'email', 'role']]);
        $this->assertSame('operasional', $response->json('user.role'));

        return $response->json('token');
    }

    private function auth(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_login_salah_ditolak_dan_tanpa_token_401(): void
    {
        $this->postJson('/api/login', [
            'email' => 'admin@barokah.test',
            'password' => 'password-salah',
        ])->assertUnauthorized();

        $this->postJson('/api/login', [
            'email' => 'tidak-ada@barokah.test',
            'password' => 'password-admin-uji',
        ])->assertUnauthorized();

        $this->getJson('/api/trips')->assertUnauthorized();
        $this->getJson('/api/reminders')->assertUnauthorized();
        $this->postJson('/api/backup')->assertUnauthorized();
        $this->withHeaders($this->auth('token-ngawur'))->getJson('/api/trips')->assertUnauthorized();

        // Token hanya tersimpan sebagai hash, bukan teks asli.
        $token = $this->loginToken();
        $stored = ApiToken::first();
        $this->assertNotSame($token, $stored->token_hash);
        $this->assertSame(hash('sha256', $token), $stored->token_hash);
    }

    public function test_logout_menonaktifkan_token(): void
    {
        $token = $this->loginToken();
        $this->withHeaders($this->auth($token))->getJson('/api/me')
            ->assertOk()->assertJsonPath('data.email', 'admin@barokah.test');

        $this->withHeaders($this->auth($token))->postJson('/api/logout')->assertOk();
        $this->withHeaders($this->auth($token))->getJson('/api/trips')->assertUnauthorized();
    }

    public function test_trips_dan_peserta(): void
    {
        $token = $this->loginToken();

        $this->withHeaders($this->auth($token))->postJson('/api/trips', [
            'name' => 'Open Trip Dufan Ancol',
            'departure_date' => '2027-01-17',
            'price_per_person' => 345000,
            'seat_quota' => 50,
        ])->assertCreated()->assertJsonPath('data.seats_left', 50);

        $trip = Trip::first();
        $this->withHeaders($this->auth($token))
            ->postJson("/api/trips/{$trip->id}/participants", [
                'name' => 'Peserta Uji',
                'whatsapp' => '081234567890',
                'pax' => 2,
                'meeting_point' => 'Bundaran Sukaraja',
                'lead_source' => 'Instagram',
            ])->assertCreated()
            ->assertJsonPath('data.status', 'Belum DP')
            ->assertJsonPath('data.total_due', 690000)
            ->assertJsonPath('data.balance', 690000);

        $this->withHeaders($this->auth($token))->getJson('/api/trips')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Open Trip Dufan Ancol')
            ->assertJsonPath('data.0.seats_taken', 2)
            ->assertJsonPath('data.0.seats_left', 48)
            ->assertJsonPath('data.0.money_outstanding', 690000);

        $this->withHeaders($this->auth($token))
            ->getJson("/api/trips/{$trip->id}/participants")
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Peserta Uji')
            ->assertJsonPath('data.0.lead_source', 'Instagram');
    }

    public function test_pembayaran(): void
    {
        $token = $this->loginToken();
        $trip = Trip::create([
            'name' => 'Open Trip Dufan Ancol',
            'departure_date' => '2027-01-17',
            'price_per_person' => 345000,
            'seat_quota' => 50,
        ]);
        $participant = $trip->participants()->create([
            'name' => 'Peserta Uji', 'whatsapp' => '081234567890', 'pax' => 2,
        ]);

        $this->withHeaders($this->auth($token))
            ->postJson("/api/participants/{$participant->id}/payments", [
                'amount' => 200000, 'method' => 'Transfer',
            ])->assertCreated()
            ->assertJsonPath('participant.status', 'Sudah DP')
            ->assertJsonPath('participant.balance', 490000)
            ->assertJsonMissingPath('participant.checked_in_at');

        $this->withHeaders($this->auth($token))
            ->postJson("/api/participants/{$participant->id}/payments", [
                'amount' => 490000, 'paid_at' => now()->toDateString(),
            ])->assertCreated()
            ->assertJsonPath('participant.status', 'Lunas')
            ->assertJsonPath('participant.balance', 0);

        // Pembayaran tidak valid ditolak.
        $this->withHeaders($this->auth($token))
            ->postJson("/api/participants/{$participant->id}/payments", ['amount' => 0])
            ->assertUnprocessable();

        // Fitur check-in hari H sudah dihapus dari API.
        $this->withHeaders($this->auth($token))
            ->postJson("/api/participants/{$participant->id}/check-in", ['checked_in' => true])
            ->assertNotFound();
    }

    public function test_reminders_dan_laporan_sumber_lead(): void
    {
        $token = $this->loginToken();
        $trip = Trip::create([
            'name' => 'Trip Dekat',
            'departure_date' => now()->addDays(2)->toDateString(),
            'price_per_person' => 100000,
            'seat_quota' => 10,
        ]);
        $belumLunas = $trip->participants()->create([
            'name' => 'Belum Lunas', 'whatsapp' => '081200000001', 'pax' => 1,
            'lead_source' => 'TikTok',
        ]);
        $lunas = $trip->participants()->create([
            'name' => 'Sudah Lunas', 'whatsapp' => '081200000002', 'pax' => 3,
            'lead_source' => 'Instagram',
        ]);
        $lunas->payments()->create(['amount' => 300000, 'paid_at' => now()->toDateString()]);

        $this->withHeaders($this->auth($token))->getJson('/api/reminders')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.bucket', 'H-2')
            ->assertJsonPath('data.0.days_left', 2)
            ->assertJsonPath('data.0.billing_link', fn ($v) => str_contains(urldecode($v), 'Keberangkatan tinggal 2 hari lagi (H-2)'))
            ->assertJsonPath('data.0.participant.id', $belumLunas->id)
            ->assertJsonPath('data.0.balance', 100000);

        $response = $this->withHeaders($this->auth($token))
            ->getJson('/api/reports/lead-sources')->assertOk();
        $bySource = collect($response->json('data'))->keyBy('source');
        $this->assertSame(1, $bySource['Instagram']['participants_count']);
        $this->assertSame(3, $bySource['Instagram']['pax']);
        $this->assertSame(300000, $bySource['Instagram']['money_in']);
        $this->assertSame(1, $bySource['TikTok']['participants_count']);
        $this->assertSame(0, $bySource['Facebook']['participants_count']);
    }

    public function test_import_csv_dan_json_anti_duplikat(): void
    {
        $token = $this->loginToken();
        $trip = Trip::create([
            'name' => 'Open Trip Dufan Ancol',
            'departure_date' => '2027-01-17',
            'price_per_person' => 345000,
            'seat_quota' => 50,
        ]);

        $csv = "nama,whatsapp,jumlah,titik_kumpul,sumber_lead\n"
            ."Peserta Satu,081200000001,2,Bundaran Sukaraja,Instagram\n"
            ."peserta  satu,6281200000001,1,Toserba Slamet,TikTok\n"
            ."Peserta Keluarga,6281200000001,1,Toserba Slamet,TikTok\n"
            ."Peserta Rusak,123,1,,Lainnya\n";
        $file = UploadedFile::fake()->createWithContent('peserta.csv', $csv);

        $this->withHeaders($this->auth($token))
            ->post('/api/import', ['trip_id' => $trip->id, 'file' => $file], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.imported', 2)
            ->assertJsonPath('data.skipped', 2);
        $this->assertSame(2, $trip->participants()->count());
        $this->assertDatabaseHas('participants', ['trip_id' => $trip->id, 'name' => 'Peserta Keluarga']);

        $this->withHeaders($this->auth($token))->postJson('/api/import', [
            'trip_id' => $trip->id,
            'rows' => [[
                'name' => 'Peserta JSON', 'whatsapp' => '081200000009', 'pax' => 1,
                'lead_source' => 'WhatsApp',
            ]],
        ])->assertCreated()->assertJsonPath('data.imported', 1);

        $this->assertSame(3, $trip->participants()->count());
    }

    public function test_backup_membuat_file_di_server(): void
    {
        $token = $this->loginToken();
        $response = $this->withHeaders($this->auth($token))->postJson('/api/backup')
            ->assertCreated()
            ->assertJsonStructure(['data' => ['name', 'size', 'created_at']]);

        $path = storage_path('app/backups/'.$response->json('data.name'));
        $this->assertFileExists($path);
        @unlink($path); // bersihkan file backup hasil tes
    }
}
