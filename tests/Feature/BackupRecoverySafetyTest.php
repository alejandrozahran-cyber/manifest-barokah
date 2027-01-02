<?php

namespace Tests\Feature;

use App\Models\AdminNotification;
use App\Models\ApiToken;
use App\Models\DeviceToken;
use App\Models\SosAlert;
use App\Models\TourLeaderReport;
use App\Models\TripExpense;
use App\Models\User;
use App\Support\DatabaseBackup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class BackupRecoverySafetyTest extends TestCase
{
    use RefreshDatabase;

    private string $sandbox;

    private string $originalStorage;

    private string $originalPublic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalStorage = $this->app->storagePath();
        $this->originalPublic = $this->app->publicPath();
        $this->sandbox = sys_get_temp_dir().'/manifest-backup-qa-'.Str::random(16);
        File::ensureDirectoryExists($this->sandbox.'/app/private');
        $this->app->useStoragePath($this->sandbox);
        File::ensureDirectoryExists($this->sandbox.'/public');
        $this->app->usePublicPath($this->sandbox.'/public');
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->originalStorage);
        $this->app->usePublicPath($this->originalPublic);
        File::deleteDirectory($this->sandbox);
        parent::tearDown();
    }

    private function fixture(): array
    {
        $admin = User::factory()->operasional()->create();
        $owner = User::factory()->owner()->create();
        $marketing = User::factory()->marketing()->create();
        $leader = User::factory()->tourLeader()->create();
        $report = TourLeaderReport::create([
            'user_id' => $leader->id,
            'report_date' => now()->toDateString(),
            'trip_name' => 'AUDIT-TEST daily backup',
        ]);
        // Use synthetic private media only.
        $logical = TripExpense::storeReceipt(UploadedFile::fake()->image('audit.png', 30, 30));
        $expense = TripExpense::create([
            'report_id' => $report->id, 'user_id' => $leader->id,
            'description' => 'AUDIT-TEST receipt', 'category' => 'Lainnya',
            'amount' => 10000, 'expense_date' => now()->toDateString(), 'receipt_path' => $logical,
        ]);

        return [$admin, $owner, $marketing, $expense, TripExpense::receiptFileFor($logical)];
    }

    public function test_daily_backup_and_real_restore_preserve_database_private_media_and_checksum(): void
    {
        [$admin, , , $expense, $file] = $this->fixture();
        $hash = hash_file('sha256', $file);
        $avatarPath = 'images/foto-tour-leader/AUDIT-TEST-avatar.png';
        $avatar = public_path($avatarPath);
        File::ensureDirectoryExists(dirname($avatar));
        $avatarUpload = UploadedFile::fake()->image('avatar.png', 25, 25);
        File::put($avatar, File::get($avatarUpload->getPathname()));
        $avatarHash = hash_file('sha256', $avatar);
        $admin->forceFill(['photo_path' => $avatarPath])->save();
        [$token, $plain] = ApiToken::issue($admin);
        $this->postJson('/api/device-token', ['token' => 'audit-backup-'.Str::random(96), 'platform' => 'android'], [
            'Authorization' => 'Bearer '.$plain,
        ])->assertOk();
        $this->assertSame(1, DeviceToken::where('api_token_id', $token->id)->count());
        $result = DatabaseBackup::createScheduled();
        $this->assertTrue($result['complete']);
        $this->assertSame(0, $result['missing_files']);
        $this->assertSame($result['path'], DatabaseBackup::latestComplete());
        $this->assertTrue(DatabaseBackup::verify($result['path']));
        $this->assertTrue(DatabaseBackup::inspect($result['path'])['complete']);
        $this->assertStringNotContainsString('AUDIT-TEST receipt', File::get($result['path']));
        if (DIRECTORY_SEPARATOR === '/') {
            $this->assertSame(0600, fileperms($result['path']) & 0777);
            $this->assertSame(0600, fileperms($result['path'].'.meta.json') & 0777);
        }
        $expense->update(['amount' => 20000]);
        $different = UploadedFile::fake()->image('different.png', 40, 40);
        File::put($file, File::get($different->getPathname()));
        File::delete($avatar);

        DatabaseBackup::restore($result['path']);
        $this->assertSame(10000, $expense->fresh()->amount);
        $this->assertSame($hash, hash_file('sha256', $file));
        $this->assertSame($avatarPath, $admin->fresh()->photo_path);
        $this->assertSame($avatarHash, hash_file('sha256', $avatar));
        $this->assertSame(0, DeviceToken::count());
        $this->assertSame(0, ApiToken::count());
        $this->actingAs($admin)->get('/backups')->assertOk()->assertSee('Tercatat lengkap');
        $this->artisan('backup:health')->assertSuccessful();
    }

    public function test_active_sos_blocks_restore_before_modifying_data(): void
    {
        [, , , $expense] = $this->fixture();
        $path = DatabaseBackup::create();
        $sos = SosAlert::create(['user_id' => $expense->user_id, 'status' => 'aktif']);
        $expense->update(['amount' => 33000]);
        try {
            DatabaseBackup::restore($path);
            $this->fail('Active SOS must block restore.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('SOS', $e->getMessage());
        }
        $this->assertSame('aktif', $sos->fresh()->status);
        $this->assertSame(33000, $expense->fresh()->amount);
    }

    public function test_scheduler_complete_archive_is_successful_and_bad_checksum_fails_health_check(): void
    {
        $this->fixture();
        $this->artisan('backup:scheduled')->assertSuccessful();
        $path = DatabaseBackup::latestComplete();
        $this->assertNotNull($path);
        $this->artisan('backup:health')->assertSuccessful();
        File::append($path, 'tamper');
        $this->assertNull(DatabaseBackup::latestComplete());
        $this->artisan('backup:health')->assertFailed();
    }

    public function test_evening_health_check_notifies_managers_only_and_deduplicates(): void
    {
        [$admin, $owner, $marketing, $expense] = $this->fixture();
        $path = DatabaseBackup::createScheduled()['path'];
        $this->artisan('backup:health', ['--notify' => true])->assertSuccessful();
        $this->assertSame(0, AdminNotification::where('type', 'backup_attention')->count());

        touch($path, now()->subHours(40)->timestamp);
        clearstatcache(true, $path);
        $this->artisan('backup:health')->assertFailed();
        $this->assertSame(0, AdminNotification::where('type', 'backup_attention')->count());
        $this->artisan('backup:health', ['--notify' => true])->assertFailed();
        $this->artisan('backup:health', ['--notify' => true])->assertFailed();
        foreach ([$admin, $owner] as $user) {
            $this->assertSame(1, AdminNotification::where('user_id', $user->id)->where('type', 'backup_attention')->count());
        }
        $this->assertSame(2, AdminNotification::where('type', 'backup_attention')->count());
        $this->assertSame(0, AdminNotification::where('user_id', $marketing->id)->where('type', 'backup_attention')->count());
        $this->assertSame(10000, $expense->fresh()->amount);
        $this->assertFileExists($path);
    }

    public function test_evening_health_check_fails_closed_if_archive_cannot_be_decrypted(): void
    {
        [$admin, , , $expense] = $this->fixture();
        $path = DatabaseBackup::createScheduled()['path'];
        // Archive checksum is still valid, but dry-run cannot authenticate it under a new key.
        $this->assertTrue(DatabaseBackup::verify($path));
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->artisan('backup:health', ['--notify' => true])->assertFailed();
        $this->assertSame(1, AdminNotification::where('user_id', $admin->id)->where('type', 'backup_attention')->count());
        $this->assertSame(10000, $expense->fresh()->amount);
        $this->assertFileExists($path);
    }

    public function test_invalid_media_is_recovery_only_never_complete(): void
    {
        [, , , $expense, $file] = $this->fixture();
        File::put($file, 'invalid synthetic image bytes');

        $result = DatabaseBackup::createScheduled();
        $this->assertFalse($result['complete']);
        $this->assertSame(1, $result['missing_files']);
        $this->assertFalse(DatabaseBackup::inspect($result['path'])['complete']);
        $this->assertSame(10000, $expense->fresh()->amount);
        $this->assertSame('invalid synthetic image bytes', File::get($file));
    }

    public function test_missing_receipt_keeps_partial_encrypted_archive_but_not_a_success_or_default_restore(): void
    {
        [$admin, $owner, $marketing, $expense, $file] = $this->fixture();
        $complete = DatabaseBackup::createScheduled()['path'];
        touch($complete, now()->subDays(60)->timestamp);
        File::delete($file);
        $expense->update(['amount' => 25000]);

        $result = DatabaseBackup::createScheduled();
        $this->assertFalse($result['complete']);
        $this->assertSame(1, $result['missing_files']);
        $this->assertStringContainsString('scheduled-incomplete', basename($result['path']));
        $this->assertTrue(DatabaseBackup::verify($result['path']));
        $this->assertFalse(DatabaseBackup::inspect($result['path'])['complete']);
        $this->assertSame(25000, DatabaseBackup::read($result['path'])['data']['trip_expenses'][0]['amount']);

        // Only a complete archive is eligible for default restore, even if the newest is partial.
        DatabaseBackup::prune(keep: 1);
        $this->assertFileExists($complete);
        $this->assertSame($complete, DatabaseBackup::latestComplete());
        $this->artisan('backup:health')->assertFailed();
        $this->artisan('backup:restore', ['path' => $result['path'], '--dry-run' => true])->assertFailed();
        try {
            DatabaseBackup::restore($result['path']);
            $this->fail('Incomplete archive must not be restored by default.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Cadangan tidak lengkap', $exception->getMessage());
        }
        $this->assertSame(25000, $expense->fresh()->amount);
        $this->assertFileDoesNotExist($file);

        // Scheduled failure is visible to management, deduplicated, and never to Marketing.
        $this->artisan('backup:scheduled')->assertFailed();
        $this->artisan('backup:scheduled')->assertFailed();
        foreach ([$admin, $owner] as $user) {
            $this->assertSame(1, AdminNotification::where('user_id', $user->id)->where('type', 'backup_attention')->count());
        }
        $this->assertSame(0, AdminNotification::where('user_id', $marketing->id)->where('type', 'backup_attention')->count());
        $this->actingAs($admin)->get('/backups')->assertOk()
            ->assertSee('Cadangan lengkap belum tersedia atau lebih dari 36 jam')
            ->assertSee('Cadangan parsial');
    }
}
