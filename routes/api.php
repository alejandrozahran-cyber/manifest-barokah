<?php

use App\Http\Controllers\Api\AiMemoryController;
use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BackupController;
use App\Http\Controllers\Api\DeviceTokenController;
use App\Http\Controllers\Api\FinanceController;
use App\Http\Controllers\Api\FinancialPrintController;
use App\Http\Controllers\Api\GuidebookController;
use App\Http\Controllers\Api\ImportController;
use App\Http\Controllers\Api\InvoiceDashboardController;
use App\Http\Controllers\Api\InvoiceSettingController;
use App\Http\Controllers\Api\ManualInvoiceController;
use App\Http\Controllers\Api\MarketingController;
use App\Http\Controllers\Api\MenuPreferenceController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PantauController;
use App\Http\Controllers\Api\ParticipantController;
use App\Http\Controllers\Api\ParticipantNoteController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\ReminderController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SeatMapController;
use App\Http\Controllers\Api\TempleController;
use App\Http\Controllers\Api\TourPackageController;
use App\Http\Controllers\Api\TrashController;
use App\Http\Controllers\Api\TripController;
use App\Http\Controllers\Api\VendorPriceController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseReceiptController;
use App\Http\Controllers\MarketingReportController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\TeamChatController;
use App\Http\Controllers\TourLeaderController;
use App\Http\Controllers\TourLeaderReportController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Barokah Manifest (aplikasi Flutter)
| Role: marketing = hanya Digital Marketing (adminzahran);
| Admin (adminsyifa, role internal operasional) = semua
| urusan Admin tanpa marketing.
| Me/logout/ganti password/token sendiri boleh kedua role.
|--------------------------------------------------------------------------
| Login mengembalikan token Bearer; semua endpoint lain wajib mengirim
| header "Authorization: Bearer <token>". Kontrak JSON lengkap ada di
| README bagian "API untuk Flutter".
*/

Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:10,1')
    ->name('api.login');

