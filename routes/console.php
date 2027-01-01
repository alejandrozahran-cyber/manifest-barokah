<?php

use App\Models\AdminNotification;
use App\Models\AuditLog;
use App\Support\DatabaseBackup;
use App\Support\Idempotency;
use App\Support\TeamChatMedia;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('backup:database', function () {
    $path = DatabaseBackup::create();
    $this->info('Backup Barokah Manifest dibuat: '.$path);
})->purpose('Backup database Barokah Manifest (JSON terenkripsi APP_KEY + foto/TTD)');

Artisan::command('backup:restore {path? : Path file backup (kosong = backup terbaru)} {--force : Tanpa konfirmasi} {--dry-run : Validasi backup tanpa mengubah data}',
    function (?string $path = null) {
        if (! $path) {
            $latest = DatabaseBackup::list()[0] ?? null;
            if (! $latest) {
                $this->error('Belum ada backup di '.DatabaseBackup::directory());

                return self::FAILURE;
            }
            $path = DatabaseBackup::directory().'/'.$latest['name'];
        }
        if (! is_file($path)) {
            $path = DatabaseBackup::directory().'/'.basename($path);
        }
        if ($this->option('dry-run')) {
            $result = DatabaseBackup::inspect($path);
            $this->info('Validasi backup: '.array_sum($result['tables']).' baris dan '
                .$result['files'].' file; tidak ada data atau sesi yang diubah.');
            if (! $result['complete']) {
                $this->warn('Backup mencatat '.$result['missing_files'].' file hilang. Belum lengkap.');

                return self::FAILURE;
            }

            return self::SUCCESS;
        }
        if (! $this->option('force')
            && ! $this->confirm('Restore '.$path.' akan menimpa data saat ini. Lanjut?')) {
            $this->warn('Restore dibatalkan.');

            return self::SUCCESS;
        }
        $result = DatabaseBackup::restore($path);
        $this->info('Restore selesai: '.array_sum($result['tables']).' baris, '
            .$result['files'].' file foto/TTD ditulis kembali.');

        return self::SUCCESS;
    })->purpose('Pulihkan backup Barokah Manifest (verifikasi checksum + dekripsi)');

Artisan::command('reminders:sync', function () {
    $created = AdminNotification::syncReminders(force: true);
    $this->info('Reminder H-5 tersinkron: '.$created.' notifikasi baru.');
})->purpose('Buat notifikasi reminder H-5 per-admin + bersihkan yang basi');

Artisan::command('audit:prune', function () {
    $audit = AuditLog::prune();
    $notifications = AdminNotification::prune();
    $keys = Idempotency::prune();
    $this->info('Pruning selesai: '.$audit.' audit log, '.$notifications
        .' notifikasi lama, '.$keys.' kunci idempotency dihapus.');
})->purpose('Pruning audit log (>365 hari), notifikasi terbaca lama, kunci idempotency');

// Jadwal (butuh cron `php artisan schedule:run` tiap menit di server):
// backup mingguan Senin 02.00, reminder H-5 tiap pagi, pruning mingguan.
Schedule::command('backup:database')->weeklyOn(1, '02:00')->withoutOverlapping();
Schedule::command('reminders:sync')->dailyAt('07:00')->withoutOverlapping();
Schedule::command('audit:prune')->weeklyOn(1, '03:00')->withoutOverlapping();

Artisan::command('team-chat:prune-snaps', function () {
    $this->info('Snap kedaluwarsa dibersihkan: '.TeamChatMedia::prune());
})->purpose('Hapus media Snap privat yang kedaluwarsa');
Schedule::command('team-chat:prune-snaps')->everyFiveMinutes()->withoutOverlapping();
