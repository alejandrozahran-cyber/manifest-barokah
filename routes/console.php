<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

use App\Support\DatabaseBackup;
use Illuminate\Support\Facades\Schedule;

Artisan::command('backup:database', function () {
    $path = DatabaseBackup::create();
    $this->info('Backup Barokah Manifest dibuat: '.$path);
})->purpose('Backup database Barokah Manifest');

// KPI backup mingguan: otomatis tiap Senin 02.00 (butuh cron schedule:run di server).
Schedule::command('backup:database')->weeklyOn(1, '02:00');