// throttle:api sesudah api.token: bucket per user, bukan per token/IP.
Route::middleware(['api.token', 'password.changed', 'api.idempotency', 'throttle:api'])->group(function () {

    Route::prefix('team-chat')->name('api.team-chat.')->group(function () {
        Route::get('/groups', [TeamChatController::class, 'index'])->name('groups');
        Route::get('/people', [TeamChatController::class, 'people'])->name('people');
        Route::post('/groups', [TeamChatController::class, 'storeGroup'])->middleware('throttle:20,1')->name('create');
        Route::get('/groups/{group}', [TeamChatController::class, 'group'])->whereNumber('group')->name('group');
        Route::put('/groups/{group}/members', [TeamChatController::class, 'updateMembers'])->whereNumber('group')->middleware('throttle:20,1')->name('members');
        Route::get('/groups/{group}/messages', [TeamChatController::class, 'messages'])->whereNumber('group')->middleware('throttle:90,1')->name('messages');
        Route::post('/groups/{group}/messages', [TeamChatController::class, 'storeMessage'])->whereNumber('group')->middleware('throttle:30,1')->name('send');
        Route::post('/groups/{group}/read', [TeamChatController::class, 'read'])->whereNumber('group')->middleware('throttle:90,1')->name('read');
        Route::post('/groups/{group}/snaps/{message}', [TeamChatController::class, 'openSnap'])->whereNumber(['group', 'message'])->middleware('throttle:30,1')->name('snap');
    });

    Route::get('/expenses/{expense}/receipt', [ExpenseReceiptController::class, 'show'])
        ->whereNumber('expense')->name('api.expenses.receipt');

    Route::get('/search', [SearchController::class, 'live'])->name('api.search')
        ->middleware('throttle:120,1');
    Route::get('/search/{kind}/{id}', [SearchController::class, 'nativeDetail'])
        ->whereNumber('id')->name('api.search.detail');
    Route::get('/me', [AuthController::class, 'me'])->name('api.me');
    Route::get('/settings/menu', [MenuPreferenceController::class, 'apiIndex'])->name('api.settings.menu');
    Route::post('/settings/menu', [MenuPreferenceController::class, 'apiUpdate'])->name('api.settings.menu.update');
    Route::post('/settings/menu/reset', [MenuPreferenceController::class, 'apiReset'])->name('api.settings.menu.reset');

    // Profil diri sendiri semua role; foto tidak menerima ID akun lain.
    Route::get('/settings/profile', [TourLeaderController::class, 'apiProfile'])->name('api.settings.profile');
    Route::get('/settings/profile/photo', [TourLeaderController::class, 'apiProfilePhoto'])->name('api.settings.profile.photo');
    Route::post('/settings/profile/avatar', [TourLeaderController::class, 'apiUpdateAvatar'])->name('api.settings.profile.avatar');

    // Detail TL saja; role middleware memblokir replay setelah perubahan role.
    Route::post('/tour-leader/profile', [TourLeaderController::class, 'apiUpdateProfile'])
        ->middleware('role:tour_leader')->name('api.tour-leader.profile.update');
    Route::post('/logout', [AuthController::class, 'logout'])->name('api.logout');
    Route::post('/change-password', [AuthController::class, 'changePassword'])
        ->middleware('throttle:change-password')->name('api.changePassword');

    // Sharelock aplikasi ala WhatsApp live location: SEMUA
    // role valid melihat status semua orang dan berbagi
    // posisi sendiri berdurasi pilihan (duration_minutes
    // 15/60/480/4320, report_id opsional); tamu ditolak
    // api.token (401). Payload status sama persis web.
    Route::get('/sharelock/status', [TourLeaderController::class, 'apiSharelockStatus'])
        ->name('api.sharelock.status');
    Route::post('/sharelock/location', [TourLeaderController::class, 'apiSharelockLocation'])
        ->middleware('throttle:120,1')->name('api.sharelock.location');
    Route::post('/sharelock/stop', [TourLeaderController::class, 'apiSharelockStop'])
        ->name('api.sharelock.stop');
    // Perpanjang/ubah durasi sesi aktif tanpa mati dulu
    // (duration_minutes 15/60/480/4320, extend_mode set|add).
    Route::post('/sharelock/extend', [TourLeaderController::class, 'apiSharelockExtend'])
        ->name('api.sharelock.extend');

    // SOS darurat aplikasi: semua role valid melihat SOS aktif
    // dan mengirim SOS sendiri; ack hanya owner/Admin,
    // cancel pengirim sendiri atau owner/Admin (controller).
    // Push FCM data-only (FcmService) menyusul bila kredensial
    // server terisi; polling /sos/active tetap jalur cadangan.
    Route::get('/sos/active', [TourLeaderController::class, 'apiSosActive'])
        ->name('api.sos.active');
    Route::post('/sos', [TourLeaderController::class, 'apiSosStore'])
        ->middleware('throttle:60,1')->name('api.sos.store');
    Route::post('/sos/{sos}/ack', [TourLeaderController::class, 'apiSosAck'])
        ->whereNumber('sos')->name('api.sos.ack');
    Route::post('/sos/{sos}/cancel', [TourLeaderController::class, 'apiSosCancel'])
        ->whereNumber('sos')->name('api.sos.cancel');

    // Legacy assigned-trip view and expenses. The controller also checks
    // exact assignment and expense ownership; Owner must not impersonate TL.
    Route::middleware('role:tour_leader')->group(function () {
        Route::get('/assigned-trips', [TourLeaderController::class, 'apiAssignedTrips'])->name('api.assigned-trips.index');
        Route::get('/assigned-trips/{trip}', [TourLeaderController::class, 'apiAssignedTrip'])->whereNumber('trip')->name('api.assigned-trips.show');
        Route::get('/assigned-trips/{trip}/submission-status', [TourLeaderController::class, 'apiLegacySubmissionStatus'])->whereNumber('trip')->name('api.assigned-trips.submission-status');
        Route::post('/assigned-trips/{trip}/expenses', [TourLeaderController::class, 'apiStoreLegacyExpense'])->whereNumber('trip')->name('api.assigned-trips.expenses.store');
        Route::delete('/assigned-trips/{trip}/expenses/{expense}', [TourLeaderController::class, 'apiDestroyLegacyExpense'])->whereNumber(['trip', 'expense'])->name('api.assigned-trips.expenses.destroy');
    });

    // Laporan trip mandiri tour leader (Flutter setara web):
    // TL membuat/mengubah/menghapus laporannya sendiri;
    // Owner/Admin/marketing melihat semua (marketing
    // read-only). Filter date_from/date_to/q.
    Route::get('/tour-leader-reports', [TourLeaderReportController::class, 'apiIndex'])
        ->name('api.tour-leader-reports.index');
    Route::post('/tour-leader-reports', [TourLeaderReportController::class, 'apiStore'])
        ->name('api.tour-leader-reports.store');
    Route::get('/tour-leader-reports/submission-status', [TourLeaderReportController::class, 'apiSubmissionStatus'])
        ->name('api.tour-leader-reports.submission-status');
    Route::get('/tour-leader-reports/{report}', [TourLeaderReportController::class, 'apiShow'])
        ->whereNumber('report')->name('api.tour-leader-reports.show');
    Route::put('/tour-leader-reports/{report}', [TourLeaderReportController::class, 'apiUpdate'])
        ->whereNumber('report')->name('api.tour-leader-reports.update');
    Route::delete('/tour-leader-reports/{report}', [TourLeaderReportController::class, 'apiDestroy'])
        ->whereNumber('report')->name('api.tour-leader-reports.destroy');
    Route::post('/tour-leader-reports/{report}/expenses', [TourLeaderReportController::class, 'apiStoreExpense'])
        ->whereNumber('report')->name('api.tour-leader-reports.expenses.store');
    Route::post('/tour-leader-reports/{report}/expenses/{expense}', [TourLeaderReportController::class, 'apiUpdateExpense'])
        ->whereNumber(['report', 'expense'])->name('api.tour-leader-reports.expenses.update');
    Route::delete('/tour-leader-reports/{report}/expenses/{expense}', [TourLeaderReportController::class, 'apiDestroyExpense'])
        ->whereNumber(['report', 'expense'])->name('api.tour-leader-reports.expenses.destroy');

    // Token FCM perangkat untuk push SOS: aplikasi mendaftar
    // sesudah login / token berubah, menghapus saat logout.
    Route::post('/device-token', [DeviceTokenController::class, 'store'])
        ->middleware('throttle:60,1')->name('api.device-token.store');
    Route::delete('/device-token', [DeviceTokenController::class, 'destroy'])
        ->name('api.device-token.destroy');

    Route::middleware('role:operasional')->group(function () {
        Route::get('/audit-log', [AuditLogController::class, 'index'])->name('api.audit-log.index');

        Route::get('/dashboard', [DashboardController::class, 'apiOverview'])->name('api.dashboard');
        Route::get('/keuangan', [FinanceController::class, 'index'])->name('api.keuangan.index');

        Route::get('/trips', [TripController::class, 'index'])->name('api.trips.index');
        Route::post('/trips', [TripController::class, 'store'])->name('api.trips.store');
        Route::put('/trips/{trip}', [TripController::class, 'update'])->whereNumber('trip')->name('api.trips.update');
        Route::delete('/trips/{trip}', [TripController::class, 'destroy'])->whereNumber('trip')->name('api.trips.destroy');
        Route::post('/trips/{trip}/photo', [TripController::class, 'storePhoto'])->whereNumber('trip')->name('api.trips.photo.store');
        Route::delete('/trips/{trip}/photo', [TripController::class, 'destroyPhoto'])->whereNumber('trip')->name('api.trips.photo.destroy');
        Route::get('/trips/{trip}/report', [ReportController::class, 'show'])->name('api.trips.report');
        Route::get('/trips/{trip}/manifest.csv', [ReportController::class, 'csv'])->name('api.trips.csv');
        Route::get('/trips/{trip}/manifest.json', [ReportController::class, 'manifestJson'])->name('api.trips.manifestJson');
        Route::get('/trips/{trip}/import/template', [ImportController::class, 'template'])
            ->name('api.trips.import.template');
        Route::get('/trips/{trip}/participants', [TripController::class, 'participants'])
            ->name('api.trips.participants');
        Route::post('/trips/{trip}/participants', [TripController::class, 'storeParticipant'])
            ->whereNumber('trip')
            ->name('api.trips.participants.store');

        Route::put('/participants/{participant}', [ParticipantController::class, 'update'])
            ->whereNumber('participant')->name('api.participants.update');
        Route::delete('/participants/{participant}', [ParticipantController::class, 'destroy'])
            ->whereNumber('participant')->name('api.participants.destroy');
        Route::post('/participants/{participant}/refund', [ParticipantController::class, 'refund'])
            ->whereNumber('participant')->name('api.participants.refund');
        Route::post('/participants/{participant}/reschedule', [ParticipantController::class, 'reschedule'])
            ->whereNumber('participant')->name('api.participants.reschedule');
        Route::post('/participants/{participant}/pay-off', [PaymentController::class, 'payOff'])
            ->name('api.participants.payOff');
        Route::post('/participants/{participant}/payments', [ParticipantController::class, 'storePayment'])
            ->name('api.participants.payments.store');
        Route::delete('/payments/{payment}', [PaymentController::class, 'destroy'])
            ->name('api.payments.destroy');
        Route::post('/participants/{participant}/invoice/issue', [ParticipantController::class, 'issueInvoice'])
            ->name('api.participants.invoice.issue');
        Route::get('/participants/{participant}/invoice', [ParticipantController::class, 'invoice'])
            ->name('api.participants.invoice');
        Route::put('/participants/{participant}/invoice', [InvoiceSettingController::class, 'updateParticipantInvoice'])
            ->name('api.participants.invoice.update');
        Route::put('/participants/{participant}/invoice/custom', [InvoiceSettingController::class, 'updateParticipantCustomInvoice'])
            ->name('api.participants.invoice.custom');
        Route::get('/invoices', [InvoiceDashboardController::class, 'index'])->name('api.invoices.index');
        // Invoice Advance: invoice buatan sendiri satu per satu, bebas apa saja.
        Route::get('/manual-invoices', [ManualInvoiceController::class, 'index'])->name('api.manual-invoices.index');
        Route::post('/manual-invoices', [ManualInvoiceController::class, 'store'])->name('api.manual-invoices.store');
        Route::get('/manual-invoices/{manualInvoice}', [ManualInvoiceController::class, 'show'])->name('api.manual-invoices.show');
        Route::put('/manual-invoices/{manualInvoice}', [ManualInvoiceController::class, 'update'])->name('api.manual-invoices.update');
        Route::delete('/manual-invoices/{manualInvoice}', [ManualInvoiceController::class, 'destroy'])->name('api.manual-invoices.destroy');
        // Modul ala InvoiceTemple: Estimates, Purchase Orders, Inventory, Receipts.
        Route::get('/estimates', [TempleController::class, 'estimates'])->name('api.estimates.index');
        Route::post('/estimates', [TempleController::class, 'estimateStore'])->name('api.estimates.store');
        Route::get('/estimates/{estimate}', [TempleController::class, 'estimateShow'])->name('api.estimates.show');
        Route::put('/estimates/{estimate}', [TempleController::class, 'estimateUpdate'])->name('api.estimates.update');
        Route::delete('/estimates/{estimate}', [TempleController::class, 'estimateDestroy'])->name('api.estimates.destroy');
        Route::post('/estimates/{estimate}/convert', [TempleController::class, 'estimateConvert'])->name('api.estimates.convert');
        Route::get('/purchase-orders', [TempleController::class, 'purchaseOrders'])->name('api.purchase-orders.index');
        Route::post('/purchase-orders', [TempleController::class, 'purchaseOrderStore'])->name('api.purchase-orders.store');
        Route::get('/purchase-orders/{purchaseOrder}', [TempleController::class, 'purchaseOrderShow'])->name('api.purchase-orders.show');
        Route::put('/purchase-orders/{purchaseOrder}', [TempleController::class, 'purchaseOrderUpdate'])->name('api.purchase-orders.update');
        Route::delete('/purchase-orders/{purchaseOrder}', [TempleController::class, 'purchaseOrderDestroy'])->name('api.purchase-orders.destroy');
        Route::post('/purchase-orders/{purchaseOrder}/convert', [TempleController::class, 'purchaseOrderConvert'])->name('api.purchase-orders.convert');
        Route::get('/inventory-items', [TempleController::class, 'inventory'])->name('api.inventory.index');
        Route::post('/inventory-items', [TempleController::class, 'inventoryStore'])->name('api.inventory.store');
        Route::put('/inventory-items/{inventoryItem}', [TempleController::class, 'inventoryUpdate'])->name('api.inventory.update');
        Route::delete('/inventory-items/{inventoryItem}', [TempleController::class, 'inventoryDestroy'])->name('api.inventory.destroy');
        Route::post('/inventory-items/{inventoryItem}/movements', [TempleController::class, 'inventoryMovement'])->name('api.inventory.movement');
        Route::get('/receipts', [TempleController::class, 'receipts'])->name('api.receipts.index');
        Route::post('/receipts', [TempleController::class, 'receiptStore'])->name('api.receipts.store');
        Route::get('/receipts/{receipt}', [TempleController::class, 'receiptShow'])->name('api.receipts.show');
        Route::delete('/receipts/{receipt}', [TempleController::class, 'receiptDestroy'])->name('api.receipts.destroy');
        // Native Android print (same web documents; no changes to records).
        Route::get('/participants/{participant}/invoice/print', [FinancialPrintController::class, 'participant'])->name('api.participants.invoice.print');
        Route::get('/manual-invoices/{manualInvoice}/print', [FinancialPrintController::class, 'manual'])->name('api.manual-invoices.print');
        Route::get('/estimates/{estimate}/print', [FinancialPrintController::class, 'estimate'])->name('api.estimates.print');
        Route::get('/purchase-orders/{purchaseOrder}/print', [FinancialPrintController::class, 'purchaseOrder'])->name('api.purchase-orders.print');
        Route::get('/receipts/{receipt}/print', [FinancialPrintController::class, 'receipt'])->name('api.receipts.print');
        Route::get('/invoice-settings', [InvoiceSettingController::class, 'show'])->name('api.invoice-settings.show');
        Route::put('/invoice-settings', [InvoiceSettingController::class, 'update'])->name('api.invoice-settings.update');
        Route::get('/invoice-signers', [InvoiceSettingController::class, 'signers'])->name('api.invoice-signers.index');
        Route::post('/invoice-signers', [InvoiceSettingController::class, 'storeSigner'])->name('api.invoice-signers.store');
        Route::put('/invoice-signers/{signer}', [InvoiceSettingController::class, 'updateSigner'])->name('api.invoice-signers.update');
        Route::delete('/invoice-signers/{signer}', [InvoiceSettingController::class, 'destroySigner'])->name('api.invoice-signers.destroy');
        Route::post('/invoice-signers/{signer}/default', [InvoiceSettingController::class, 'makeDefaultSigner'])->name('api.invoice-signers.default');

        Route::post('/participants/{participant}/seats', [SeatMapController::class, 'pickForParticipant'])->name('api.participants.seats');
        Route::get('/trips/{trip}/seat-map', [SeatMapController::class, 'show'])->name('api.seat-maps.show');
        Route::get('/trips/{trip}/seat-map/share-link', [SeatMapController::class, 'shareLink'])->name('api.seat-maps.shareLink');
        Route::put('/trips/{trip}/seat-map', [SeatMapController::class, 'update'])->whereNumber('trip')->name('api.seat-maps.update');
        Route::put('/trips/{trip}/seat-map/seats/{seat}', [SeatMapController::class, 'assign'])->whereNumber('seat')->name('api.seat-maps.assign');
        Route::delete('/trips/{trip}/seat-map/seats/{seat}', [SeatMapController::class, 'clear'])->whereNumber('seat')->name('api.seat-maps.clear');
        Route::post('/trips/{trip}/seat-map/swap', [SeatMapController::class, 'swap'])->name('api.seat-maps.swap');
        Route::post('/trips/{trip}/seat-map/auto-fill', [SeatMapController::class, 'autoFill'])->name('api.seat-maps.autoFill');
        Route::post('/trips/{trip}/seat-map/clear-all', [SeatMapController::class, 'clearAll'])
            ->whereNumber('trip')->name('api.seat-maps.clearAll');
        Route::post('/trips/{trip}/seat-map/reset-share', [SeatMapController::class, 'resetShare'])
            ->whereNumber('trip')->middleware('throttle:sensitive-web')->name('api.seat-maps.resetShare');

        Route::get('/reminders', [ReminderController::class, 'index'])->name('api.reminders.index');

        // Catatan peserta + notifikasi admin.
        Route::get('/participants/{participant}/notes', [ParticipantNoteController::class, 'index'])->name('api.participants.notes.index');
        Route::post('/participants/{participant}/notes', [ParticipantNoteController::class, 'store'])->name('api.participants.notes.store');
        Route::put('/notes/{note}', [ParticipantNoteController::class, 'update'])->name('api.notes.update');
        Route::delete('/notes/{note}', [ParticipantNoteController::class, 'destroy'])->name('api.notes.destroy');
        Route::get('/reports/refund-reschedule', [ReportController::class, 'refundReschedule'])
            ->name('api.reports.refundReschedule');
        Route::get('/reports/lead-sources', [ReportController::class, 'leadSources'])
            ->name('api.reports.leadSources');

    }); // akhir role operasional

    // Digital marketing saja (role marketing).
    Route::middleware('role:marketing')->group(function () {
        Route::get('/marketing/dashboard', [MarketingController::class, 'dashboard'])->name('api.marketing.dashboard');
        Route::get('/marketing/contents', [MarketingController::class, 'contents'])->name('api.marketing.contents.index');
        Route::post('/marketing/contents', [MarketingController::class, 'storeContent'])->name('api.marketing.contents.store');
        Route::put('/marketing/contents/{content}', [MarketingController::class, 'updateContent'])->name('api.marketing.contents.update');
        Route::delete('/marketing/contents/{content}', [MarketingController::class, 'destroyContent'])->name('api.marketing.contents.destroy');
        Route::post('/marketing/contents/{content}/mark-posted', [MarketingController::class, 'markPosted'])->name('api.marketing.contents.markPosted');
        Route::get('/marketing/ideas', [MarketingController::class, 'ideas'])->name('api.marketing.ideas.index');
        Route::post('/marketing/ideas', [MarketingController::class, 'storeIdea'])->name('api.marketing.ideas.store');
        Route::put('/marketing/ideas/{idea}', [MarketingController::class, 'updateIdea'])->name('api.marketing.ideas.update');
        Route::delete('/marketing/ideas/{idea}', [MarketingController::class, 'destroyIdea'])->name('api.marketing.ideas.destroy');
        Route::post('/marketing/ideas/{idea}/convert', [MarketingController::class, 'convertIdea'])->name('api.marketing.ideas.convert');
        Route::get('/marketing/strategy', [MarketingController::class, 'strategy'])->name('api.marketing.strategy');
        Route::get('/marketing/report', [MarketingController::class, 'report'])->name('api.marketing.report');
        // Same authoritative monthly export as web, under the marketing-only token guard.
        Route::get('/marketing/report.csv', [MarketingReportController::class, 'csv'])->name('api.marketing.report.csv');
        Route::put('/marketing/monthly-stat', [MarketingController::class, 'updateMonthlyStat'])->name('api.marketing.monthlyStat');
        Route::post('/marketing/followers', [MarketingController::class, 'storeFollowers'])->name('api.marketing.followers.store');
    }); // akhir role marketing

    Route::middleware('role:operasional')->group(function () {
        // Sampah: daftar, pulihkan, hapus permanen (soft-delete).
        Route::get('/trash', [TrashController::class, 'index'])->name('api.trash.index');
        Route::post('/trash/trips/{trip}/restore', [TrashController::class, 'restoreTrip'])->whereNumber('trip')->name('api.trash.trips.restore');
        Route::delete('/trash/trips/{trip}', [TrashController::class, 'forceDeleteTrip'])->whereNumber('trip')->name('api.trash.trips.forceDelete');
        Route::post('/trash/participants/{participant}/restore', [TrashController::class, 'restoreParticipant'])->whereNumber('participant')->name('api.trash.participants.restore');
        Route::delete('/trash/participants/{participant}', [TrashController::class, 'forceDeleteParticipant'])->whereNumber('participant')->name('api.trash.participants.forceDelete');
        Route::post('/trash/manual-invoices/{manualInvoice}/restore', [TrashController::class, 'restoreManualInvoice'])->whereNumber('manualInvoice')->name('api.trash.manual-invoices.restore');
        Route::delete('/trash/manual-invoices/{manualInvoice}', [TrashController::class, 'forceDeleteManualInvoice'])->whereNumber('manualInvoice')->name('api.trash.manual-invoices.forceDelete');
        Route::post('/trash/estimates/{estimate}/restore', [TrashController::class, 'restoreEstimate'])->whereNumber('estimate')->name('api.trash.estimates.restore');
        Route::delete('/trash/estimates/{estimate}', [TrashController::class, 'forceDeleteEstimate'])->whereNumber('estimate')->name('api.trash.estimates.forceDelete');
        Route::post('/trash/purchase-orders/{purchaseOrder}/restore', [TrashController::class, 'restorePurchaseOrder'])->whereNumber('purchaseOrder')->name('api.trash.purchase-orders.restore');
        Route::delete('/trash/purchase-orders/{purchaseOrder}', [TrashController::class, 'forceDeletePurchaseOrder'])->whereNumber('purchaseOrder')->name('api.trash.purchase-orders.forceDelete');
        Route::post('/trash/inventory-items/{inventoryItem}/restore', [TrashController::class, 'restoreInventoryItem'])->whereNumber('inventoryItem')->name('api.trash.inventory-items.restore');
        Route::delete('/trash/inventory-items/{inventoryItem}', [TrashController::class, 'forceDeleteInventoryItem'])->whereNumber('inventoryItem')->name('api.trash.inventory-items.forceDelete');
        Route::post('/trash/receipts/{receipt}/restore', [TrashController::class, 'restoreReceipt'])->whereNumber('receipt')->name('api.trash.receipts.restore');
        Route::delete('/trash/receipts/{receipt}', [TrashController::class, 'forceDeleteReceipt'])->whereNumber('receipt')->name('api.trash.receipts.forceDelete');

    }); // akhir role operasional (sampah)

    // Buat Paket + Elena Travel ✈️, Harga Vendor, Memori Elena,
    // Buku Panduan: paritas web untuk aplikasi. Admin
    // (operasional) mengelola; owner read-only GET seperti web
    // (middleware role); marketing/tour leader 403. Throttle
    // AI sama persis web.
    Route::middleware('role:operasional')->group(function () {
        Route::get('/packages', [TourPackageController::class, 'index'])->name('api.packages.index');
        Route::get('/packages/meta', [TourPackageController::class, 'meta'])->name('api.packages.meta');
        Route::post('/packages', [TourPackageController::class, 'store'])->name('api.packages.store');
        Route::post('/packages/ai-chat', [TourPackageController::class, 'aiChatDraft'])
            ->middleware('throttle:ai-chat')->name('api.packages.ai-chat-draft');
        Route::get('/packages/{package}', [TourPackageController::class, 'show'])
            ->whereNumber('package')->name('api.packages.show');
        Route::put('/packages/{package}', [TourPackageController::class, 'update'])
            ->whereNumber('package')->name('api.packages.update');
        Route::delete('/packages/{package}', [TourPackageController::class, 'destroy'])
            ->whereNumber('package')->name('api.packages.destroy');
        Route::post('/packages/{package}/duplicate', [TourPackageController::class, 'duplicate'])
            ->whereNumber('package')->name('api.packages.duplicate');
        Route::get('/packages/{package}/print', [TourPackageController::class, 'print'])
            ->whereNumber('package')->name('api.packages.print');
        Route::get('/packages/{package}/whatsapp', [TourPackageController::class, 'whatsapp'])
            ->whereNumber('package')->name('api.packages.whatsapp');
        Route::post('/packages/{package}/ai-chat', [TourPackageController::class, 'aiChat'])
            ->whereNumber('package')->middleware('throttle:ai-chat')->name('api.packages.ai-chat');
        Route::post('/packages/{package}/ai-image', [TourPackageController::class, 'aiImage'])
            ->whereNumber('package')->middleware('throttle:ai-image')->name('api.packages.ai-image');
        Route::get('/packages/{package}/promo-image', [TourPackageController::class, 'promoImage'])
            ->whereNumber('package')->middleware('throttle:sensitive-web')->name('api.packages.promo-image');
        Route::post('/packages/{package}/ai-video-prompt', [TourPackageController::class, 'aiVideoPrompt'])
            ->whereNumber('package')->middleware('throttle:sensitive-web')->name('api.packages.ai-video-prompt');

        Route::get('/vendor-prices', [VendorPriceController::class, 'index'])->name('api.vendor-prices.index');
        Route::post('/vendor-prices', [VendorPriceController::class, 'store'])->name('api.vendor-prices.store');
        Route::get('/vendor-prices/{vendorPrice}', [VendorPriceController::class, 'show'])
            ->whereNumber('vendorPrice')->name('api.vendor-prices.show');
        Route::put('/vendor-prices/{vendorPrice}', [VendorPriceController::class, 'update'])
            ->whereNumber('vendorPrice')->name('api.vendor-prices.update');
        Route::delete('/vendor-prices/{vendorPrice}', [VendorPriceController::class, 'destroy'])
            ->whereNumber('vendorPrice')->name('api.vendor-prices.destroy');

        Route::get('/ai-memories', [AiMemoryController::class, 'index'])->name('api.ai-memories.index');
        Route::post('/ai-memories', [AiMemoryController::class, 'store'])->name('api.ai-memories.store');
        Route::put('/ai-memories/{memory}', [AiMemoryController::class, 'update'])
            ->whereNumber('memory')->name('api.ai-memories.update');
        Route::post('/ai-memories/{memory}/toggle', [AiMemoryController::class, 'toggle'])
            ->whereNumber('memory')->name('api.ai-memories.toggle');
        Route::delete('/ai-memories/{memory}', [AiMemoryController::class, 'destroy'])
            ->whereNumber('memory')->name('api.ai-memories.destroy');

        Route::get('/guidebooks', [GuidebookController::class, 'index'])->name('api.guidebooks.index');
        Route::get('/guidebooks/defaults', [GuidebookController::class, 'defaults'])->name('api.guidebooks.defaults');
        Route::post('/guidebooks', [GuidebookController::class, 'store'])->name('api.guidebooks.store');
        Route::get('/guidebooks/{guidebook}', [GuidebookController::class, 'show'])
            ->whereNumber('guidebook')->name('api.guidebooks.show');
        Route::put('/guidebooks/{guidebook}', [GuidebookController::class, 'update'])
            ->whereNumber('guidebook')->name('api.guidebooks.update');
        Route::delete('/guidebooks/{guidebook}', [GuidebookController::class, 'destroy'])
            ->whereNumber('guidebook')->name('api.guidebooks.destroy');
        Route::get('/guidebooks/{guidebook}/print', [GuidebookController::class, 'print'])
            ->whereNumber('guidebook')->name('api.guidebooks.print');
        Route::get('/guidebooks/{guidebook}/docx', [GuidebookController::class, 'docx'])
            ->whereNumber('guidebook')->name('api.guidebooks.docx');
    }); // akhir role operasional (paket/vendor/memori/panduan)

    // Pantau Lapangan: baca untuk role monitor (owner + Admin
    // + marketing); kelola hanya owner + Admin (controller
    // canManageField), marketing read-only, tour leader 403.
    Route::middleware('role:monitor')->group(function () {
        // Same monitor roles and per-recipient ownership as web notifications.
        Route::get('/notifications', [NotificationController::class, 'index'])->name('api.notifications.index');
        Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('api.notifications.readAll');
        Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('api.notifications.read');

        Route::get('/pantau/data', [PantauController::class, 'data'])->name('api.pantau.data');
        Route::post('/pantau/sos/{sos}/ack', [PantauController::class, 'sosAck'])
            ->whereNumber('sos')->name('api.pantau.sos.ack');
        Route::post('/pantau/sos/{sos}/resolve', [PantauController::class, 'sosResolve'])
            ->whereNumber('sos')->name('api.pantau.sos.resolve');
        Route::post('/pantau/assign', [PantauController::class, 'assignLeader'])->name('api.pantau.assign');
        Route::delete('/pantau/assign/{trip}/{user}', [PantauController::class, 'unassignLeader'])
            ->whereNumber(['trip', 'user'])->name('api.pantau.unassign');
        Route::post('/pantau/accounts', [PantauController::class, 'createAccount'])
            ->middleware('throttle:sensitive-web')->name('api.pantau.accounts.store');
        Route::post('/pantau/accounts/{user}/reset-password', [PantauController::class, 'resetAccountPasswordApi'])
            ->whereNumber('user')->middleware('throttle:sensitive-web')->name('api.pantau.accounts.reset-password');
        Route::post('/pantau/accounts/{user}/rename', [PantauController::class, 'renamePermanentAccountApi'])
            ->whereNumber('user')->middleware('throttle:sensitive-web')->name('api.pantau.accounts.rename');
        Route::post('/pantau/profile/{user}', [PantauController::class, 'updateLeaderProfileApi'])
            ->whereNumber('user')->name('api.pantau.profile.update');
    }); // akhir role monitor (pantau)

    // Token API aktif milik akun yang login (kedua role).
    Route::get('/tokens', [AuthController::class, 'tokens'])->name('api.tokens.index');
    Route::post('/tokens/revoke-others', [AuthController::class, 'revokeOtherTokens'])->name('api.tokens.revokeOthers');
    Route::post('/tokens/revoke-all', [AuthController::class, 'revokeAllTokens'])->name('api.tokens.revokeAll');
    Route::delete('/tokens/{token}', [AuthController::class, 'revokeToken'])->whereNumber('token')->name('api.tokens.destroy');

    Route::middleware('role:operasional')->group(function () {
        // Preview is purely read-only and includes personal participant data;
        // never persist/replay it via the generic idempotency cache.
        Route::post('/import/preview', [ImportController::class, 'preview'])
            ->withoutMiddleware('api.idempotency')->middleware('throttle:sensitive-web')->name('api.import.preview');
        Route::post('/import', [ImportController::class, 'store'])->middleware('throttle:sensitive-web')->name('api.import.store');
        Route::post('/backup', [BackupController::class, 'store'])->middleware('throttle:6,60')->name('api.backup.store');
        Route::get('/backups', [BackupController::class, 'index'])->name('api.backups.index');
        Route::post('/backups', [BackupController::class, 'store'])->middleware('throttle:6,60')->name('api.backups.store');
        Route::get('/backups/{name}/download', [BackupController::class, 'download'])->middleware('throttle:backup-download')->name('api.backups.download');
    }); // akhir role operasional (import/backup)
});
