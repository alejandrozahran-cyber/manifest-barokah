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

Artisan::command('backup:scheduled', function () {
    try {
        $result = DatabaseBackup::createScheduled();
        if (! $result['complete']) {
            AdminNotification::backupNeedsAttention();
            $this->warn('Cadangan pemulihan parsial tersimpan, tetapi cadangan lengkap belum berhasil. Periksa referensi media dan tabel.');

            return self::FAILURE;
        }
        $check = DatabaseBackup::inspect($result['path']);
        if (! $check['complete']) {
            AdminNotification::backupNeedsAttention();
            $this->warn('Cadangan baru belum lengkap. Perlu pemeriksaan pengelola.');

            return self::FAILURE;
        }
        $this->info('Cadangan harian lengkap dan lolos validasi dry-run: '.basename($result['path']));

        return self::SUCCESS;
    } catch (Throwable $e) {
        report($e);
        // Jangan mengubah kegagalan backup menjadi sukses bila pembuatan notifikasi ikut gagal.
        try {
            AdminNotification::backupNeedsAttention();
        } catch (Throwable $notificationError) {
            report($notificationError);
        }
        $this->error('Cadangan harian gagal. Periksa log privat server dan penyimpanan cadangan.');

        return self::FAILURE;
    }
})->purpose('Cadangan harian lengkap, atau snapshot pemulihan parsial yang ditandai gagal');

Artisan::command('backup:health {--notify : Beri notifikasi Admin/Owner jika validasi gagal}', function () {
    try {
        $path = DatabaseBackup::latestComplete();
        if ($path === null || filemtime($path) < now()->subHours(36)->timestamp) {
            $this->error('Belum ada cadangan tercatat lengkap dengan checksum valid yang lebih baru dari 36 jam.');
        } elseif (! DatabaseBackup::inspect($path)['complete']) {
            $this->error('Cadangan tidak lengkap.');
        } else {
            $this->info('Cadangan terbaru lolos dry-run; uji restore pada sistem terpisah tetap diperlukan.');

            return self::SUCCESS;
        }
    } catch (Throwable $e) {
        report($e);
        $this->error('Validasi cadangan gagal. Periksa log privat server dan penyimpanan cadangan.');
    }
    // Pemeriksaan manual hanya diagnostik secara default. Mode terjadwal
    // memberi peringatan generik harian walau pekerjaan backup terlewat.
    if ($this->option('notify')) {
        try {
            AdminNotification::backupNeedsAttention();
        } catch (Throwable $notificationError) {
            report($notificationError);
        }
    }

    return self::FAILURE;
})->purpose('Validasi kesegaran dan kelengkapan cadangan tanpa restore');

Artisan::command('backup:restore {path? : Path file backup (kosong = backup lengkap terbaru)} {--force : Tanpa konfirmasi} {--dry-run : Validasi backup tanpa mengubah data} {--allow-incomplete : Izinkan cadangan parsial yang dipilih eksplisit untuk pemulihan darurat}',
    function (?string $path = null) {
        if (! $path) {
            if ($this->option('allow-incomplete')) {
                $this->error('Cadangan parsial harus dipilih secara eksplisit.');

                return self::FAILURE;
            }
            $path = DatabaseBackup::latestComplete();
            if ($path === null) {
                $this->error('Belum ada cadangan tercatat lengkap dengan checksum valid.');

                return self::FAILURE;
            }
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
        $result = DatabaseBackup::restore($path, allowIncomplete: (bool) $this->option('allow-incomplete'));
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
// cadangan harian 02.00, pemeriksaan cadangan 18.00, reminder H-5, pruning mingguan.
Schedule::command('backup:scheduled')->dailyAt('02:00')->withoutOverlapping();
// Bila jadwal 02.00 terlewat, cadangan kemarin berusia 40 jam pada 18.00.
Schedule::command('backup:health --notify')->dailyAt('18:00')->withoutOverlapping();
Schedule::command('reminders:sync')->dailyAt('07:00')->withoutOverlapping();
Schedule::command('audit:prune')->weeklyOn(1, '03:00')->withoutOverlapping();

Artisan::command('team-chat:prune-snaps', function () {
    $this->info('Snap kedaluwarsa dibersihkan: '.TeamChatMedia::prune());
})->purpose('Hapus media Snap privat yang kedaluwarsa');
Schedule::command('team-chat:prune-snaps')->everyFiveMinutes()->withoutOverlapping();
