<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\InvoiceSigner;
use App\Models\Participant;
use App\Models\SeatMap;
use App\Models\Trip;
use App\Models\User;
use App\Support\Csv;
use App\Support\DatabaseBackup;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Tes perbaikan audit keamanan web (header, upload, denah, backup, dll). */
class AuditSecurityTest extends TestCase
{
    use RefreshDatabase;

    private array $cleanup = [];

    protected function tearDown(): void
    {
        foreach ($this->cleanup as $file) {
            File::delete($file);
            File::delete($file.'.sha256');
            File::delete($file.'.meta.json');
        }
        parent::tearDown();
    }

    private function trip(array $attrs = []): Trip
    {
        return Trip::create(array_merge([
            'name' => 'Open Trip Uji', 'departure_date' => now()->addDays(10)->toDateString(),
            'price_per_person' => 100000, 'seat_quota' => 50,
        ], $attrs));
    }

    public function test_header_keamanan_dan_hsts_hanya_https(): void
    {
        $this->get('/login')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeaderMissing('Strict-Transport-Security');
        $response = $this->get('https://localhost/login');
        $this->assertStringContainsString('max-age=31536000', $response->headers->get('Strict-Transport-Security'));
        $this->assertStringContainsString("frame-ancestors 'self'", $response->headers->get('Content-Security-Policy'));
    }

    public function test_login_web_di_throttle(): void
    {
        User::factory()->create(['username' => 'adminuji', 'password' => Hash::make('rahasia-uji')]);
        for ($i = 0; $i < 10; $i++) {
            $this->post('/login', ['username' => 'adminuji', 'password' => 'salah'])->assertRedirect();
        }
        $this->post('/login', ['username' => 'adminuji', 'password' => 'salah'])->assertStatus(429);
    }

