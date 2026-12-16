<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BackupController;
use App\Http\Controllers\Api\ImportController;
use App\Http\Controllers\Api\InvoiceSettingController;
use App\Http\Controllers\Api\ParticipantController;
use App\Http\Controllers\Api\ReminderController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\TripController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Barokah Manifest (aplikasi Flutter, role Admin saja)
|--------------------------------------------------------------------------
| Login mengembalikan token Bearer; semua endpoint lain wajib mengirim
| header "Authorization: Bearer <token>". Kontrak JSON lengkap ada di
| README bagian "API untuk Flutter".
*/

Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:10,1')
    ->name('api.login');

Route::middleware('api.token')->group(function () {
    Route::get('/me', [AuthController::class, 'me'])->name('api.me');
    Route::post('/logout', [AuthController::class, 'logout'])->name('api.logout');

    Route::get('/trips', [TripController::class, 'index'])->name('api.trips.index');
    Route::post('/trips', [TripController::class, 'store'])->name('api.trips.store');
    Route::get('/trips/{trip}/participants', [TripController::class, 'participants'])
        ->name('api.trips.participants');
    Route::post('/trips/{trip}/participants', [TripController::class, 'storeParticipant'])
        ->name('api.trips.participants.store');

    Route::post('/participants/{participant}/payments', [ParticipantController::class, 'storePayment'])
        ->name('api.participants.payments.store');
    Route::get('/participants/{participant}/invoice', [ParticipantController::class, 'invoice'])
        ->name('api.participants.invoice');
    Route::put('/participants/{participant}/invoice', [InvoiceSettingController::class, 'updateParticipantInvoice'])
        ->name('api.participants.invoice.update');
    Route::get('/invoice-settings', [InvoiceSettingController::class, 'show'])->name('api.invoice-settings.show');
    Route::put('/invoice-settings', [InvoiceSettingController::class, 'update'])->name('api.invoice-settings.update');
    Route::get('/invoice-signers', [InvoiceSettingController::class, 'signers'])->name('api.invoice-signers.index');
    Route::post('/invoice-signers', [InvoiceSettingController::class, 'storeSigner'])->name('api.invoice-signers.store');
    Route::post('/participants/{participant}/check-in', [ParticipantController::class, 'checkIn'])
        ->name('api.participants.checkIn');

    Route::get('/reminders', [ReminderController::class, 'index'])->name('api.reminders.index');
    Route::get('/reports/lead-sources', [ReportController::class, 'leadSources'])
        ->name('api.reports.leadSources');

    Route::post('/import', [ImportController::class, 'store'])->name('api.import.store');
    Route::post('/backup', [BackupController::class, 'store'])->name('api.backup.store');
});
