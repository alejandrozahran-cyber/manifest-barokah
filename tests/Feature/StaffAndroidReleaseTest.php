<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\StaffAndroidRelease;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StaffAndroidReleaseTest extends TestCase
{
    use RefreshDatabase;

    private string $directory;

    private string $file;

    // Hanya fixture sintetis untuk mengetes pengiriman byte (bukan APK sungguhan).
    private const FIXTURE = "PK\x03\x04file-apk-uji-sintetis";

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $directory = tempnam(dirname(base_path()), 'staff-apk-test-');
        $this->assertNotFalse($directory);
        unlink($directory);
        mkdir($directory, 0700);
        $this->directory = $directory;
        $this->file = $directory.DIRECTORY_SEPARATOR.'my-team-barokah-14.apk';
        file_put_contents($this->file, self::FIXTURE);
        chmod($this->file, 0600);

        config([
            'staff_android.enabled' => true,
            'staff_android.directory' => $this->directory,
            'staff_android.version' => '1.8.3',
            'staff_android.version_code' => '14',
            'staff_android.size' => (string) strlen(self::FIXTURE),
            'staff_android.sha256' => hash('sha256', self::FIXTURE),
            'staff_android.signer_sha256' => hash('sha256', 'sertifikat uji sintetis'),
            'staff_android.commit' => sha1('commit uji sintetis'),
        ]);
    }

    protected function tearDown(): void
    {
        if (isset($this->directory) && is_dir($this->directory)) {
            // Folder temp unik milik tes ini sendiri; tidak mengikuti symlink.
            foreach (glob($this->directory.DIRECTORY_SEPARATOR.'*') ?: [] as $path) {
                if (is_file($path) || is_link($path)) {
                    unlink($path);
                }
            }
            rmdir($this->directory);
        }
        parent::tearDown();
    }

    public static function roles(): array
    {
        return [
            'Admin' => [User::ROLE_OPERASIONAL],
            'Marketing' => [User::ROLE_MARKETING],
            'Tour Leader' => [User::ROLE_TOUR_LEADER],
            'Owner' => [User::ROLE_OWNER],
        ];
    }

    #[DataProvider('roles')]
    public function test_setiap_role_staf_dapat_membuka_settings_dan_unduh(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $this->actingAs($user)->get('/settings')->assertOk()
            ->assertSee('Download Aplikasi Android')
            ->assertSee(route('staff-android.index'), false);

        $page = $this->get(route('staff-android.index'))->assertOk()
            ->assertSee('Versi 1.8.3')
            ->assertSee('Build 14')
            ->assertSee('Jangan uninstall')
            ->assertSee(route('staff-android.download'), false)
            ->assertDontSee($this->directory)
            ->assertDontSee('github.com', false);
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));

        $download = $this->get(route('staff-android.download'))
            ->assertOk()
            ->assertDownload('My-Team-Barokah-1.8.3-14.apk')
            ->assertHeader('Content-Type', 'application/vnd.android.package-archive')
            ->assertHeader('Content-Length', (string) strlen(self::FIXTURE))
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Accept-Ranges', 'none')
            ->assertHeader('Pragma', 'no-cache');
        $this->assertStringContainsString('no-store', $download->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $download->headers->get('Cache-Control'));
        $this->assertSame(self::FIXTURE, $download->streamedContent());
    }

    public function test_tamu_dan_role_tidak_valid_tidak_boleh_unduh(): void
    {
        foreach (['staff-android.index', 'staff-android.download'] as $name) {
            $guest = $this->get(route($name))->assertRedirect(route('login'));
            $this->assertStringContainsString('no-store', $guest->headers->get('Cache-Control'));
            $this->getJson(route($name))->assertUnauthorized();
        }

        $this->actingAs(User::factory()->create(['role' => 'bukan-staf']));
        foreach (['staff-android.index', 'staff-android.download'] as $name) {
            $denied = $this->get(route($name))->assertForbidden();
            $this->assertStringContainsString('no-store', $denied->headers->get('Cache-Control'));
            $this->assertFalse($denied->headers->has('Content-Disposition'));
        }
    }

    public function test_password_awal_belum_diganti_memblokir_halaman_dan_unduh(): void
    {
        $this->actingAs(User::factory()->tourLeader()->create(['must_change_password' => true]));
        foreach (['staff-android.index', 'staff-android.download'] as $name) {
            $this->get(route($name))->assertRedirect(route('password.edit'));
            $this->getJson(route($name))->assertForbidden();
        }
    }

    public function test_role_dicabut_setelah_page_dibuka_maka_unduh_ditolak(): void
    {
        $user = User::factory()->marketing()->create();
        $this->actingAs($user)->get(route('staff-android.index'))->assertOk();
        $user->forceFill(['role' => ''])->save();
        $this->get(route('staff-android.download'))->assertForbidden();
    }

    private function assertUnavailable(): void
    {
        $this->actingAs(User::factory()->operasional()->create());
        $page = $this->get(route('staff-android.index'))->assertOk()
            ->assertSee('Belum tersedia untuk staf')
            ->assertDontSee(route('staff-android.download'), false)
            ->assertDontSee($this->directory)
            ->assertDontSee('STAFF_ANDROID');
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));

        $download = $this->get(route('staff-android.download'))->assertNotFound()
            ->assertSee('Belum tersedia untuk staf')
            ->assertDontSee($this->directory)
            ->assertDontSee('STAFF_ANDROID');
        $this->assertFalse($download->headers->has('Content-Disposition'));
        $this->assertStringContainsString('no-store', $download->headers->get('Cache-Control'));
    }

    public function test_released_disabled_meski_file_dan_metadata_lengkap(): void
    {
        config(['staff_android.enabled' => false]);
        $this->assertUnavailable();
    }

    public function test_apk_hilang_tidak_memberi_tombol_download(): void
    {
        unlink($this->file);
        $this->assertUnavailable();
    }

    public static function invalidMetadata(): array
    {
        return [
            'version invalid' => ['version', '../bukan-versi'],
            'build traversal' => ['version_code', '../secret'],
            'build overflow' => ['version_code', '2100000001'],
            'digest hilang' => ['sha256', ''],
            'digest salah' => ['sha256', str_repeat('0', 64)],
            'ukuran berbeda' => ['size', '4'],
            'ukuran terlalu besar' => ['size', '209715201'],
            'signer hilang' => ['signer_sha256', ''],
            'commit tidak valid' => ['commit', 'main'],
            'direktori hilang' => ['directory', ''],
        ];
    }

    #[DataProvider('invalidMetadata')]
    public function test_metadata_tidak_terverifikasi_memblokir_unduhan(string $name, string $value): void
    {
        config(['staff_android.'.$name => $value]);
        $this->assertUnavailable();
    }

    public function test_apk_dirubah_ukuran_sama_tidak_boleh_diunduh(): void
    {
        file_put_contents($this->file, substr(self::FIXTURE, 0, -1).'!');
        $this->assertUnavailable();
    }

    public function test_header_bukan_zip_ditolak_meski_hash_dan_ukuran_cocok(): void
    {
        $bytes = 'not-an-apk';
        file_put_contents($this->file, $bytes);
        config(['staff_android.sha256' => hash('sha256', $bytes), 'staff_android.size' => strlen($bytes)]);
        $this->assertUnavailable();
    }

    public function test_path_dengan_traversal_dan_webroot_bukan_folder_privat(): void
    {
        config(['staff_android.directory' => $this->directory.DIRECTORY_SEPARATOR.'..'.DIRECTORY_SEPARATOR.basename($this->directory)]);
        $this->assertUnavailable();
        config(['staff_android.directory' => public_path()]);
        $this->assertUnavailable();
        config(['staff_android.directory' => base_path('storage')]);
        $this->assertUnavailable();
    }

    public function test_symlink_dan_hardlink_apk_ditolak(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('Symlink pada Windows memerlukan hak khusus.');
        }

        $target = $this->directory.'/lain.apk';
        rename($this->file, $target);
        symlink($target, $this->file);
        $this->assertUnavailable();
        unlink($this->file);
        link($target, $this->file);
        $this->assertUnavailable();
    }

    public function test_symlink_direktori_privat_ditolak(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('Symlink pada Windows memerlukan hak khusus.');
        }

        $link = $this->directory.'-link';
        symlink($this->directory, $link);
        try {
            config(['staff_android.directory' => $link]);
            $this->assertUnavailable();
        } finally {
            unlink($link);
        }
    }

    public function test_folder_atau_apk_tidak_privat_ditolak(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('Mode POSIX hanya diuji pada Linux.');
        }

        chmod($this->file, 0644);
        $this->assertUnavailable();
        chmod($this->file, 0600);
        chmod($this->directory, 0755);
        $this->assertUnavailable();
    }

    public function test_nama_file_dan_range_bukan_parameter_unduh(): void
    {
        $this->actingAs(User::factory()->owner()->create());
        $download = $this->get('/aplikasi-android/unduh?file=../../.env', ['Range' => 'bytes=0-1'])
            ->assertOk()->assertDownload('My-Team-Barokah-1.8.3-14.apk')
            ->assertHeader('Accept-Ranges', 'none');
        $this->assertSame(self::FIXTURE, $download->streamedContent());
        $this->get('/aplikasi-android/unduh/some.apk')->assertNotFound();
        $this->call('HEAD', route('staff-android.download'))->assertOk()
            ->assertHeader('Content-Length', (string) strlen(self::FIXTURE));
    }

    public function test_snapshot_byte_tidak_ikut_berubah_setelah_verifikasi(): void
    {
        $artifact = (new StaffAndroidRelease)->verified(true);
        $this->assertNotNull($artifact);
        file_put_contents($this->file, substr(self::FIXTURE, 0, -1).'!');
        try {
            $this->assertSame(self::FIXTURE, stream_get_contents($artifact['stream']));
            $this->assertSame([], glob($this->directory.'/.download-*'));
            $this->assertNull((new StaffAndroidRelease)->verified(true));
        } finally {
            fclose($artifact['stream']);
        }
    }

    public function test_throttle_unduh_per_akun_bukan_ip(): void
    {
        $this->actingAs(User::factory()->owner()->create());
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->get(route('staff-android.download'))->assertOk()->streamedContent();
        }
        $limited = $this->get(route('staff-android.download'))->assertStatus(429);
        $this->assertStringContainsString('no-store', $limited->headers->get('Cache-Control'));

        $this->actingAs(User::factory()->marketing()->create())
            ->get(route('staff-android.download'))->assertOk()->streamedContent();
    }
}