    public function test_ganti_password_mencabut_token_api_dan_tercatat_audit(): void
    {
        $admin = User::factory()->create(['password' => Hash::make('password-lama')]);
        \App\Models\ApiToken::issue($admin);

        $this->actingAs($admin)->put(route('password.update'), [
            'current_password' => 'salah', 'password' => 'password-baru-123',
            'password_confirmation' => 'password-baru-123',
        ])->assertSessionHasErrors('current_password');

        $this->actingAs($admin)->put(route('password.update'), [
            'current_password' => 'password-lama', 'password' => 'password-baru-123',
            'password_confirmation' => 'password-baru-123',
        ])->assertRedirect(route('password.edit'));

        $this->assertTrue(Hash::check('password-baru-123', $admin->fresh()->password));
        $this->assertSame(0, $admin->apiTokens()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'password.changed', 'user_id' => $admin->id]);
        $this->actingAs($admin)->get(route('audit-log.index'))->assertOk()->assertSee('Audit Log');
    }

    public function test_seeder_tidak_menimpa_password_yang_sudah_diganti(): void
    {
        User::create([
            'name' => 'Teh Syifa', 'username' => 'adminsyifa',
            'email' => 'adminsyifa@barokahtour.local', 'password' => Hash::make('sudah-diganti'),
        ]);
        // Akun zahran belum ada: seeder fail-closed butuh password
        // env untuk membuatnya (tidak ada bawaan di repo publik).
        // Akun syifa yang sudah ada tidak butuh env dan tidak ditimpa.
        $envAsli = getenv('ADMIN_ZAHRAN_PASSWORD');
        $_ENV['ADMIN_ZAHRAN_PASSWORD'] = 'password-uji-zahran-bukan-live';
        $_SERVER['ADMIN_ZAHRAN_PASSWORD'] = 'password-uji-zahran-bukan-live';
        putenv('ADMIN_ZAHRAN_PASSWORD=password-uji-zahran-bukan-live');
        try {
            (new DatabaseSeeder)->run();
            (new DatabaseSeeder)->run();
        } finally {
            if ($envAsli === false) {
                unset($_ENV['ADMIN_ZAHRAN_PASSWORD'], $_SERVER['ADMIN_ZAHRAN_PASSWORD']);
                putenv('ADMIN_ZAHRAN_PASSWORD');
            } else {
                $_ENV['ADMIN_ZAHRAN_PASSWORD'] = $envAsli;
                $_SERVER['ADMIN_ZAHRAN_PASSWORD'] = $envAsli;
                putenv('ADMIN_ZAHRAN_PASSWORD='.$envAsli);
            }
        }
        $this->assertTrue(Hash::check('sudah-diganti', User::where('username', 'adminsyifa')->value('password')));
        $this->assertNotNull(User::where('username', 'adminzahran')->first());
    }

    public function test_upload_foto_ekstensi_dari_mime_dan_script_ditolak(): void
    {
        $admin = User::factory()->create();
        // Script menyamar jadi JPG: ditolak.
        $script = UploadedFile::fake()->createWithContent('foto.jpg', "<?php echo 'x';");
        $this->actingAs($admin)->post(route('trips.store'), [
            'name' => 'Trip Jahat', 'departure_date' => now()->addDays(5)->toDateString(),
            'price_per_person' => 1000, 'seat_quota' => 10, 'photo' => $script,
        ])->assertSessionHasErrors('photo');
        $this->assertSame(0, Trip::count());

        // PNG asli bernama .jpg: tersimpan sebagai .png acak (ekstensi
        // dari MIME server). Nama .php ditolak validator Laravel.
        $png = UploadedFile::fake()->image('asli.png', 100, 80);
        $tmp = tempnam(sys_get_temp_dir(), 'upl');
        copy($png->getRealPath(), $tmp);
        $disguised = new UploadedFile($tmp, 'foto.jpg', null, null, true);
        $this->actingAs($admin)->post(route('trips.store'), [
            'name' => 'Trip Aman', 'departure_date' => now()->addDays(5)->toDateString(),
            'price_per_person' => 1000, 'seat_quota' => 10, 'photo' => $disguised,
        ])->assertRedirect();
        $trip = Trip::firstOrFail();
        $this->cleanup[] = public_path($trip->photo_path);
        $this->assertStringEndsWith('.png', $trip->photo_path);
        $this->assertFileExists(public_path($trip->photo_path));
    }

    public function test_tanda_tangan_privat_hanya_url_bertanda_tangan(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin)->post(route('invoice-signers.store'), [
            'name' => 'Penanda Uji', 'signature' => UploadedFile::fake()->image('ttd.png', 200, 80),
        ])->assertRedirect();
        $signer = InvoiceSigner::where('name', 'Penanda Uji')->firstOrFail();
        $this->cleanup[] = storage_path('app/'.$signer->signature_path);
        $this->assertStringStartsWith('private/signatures/', $signer->signature_path);

        // Tanpa tanda tangan URL: ditolak. Dengan URL resmi: tampil.
        $this->get(route('invoice-signers.signature', $signer))->assertStatus(403);
        $this->get($signer->signatureUrl())->assertOk();
    }

    public function test_cors_api_dibatasi_bukan_bintang(): void
    {
        $evil = $this->call('OPTIONS', '/api/trips', [], [], [], [
            'HTTP_ORIGIN' => 'https://situs-jahat.example',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ]);
        $this->assertNotSame('*', $evil->headers->get('Access-Control-Allow-Origin'));
        $this->assertNull($evil->headers->get('Access-Control-Allow-Origin'));

        $ok = $this->call('OPTIONS', '/api/trips', [], [], [], [
            'HTTP_ORIGIN' => 'https://manifest.barokahevent.com',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ]);
        $this->assertSame('https://manifest.barokahevent.com', $ok->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_denah_publik_noindex_no_store_dan_kedaluwarsa(): void
    {
        $trip = $this->trip();
        $participant = $trip->participants()->create([
            'name' => 'Peserta Denah', 'whatsapp' => '081299988877', 'pax' => 1,
        ]);
        $seatMap = SeatMap::forTrip($trip);
        $seatMap->assignSeat(1, ['participant_id' => $participant->id]);
        $this->assertNotNull($seatMap->share_expires_at);

        $this->get(route('seat-maps.public', $seatMap->share_token))
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('noindex, nofollow', false)
            ->assertDontSee('081299988877');
        $cache = $this->get(route('seat-maps.public', $seatMap->share_token))
            ->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cache);

        $seatMap->update(['share_expires_at' => now()->subDay()]);
        $this->get(route('seat-maps.public', $seatMap->share_token))->assertStatus(410);
    }

    public function test_backup_checksum_tabel_lengkap_tanpa_password_dan_bisa_restore_json(): void
    {
        $admin = User::factory()->create();
        $trip = $this->trip();
        $participant = $trip->participants()->create([
            'name' => 'Peserta Backup', 'whatsapp' => '081200011122', 'pax' => 2,
        ]);
        $participant->payments()->create(['amount' => 50000, 'paid_at' => now()->toDateString()]);

        $path = DatabaseBackup::create();
        $this->cleanup[] = $path;
        $this->assertTrue(DatabaseBackup::verify($path));
        $this->assertFileExists($path.'.meta.json');

        // Backup terenkripsi APP_KEY: dibaca lewat DatabaseBackup::read.
        $json = DatabaseBackup::read($path);
        foreach (['users', 'trips', 'participants', 'payments', 'invoice_settings', 'seat_maps', 'audit_logs'] as $table) {
            $this->assertArrayHasKey($table, $json['data'], "tabel $table ikut dibackup");
        }
        $this->assertArrayNotHasKey('password', $json['data']['users'][0]);
        $this->assertArrayNotHasKey('api_tokens', $json['data']);

        // Restore terprogram: ubah data, pulihkan dari backup.
        $participant->update(['name' => 'Nama Diubah']);
        $result = DatabaseBackup::restore($path);
        $this->assertGreaterThan(0, $result['tables']['participants']);
        $this->assertSame('Peserta Backup', Participant::first()->name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'backup.restored']);
    }

    public function test_csv_anti_formula_injection(): void
    {
        $this->assertSame("'=SUM(A1:A2)", Csv::cell('=SUM(A1:A2)'));
        $this->assertSame("'+62812", Csv::cell('+62812'));
        $this->assertSame("'-2+3", Csv::cell('-2+3'));
        $this->assertSame("'@cmd", Csv::cell('@cmd'));
        $this->assertSame("'  =cmd", Csv::cell('  =cmd'));
        $this->assertSame('Nama Biasa', Csv::cell('Nama Biasa'));
        $this->assertSame(-5000, Csv::cell(-5000));
    }

    public function test_import_api_batas_1000_baris(): void
    {
        $admin = User::factory()->create();
        [, $token] = \App\Models\ApiToken::issue($admin);
        $trip = $this->trip();
        $rows = array_map(fn ($i) => ['name' => 'P'.$i, 'whatsapp' => '0812000'.str_pad($i, 5, '0', STR_PAD_LEFT)], range(1, 1001));
        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->postJson('/api/import', ['trip_id' => $trip->id, 'rows' => $rows])
            ->assertStatus(422);
        $this->assertSame(0, Participant::count());
    }

    public function test_audit_log_pembayaran_dan_refund(): void
    {
        $admin = User::factory()->create();
        $trip = $this->trip();
        $participant = $trip->participants()->create([
            'name' => 'Peserta Audit', 'whatsapp' => '081200033344', 'pax' => 1,
        ]);
        $this->actingAs($admin)->post(route('payments.payOff', $participant))->assertRedirect();
        $this->actingAs($admin)->post(route('participants.refund', $participant), [
            'refund_amount' => 10000,
        ])->assertRedirect();
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.pay_off']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'participant.refund']);
        $this->assertGreaterThanOrEqual(2, AuditLog::count());
    }

    public function test_daftar_trip_pagination_dan_agregat(): void
    {
        $admin = User::factory()->create();
        for ($i = 0; $i < 25; $i++) {
            $this->trip(['name' => 'Trip '.$i]);
        }
        $trip = Trip::first();
        $p = $trip->participants()->create(['name' => 'P', 'whatsapp' => '0812', 'pax' => 2]);
        $p->payments()->create(['amount' => 150000, 'paid_at' => now()->toDateString()]);

        $this->actingAs($admin)->get(route('trips.index'))
            ->assertOk()->assertSee('Trip 0')->assertDontSee('Trip 24');
        $this->actingAs($admin)->get(route('trips.index', ['page' => 2]))
            ->assertOk()->assertSee('Trip 24');
        $this->actingAs($admin)->get(route('trips.show', $trip))
            ->assertOk()->assertSee('Rp150.000');
    }
}
