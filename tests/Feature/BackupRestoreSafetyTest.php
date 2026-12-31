<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\InvoiceSigner;
use App\Models\TourLeaderReport;
use App\Models\TripExpense;
use App\Models\User;
use App\Support\DatabaseBackup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class BackupRestoreSafetyTest extends TestCase
{
    use RefreshDatabase;

    private function imageBytes(string $name, int $size): string
    {
        $file = UploadedFile::fake()->image($name, $size, $size);

        return File::get($file->getPathname());
    }

    private function rewriteArchive(array $payload): string
    {
        $path = DatabaseBackup::directory().'/audit-restore-'.Str::random(12).'.json.enc';
        $encrypt = new \ReflectionMethod(DatabaseBackup::class, 'encrypt');
        File::put($path, $encrypt->invoke(null, json_encode($payload, JSON_THROW_ON_ERROR)));
        File::put($path.'.sha256', hash_file('sha256', $path)."\n");

        return $path;
    }

    private function deleteArchives(array $paths): void
    {
        foreach ($paths as $path) {
            File::delete([$path, $path.'.sha256', $path.'.meta.json']);
        }
    }

    private function fixture(): array
    {
        $user = User::factory()->tourLeader()->create();
        $report = TourLeaderReport::create([
            'user_id' => $user->id, 'report_date' => now()->toDateString(),
            'trip_name' => 'AUDIT-TEST restore safety',
        ]);
        $logicalPath = TripExpense::storeReceipt(UploadedFile::fake()->image('audit-test.png', 20, 20));
        $expense = TripExpense::create([
            'report_id' => $report->id, 'user_id' => $user->id,
            'description' => 'AUDIT-TEST restore proof', 'category' => 'Lainnya',
            'amount' => 10000, 'expense_date' => now()->toDateString(), 'receipt_path' => $logicalPath,
        ]);

        return [$user, $expense, TripExpense::receiptFileFor($logicalPath)];
    }

    public function test_dry_run_checks_archive_without_changing_rows_files_or_tokens(): void
    {
        [$user, $expense, $file] = $this->fixture();
        [, $token] = ApiToken::issue($user);
        $path = DatabaseBackup::create();
        try {
            $expense->update(['amount' => 30000]);
            File::put($file, $this->imageBytes('audit-test.png', 40));
            $currentHash = hash_file('sha256', $file);
            $check = DatabaseBackup::inspect($path);
            $this->assertTrue($check['complete']);
            $this->assertSame(1, $check['tables']['trip_expenses']);
            $this->assertSame(1, $check['files']);
            $this->artisan('backup:restore', ['path' => $path, '--dry-run' => true])->assertSuccessful();
            $this->assertSame(30000, $expense->fresh()->amount);
            $this->assertSame($currentHash, hash_file('sha256', $file));
            $this->assertNotNull(ApiToken::findByPlainText($token));
        } finally {
            $this->deleteArchives([$path]);
            File::delete($file);
        }
    }

    public function test_legacy_archive_missing_field_table_is_rejected_even_when_destination_empty(): void
    {
        User::factory()->create();
        $path = DatabaseBackup::create();
        $payload = DatabaseBackup::read($path);
        unset($payload['data']['trip_expenses']);
        $legacy = $this->rewriteArchive($payload);
        try {
            $this->assertSame(0, TripExpense::count());
            $this->expectExceptionMessage('Backup lama tidak berisi trip_expenses');
            DatabaseBackup::inspect($legacy);
        } finally {
            $this->deleteArchives([$path, $legacy]);
        }
    }

    public function test_restore_rolls_back_db_and_already_installed_media_on_late_failure(): void
    {
        [$user, $expense, $file] = $this->fixture();
        [, $token] = ApiToken::issue($user);
        $signerFile = storage_path('app/private/signatures/audit-restore-'.Str::random(8).'.png');
        File::ensureDirectoryExists(dirname($signerFile));
        $signerPath = 'private/signatures/'.basename($signerFile);
        $legacySignerPath = 'images/signatures/'.basename($signerFile);
        File::put($signerFile, $this->imageBytes('audit-signature.png', 20));
        $signer = InvoiceSigner::create(['name' => 'AUDIT-TEST restore signer', 'signature_path' => $signerPath]);
        $path = DatabaseBackup::create();
        $payload = DatabaseBackup::read($path);
        foreach ($payload['data']['invoice_signers'] as &$row) {
            if ((int) $row['id'] === $signer->id) {
                $row['signature_path'] = $legacySignerPath;
            }
        }
        unset($row);
        foreach ($payload['files'] as &$media) {
            if ($media['path'] === $signerPath) {
                $media['path'] = $legacySignerPath;
            }
        }
        unset($media);
        $legacy = $this->rewriteArchive($payload);
        try {
            // Current DB and media differ from the older backup. Restore
            // publishes receipt before the signature reference migration.
            $expense->update(['amount' => 30000]);
            File::put($file, $this->imageBytes('audit-test.png', 40));
            File::put($signerFile, $this->imageBytes('audit-signature.png', 45));
            $receiptHash = hash_file('sha256', $file);
            $signerHash = hash_file('sha256', $signerFile);
            DB::unprepared("CREATE TEMP TRIGGER audit_restore_fail_signature BEFORE UPDATE OF signature_path ON invoice_signers BEGIN SELECT RAISE(ABORT, 'synthetic signature update failure'); END");
            try {
                DatabaseBackup::restore($legacy);
                $this->fail('Restore must fail on the injected migration error.');
            } catch (\Throwable $e) {
                $this->assertStringContainsString('synthetic signature update failure', $e->getMessage());
            } finally {
                DB::unprepared('DROP TRIGGER IF EXISTS audit_restore_fail_signature');
            }
            $this->assertSame(30000, $expense->fresh()->amount);
            $this->assertSame($receiptHash, hash_file('sha256', $file));
            $this->assertSame($signerHash, hash_file('sha256', $signerFile));
            $this->assertSame($signerPath, $signer->fresh()->signature_path);
            $this->assertNotNull(ApiToken::findByPlainText($token));
        } finally {
            $this->deleteArchives([$path, $legacy]);
            File::delete([$file, $signerFile]);
        }
    }
}
