<?php

use App\Http\Controllers\AiMemoryController;
use App\Http\Controllers\ApiTokenController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\ContentIdeaController;
use App\Http\Controllers\ExpenseReceiptController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\GuidebookController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoiceDashboardController;
use App\Http\Controllers\InvoiceSettingController;
use App\Http\Controllers\InvoiceSignerController;
use App\Http\Controllers\ManualInvoiceController;
use App\Http\Controllers\MarketingController;
use App\Http\Controllers\MarketingReportController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ParticipantController;
use App\Http\Controllers\ParticipantImportController;
use App\Http\Controllers\ParticipantNoteController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PublicSiteController;
use App\Http\Controllers\ReminderController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SeatMapController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\StaffAndroidController;
use App\Http\Controllers\TeamChatController;
use App\Http\Controllers\TempleController;
use App\Http\Controllers\TourLeaderController;
use App\Http\Controllers\TourLeaderReportController;
use App\Http\Controllers\TourPackageController;
use App\Http\Controllers\TrashController;
use App\Http\Controllers\TripController;
use App\Http\Controllers\VendorPriceController;
use App\Support\PublicSite;
use Illuminate\Support\Facades\Route;

// Fixed public information only; no participant/admin records are exposed.
Route::get('/', [PublicSiteController::class, 'home'])->middleware('password.changed')->name('dashboard');
foreach (array_keys(PublicSite::pages()) as $publicPath) {
    if ($publicPath !== '/') {
        Route::get($publicPath, [PublicSiteController::class, 'page']);
    }
}
Route::get('/sitemap.xml', [PublicSiteController::class, 'sitemap']);
Route::get('/llms.txt', [PublicSiteController::class, 'llms']);
Route::get('/.well-known/mcp/server-card.json', [PublicSiteController::class, 'card']);
Route::post('/mcp', [PublicSiteController::class, 'mcp'])
    ->middleware('throttle:60,1');

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
// Akun tour leader + owner bersifat permanen (username +
// password, tanpa email) dan dibuat admin dari Pantau.
// Tidak ada pendaftaran publik / kode undangan lagi.
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
// Lupa sandi: tautan reset lewat email (token ter-hash, sekali
// pakai, 60 menit). Anti-enumerasi + throttle ketat.
Route::get('/lupa-sandi', [AuthController::class, 'showForgotPassword'])->name('password.request');
Route::post('/lupa-sandi', [AuthController::class, 'sendResetLink'])
    ->middleware('throttle:5,1')->name('password.email');
Route::get('/reset-sandi/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
Route::post('/reset-sandi', [AuthController::class, 'resetPassword'])
    ->middleware('throttle:5,1')->name('password.reset.store');

// Link bagikan denah duduk untuk peserta (read-only, tanpa login).
Route::get('/denah/{token}', [SeatMapController::class, 'publicShow'])->name('seat-maps.public');

// Tanda tangan invoice privat: hanya lewat URL bertanda tangan sementara.
Route::get('/tanda-tangan-snapshot', [InvoiceSignerController::class, 'signatureSnapshotFile'])
    ->middleware('signed')->name('invoice-signers.signature-snapshot');
Route::get('/tanda-tangan/{signer}', [InvoiceSignerController::class, 'signatureFile'])
    ->middleware('signed')->name('invoice-signers.signature');

Route::middleware(['auth', 'password.changed'])->group(function () {

    Route::get('/team-chat', [TeamChatController::class, 'page'])->name('team-chat.index');
    Route::prefix('team-chat')->name('team-chat.')->group(function () {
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

    Route::get('/biaya-trip/{expense}/struk', [ExpenseReceiptController::class, 'show'])
        ->whereNumber('expense')->name('expenses.receipt');

    // Pencarian global: hasil dibatasi role di controller
    // (operasional vs marketing tidak pernah tercampur).
    Route::get('/cari', [SearchController::class, 'index'])->name('search.index');
    // Overlay pencarian live di header: JSON, hasil dibatasi role
    // yang sama persis dengan halaman /cari.
    Route::get('/cari/live', [SearchController::class, 'live'])
        ->middleware('throttle:120,1')->name('search.live');
    // Settings: Audit Log, Cadangan Data, Sesi Perangkat, Reminder
    // H-5, Ganti Password dikumpulkan di sini (item operasional
    // hanya tampil untuk role operasional).
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::get('/aplikasi-android', [StaffAndroidController::class, 'index'])
        ->middleware('throttle:staff-app-page')->name('staff-android.index');
    Route::get('/aplikasi-android/unduh', [StaffAndroidController::class, 'download'])
        ->middleware('throttle:staff-app-download')->name('staff-android.download');
    // Menu utama per user (dock + sidebar), pilihan dibatasi role.
    Route::post('/settings/menu', [SettingsController::class, 'updateMenu'])->name('settings.menu.update');
    Route::post('/settings/menu/reset', [SettingsController::class, 'resetMenu'])->name('settings.menu.reset');
    Route::get('/ganti-password', [AuthController::class, 'showChangePassword'])->name('password.edit');
    Route::put('/ganti-password', [AuthController::class, 'changePassword'])
        ->middleware('throttle:change-password')->name('password.update');

    // Role operasional (adminsyifa): semua operasional, TANPA
    // Digital Marketing. Akun marketing ditolak middleware role.
    Route::middleware('role:operasional')->group(function () {
        Route::get('/audit-log', [AuditLogController::class, 'index'])->name('audit-log.index');
        // Beranda operasional = Dashboard ringkasan; Daftar Trip
        // halaman sendiri supaya login tidak langsung masuk daftar.
        Route::get('/daftar-trip', [TripController::class, 'index'])->name('trips.index');
        // Buat Paket: AI wisata + kalkulator harga + database Harga Vendor.
        Route::get('/buat-paket', [TourPackageController::class, 'index'])->name('packages.index');
        Route::get('/buat-paket/baru', [TourPackageController::class, 'create'])->name('packages.create');
        Route::post('/buat-paket', [TourPackageController::class, 'store'])->name('packages.store');
        // Chat Elena Travel ✈️ sebelum paket ada (daftar & halaman baru): hasil chat jadi draft paket.
        Route::post('/buat-paket/ai-chat', [TourPackageController::class, 'aiChatDraft'])->middleware('throttle:ai-chat')->name('packages.ai-chat-draft');
        Route::get('/buat-paket/{package}', [TourPackageController::class, 'show'])->name('packages.show');
        Route::get('/buat-paket/{package}/edit', [TourPackageController::class, 'edit'])->name('packages.edit');
        Route::put('/buat-paket/{package}', [TourPackageController::class, 'update'])->name('packages.update');
        Route::delete('/buat-paket/{package}', [TourPackageController::class, 'destroy'])->name('packages.destroy');
        Route::post('/buat-paket/{package}/duplikat', [TourPackageController::class, 'duplicate'])->name('packages.duplicate');
        Route::get('/buat-paket/{package}/cetak', [TourPackageController::class, 'print'])->name('packages.print');
        Route::get('/buat-paket/{package}/whatsapp', [TourPackageController::class, 'whatsapp'])->name('packages.whatsapp');
        Route::post('/buat-paket/{package}/ai-image', [TourPackageController::class, 'aiImage'])->middleware('throttle:ai-image')->name('packages.ai-image');
        Route::post('/buat-paket/{package}/ai-video-prompt', [TourPackageController::class, 'aiVideoPrompt'])->middleware('throttle:sensitive-web')->name('packages.ai-video-prompt');
        Route::get('/buat-paket/{package}/promo-image', [TourPackageController::class, 'promoImage'])->middleware('throttle:sensitive-web')->name('packages.promo-image');
        Route::post('/buat-paket/{package}/ai-chat', [TourPackageController::class, 'aiChat'])->middleware('throttle:ai-chat')->name('packages.ai-chat');
        // Memori Elena Travel ✈️: preferensi/gaya/koreksi/riwayat deal, bisa dilihat & dihapus user.
        Route::get('/memori-elena', [AiMemoryController::class, 'index'])->name('ai-memories.index');
        Route::post('/memori-elena', [AiMemoryController::class, 'store'])->name('ai-memories.store');
        Route::post('/memori-elena/{memory}/toggle', [AiMemoryController::class, 'toggle'])->name('ai-memories.toggle');
        Route::delete('/memori-elena/{memory}', [AiMemoryController::class, 'destroy'])->name('ai-memories.destroy');
        // Alias lama agar tautan/bookmark sebelumnya tetap berfungsi.
        Route::get('/memori-masbro', [AiMemoryController::class, 'index']);
        Route::post('/memori-masbro', [AiMemoryController::class, 'store']);
        Route::post('/memori-masbro/{memory}/toggle', [AiMemoryController::class, 'toggle']);
        Route::delete('/memori-masbro/{memory}', [AiMemoryController::class, 'destroy']);
        Route::get('/harga-vendor', [VendorPriceController::class, 'index'])->name('vendor-prices.index');
        Route::post('/harga-vendor', [VendorPriceController::class, 'store'])->name('vendor-prices.store');
        Route::put('/harga-vendor/{vendorPrice}', [VendorPriceController::class, 'update'])->name('vendor-prices.update');
        Route::delete('/harga-vendor/{vendorPrice}', [VendorPriceController::class, 'destroy'])->name('vendor-prices.destroy');
        Route::get('/keuangan', [FinanceController::class, 'index'])->name('keuangan.index');
        // Buku Panduan peserta: isi bisa diganti keseluruhan, pratinjau live, unduh PDF/DOCX.
        Route::get('/buku-panduan', [GuidebookController::class, 'index'])->name('guidebooks.index');
        Route::get('/buku-panduan/buat', [GuidebookController::class, 'create'])->name('guidebooks.create');
        Route::post('/buku-panduan', [GuidebookController::class, 'store'])->name('guidebooks.store');
        Route::get('/buku-panduan/{guidebook}/edit', [GuidebookController::class, 'edit'])->name('guidebooks.edit');
        Route::put('/buku-panduan/{guidebook}', [GuidebookController::class, 'update'])->name('guidebooks.update');
        Route::delete('/buku-panduan/{guidebook}', [GuidebookController::class, 'destroy'])->name('guidebooks.destroy');
        Route::get('/buku-panduan/{guidebook}/cetak', [GuidebookController::class, 'print'])->name('guidebooks.print');
        Route::get('/buku-panduan/{guidebook}/docx', [GuidebookController::class, 'docx'])->name('guidebooks.docx');
        Route::get('/trips/create', [TripController::class, 'create'])->name('trips.create');
        Route::post('/trips', [TripController::class, 'store'])->name('trips.store');
        Route::get('/trips/{trip}', [TripController::class, 'show'])->name('trips.show');
        Route::get('/trips/{trip}/edit', [TripController::class, 'edit'])->name('trips.edit');
        Route::put('/trips/{trip}', [TripController::class, 'update'])->name('trips.update');
        Route::delete('/trips/{trip}', [TripController::class, 'destroy'])->name('trips.destroy');

        Route::post('/trips/{trip}/participants', [ParticipantController::class, 'store'])->name('participants.store');
        Route::put('/participants/{participant}', [ParticipantController::class, 'update'])->name('participants.update');
        Route::delete('/participants/{participant}', [ParticipantController::class, 'destroy'])->name('participants.destroy');

        Route::post('/participants/{participant}/payments', [PaymentController::class, 'store'])->name('payments.store');
        Route::post('/participants/{participant}/pay-off', [PaymentController::class, 'payOff'])->name('payments.payOff');
        Route::delete('/payments/{payment}', [PaymentController::class, 'destroy'])->name('payments.destroy');

        Route::get('/participants/{participant}/invoice', [InvoiceController::class, 'show'])->name('participants.invoice');
        Route::post('/participants/{participant}/invoice/terbitkan', [InvoiceController::class, 'issue'])->name('participants.invoice.issue');
        Route::put('/participants/{participant}/invoice', [InvoiceController::class, 'update'])->name('participants.invoice.update');
        // Invoice Advance: buat invoice sendiri satu per satu, bebas apa saja
        // (open trip, sewa bus, gathering, study tour, event, jasa lain).
        // Modul ala InvoiceTemple: Estimates, Purchase Orders, Inventory, Receipts.
        Route::get('/invoice-advance/estimates', [TempleController::class, 'estimates'])->name('invoices.advance.estimates.index');
        Route::get('/invoice-advance/estimates/buat', [TempleController::class, 'estimateCreate'])->name('invoices.advance.estimates.create');
        Route::post('/invoice-advance/estimates', [TempleController::class, 'estimateStore'])->name('invoices.advance.estimates.store');
        Route::get('/invoice-advance/estimates/{estimate}', [TempleController::class, 'estimateShow'])->name('invoices.advance.estimates.show');
        Route::get('/invoice-advance/estimates/{estimate}/edit', [TempleController::class, 'estimateEdit'])->name('invoices.advance.estimates.edit');
        Route::put('/invoice-advance/estimates/{estimate}', [TempleController::class, 'estimateUpdate'])->name('invoices.advance.estimates.update');
        Route::delete('/invoice-advance/estimates/{estimate}', [TempleController::class, 'estimateDestroy'])->name('invoices.advance.estimates.destroy');
        Route::post('/invoice-advance/estimates/{estimate}/convert', [TempleController::class, 'estimateConvert'])->name('invoices.advance.estimates.convert');
        Route::get('/invoice-advance/purchase-orders', [TempleController::class, 'purchaseOrders'])->name('invoices.advance.purchase-orders.index');
        Route::get('/invoice-advance/purchase-orders/buat', [TempleController::class, 'purchaseOrderCreate'])->name('invoices.advance.purchase-orders.create');
        Route::post('/invoice-advance/purchase-orders', [TempleController::class, 'purchaseOrderStore'])->name('invoices.advance.purchase-orders.store');
        Route::get('/invoice-advance/purchase-orders/{purchaseOrder}', [TempleController::class, 'purchaseOrderShow'])->name('invoices.advance.purchase-orders.show');
        Route::get('/invoice-advance/purchase-orders/{purchaseOrder}/edit', [TempleController::class, 'purchaseOrderEdit'])->name('invoices.advance.purchase-orders.edit');
        Route::put('/invoice-advance/purchase-orders/{purchaseOrder}', [TempleController::class, 'purchaseOrderUpdate'])->name('invoices.advance.purchase-orders.update');
        Route::delete('/invoice-advance/purchase-orders/{purchaseOrder}', [TempleController::class, 'purchaseOrderDestroy'])->name('invoices.advance.purchase-orders.destroy');
        Route::post('/invoice-advance/purchase-orders/{purchaseOrder}/convert', [TempleController::class, 'purchaseOrderConvert'])->name('invoices.advance.purchase-orders.convert');
        Route::get('/invoice-advance/inventory', [TempleController::class, 'inventory'])->name('invoices.advance.inventory.index');
        Route::post('/invoice-advance/inventory', [TempleController::class, 'inventoryStore'])->name('invoices.advance.inventory.store');
        Route::put('/invoice-advance/inventory/{inventoryItem}', [TempleController::class, 'inventoryUpdate'])->name('invoices.advance.inventory.update');
        Route::delete('/invoice-advance/inventory/{inventoryItem}', [TempleController::class, 'inventoryDestroy'])->name('invoices.advance.inventory.destroy');
        Route::post('/invoice-advance/inventory/{inventoryItem}/movements', [TempleController::class, 'inventoryMovement'])->name('invoices.advance.inventory.movement');
        Route::get('/invoice-advance/receipts', [TempleController::class, 'receipts'])->name('invoices.advance.receipts.index');
        Route::post('/invoice-advance/receipts', [TempleController::class, 'receiptStore'])->name('invoices.advance.receipts.store');
        Route::get('/invoice-advance/receipts/{receipt}', [TempleController::class, 'receiptShow'])->name('invoices.advance.receipts.show');
        Route::delete('/invoice-advance/receipts/{receipt}', [TempleController::class, 'receiptDestroy'])->name('invoices.advance.receipts.destroy');
        Route::get('/invoice-dashboard', [InvoiceDashboardController::class, 'index'])->name('invoices.dashboard');
        Route::get('/invoice-advance', [ManualInvoiceController::class, 'index'])->name('invoices.advance.index');
        Route::get('/invoice-advance/buat', [ManualInvoiceController::class, 'create'])->name('invoices.advance.create');
        Route::post('/invoice-advance', [ManualInvoiceController::class, 'store'])->name('invoices.advance.store');
        Route::get('/invoice-advance/{manualInvoice}', [ManualInvoiceController::class, 'show'])->name('invoices.advance.show');
        Route::get('/invoice-advance/{manualInvoice}/edit', [ManualInvoiceController::class, 'edit'])->name('invoices.advance.edit');
        Route::put('/invoice-advance/{manualInvoice}', [ManualInvoiceController::class, 'update'])->name('invoices.advance.update');
        Route::delete('/invoice-advance/{manualInvoice}', [ManualInvoiceController::class, 'destroy'])->name('invoices.advance.destroy');
        Route::get('/pengaturan-invoice', [InvoiceSettingController::class, 'edit'])->name('invoice-settings.edit');
        Route::put('/pengaturan-invoice', [InvoiceSettingController::class, 'update'])->name('invoice-settings.update');
        Route::post('/pengaturan-invoice/penanda-tangan', [InvoiceSignerController::class, 'store'])->name('invoice-signers.store');
        Route::put('/pengaturan-invoice/penanda-tangan/{signer}', [InvoiceSignerController::class, 'update'])->name('invoice-signers.update');
        Route::post('/pengaturan-invoice/penanda-tangan/{signer}/default', [InvoiceSignerController::class, 'makeDefault'])->name('invoice-signers.default');
        Route::delete('/pengaturan-invoice/penanda-tangan/{signer}', [InvoiceSignerController::class, 'destroy'])->name('invoice-signers.destroy');
        Route::get('/reminders', [ReminderController::class, 'index'])->name('reminders.index');
        // Catatan peserta + notifikasi admin (lonceng, peserta baru/pembayaran/reminder H-5).
        Route::post('/participants/{participant}/notes', [ParticipantNoteController::class, 'store'])->name('participants.notes.store');
        Route::put('/notes/{note}', [ParticipantNoteController::class, 'update'])->name('notes.update');
        Route::delete('/notes/{note}', [ParticipantNoteController::class, 'destroy'])->name('notes.destroy');
        Route::get('/backups', [BackupController::class, 'index'])->name('backups.index');
        Route::post('/backups', [BackupController::class, 'store'])->middleware('throttle:6,60')->name('backups.store');
        Route::get('/backups/{name}/download', [BackupController::class, 'download'])->middleware('throttle:backup-download')->name('backups.download');
        Route::get('/trips/{trip}/import/template', [ParticipantImportController::class, 'template'])->name('participants.import.template');
        Route::post('/trips/{trip}/import/preview', [ParticipantImportController::class, 'preview'])->middleware('throttle:sensitive-web')->name('participants.import.preview');
        Route::post('/trips/{trip}/import', [ParticipantImportController::class, 'store'])->middleware('throttle:sensitive-web')->name('participants.import.store');
        Route::post('/participants/{participant}/refund', [ParticipantController::class, 'refund'])->name('participants.refund');
        Route::post('/participants/{participant}/reschedule', [ParticipantController::class, 'reschedule'])->name('participants.reschedule');
        Route::get('/participants/{participant}/pilih-kursi', [SeatMapController::class, 'pick'])->name('participants.seats.pick');
        Route::post('/participants/{participant}/pilih-kursi', [SeatMapController::class, 'storePick'])->name('participants.seats.store');
        Route::get('/trips/{trip}/denah-duduk', [SeatMapController::class, 'show'])->name('seat-maps.show');
        Route::put('/trips/{trip}/denah-duduk', [SeatMapController::class, 'update'])->name('seat-maps.update');
        Route::put('/trips/{trip}/denah-duduk/kursi/{seat}', [SeatMapController::class, 'assign'])->whereNumber('seat')->name('seat-maps.assign');
        Route::delete('/trips/{trip}/denah-duduk/kursi/{seat}', [SeatMapController::class, 'clear'])->whereNumber('seat')->name('seat-maps.clear');
        Route::post('/trips/{trip}/denah-duduk/tukar', [SeatMapController::class, 'swap'])->name('seat-maps.swap');
        Route::post('/trips/{trip}/denah-duduk/isi-otomatis', [SeatMapController::class, 'autoFill'])->name('seat-maps.autoFill');
        Route::post('/trips/{trip}/denah-duduk/kosongkan-semua', [SeatMapController::class, 'clearAll'])->name('seat-maps.clearAll');
        Route::post('/trips/{trip}/denah-duduk/link-baru', [SeatMapController::class, 'resetShare'])->name('seat-maps.resetShare');
    }); // akhir role operasional

    // Role marketing (adminzahran): HANYA Digital Marketing —
    // pusat konten, pengingat posting, bank ide, laporan bulanan.
    Route::middleware('role:marketing')->group(function () {
        Route::get('/marketing', [MarketingController::class, 'index'])->name('marketing.index');
        Route::get('/marketing/konten/baru', [MarketingController::class, 'create'])->name('marketing.contents.create');
        Route::post('/marketing/konten', [MarketingController::class, 'store'])->name('marketing.contents.store');
        Route::get('/marketing/konten/{content}/edit', [MarketingController::class, 'edit'])->name('marketing.contents.edit');
        Route::put('/marketing/konten/{content}', [MarketingController::class, 'update'])->name('marketing.contents.update');
        Route::delete('/marketing/konten/{content}', [MarketingController::class, 'destroy'])->name('marketing.contents.destroy');
        Route::post('/marketing/konten/{content}/terposting', [MarketingController::class, 'markPosted'])->name('marketing.contents.markPosted');
        Route::get('/marketing/bank-ide', [ContentIdeaController::class, 'index'])->name('marketing.ideas.index');
        Route::post('/marketing/bank-ide', [ContentIdeaController::class, 'store'])->name('marketing.ideas.store');
        Route::put('/marketing/bank-ide/{idea}', [ContentIdeaController::class, 'update'])->name('marketing.ideas.update');
        Route::delete('/marketing/bank-ide/{idea}', [ContentIdeaController::class, 'destroy'])->name('marketing.ideas.destroy');
        Route::post('/marketing/bank-ide/{idea}/jadikan-konten', [ContentIdeaController::class, 'convert'])->name('marketing.ideas.convert');
        Route::get('/marketing/strategi', [MarketingController::class, 'strategy'])->name('marketing.strategy');
        Route::get('/marketing/laporan', [MarketingReportController::class, 'show'])->name('marketing.report');
        Route::put('/marketing/laporan/follower', [MarketingReportController::class, 'updateStat'])->name('marketing.report.stat');
        Route::get('/marketing/laporan.csv', [MarketingReportController::class, 'csv'])->name('marketing.report.csv');
    }); // akhir role marketing

    Route::middleware('role:operasional')->group(function () {
        // Sampah: pulihkan / hapus permanen trip & peserta soft-deleted.
        Route::get('/sampah', [TrashController::class, 'index'])->name('trash.index');
        Route::post('/sampah/trips/{trip}/pulihkan', [TrashController::class, 'restoreTrip'])->whereNumber('trip')->name('trash.trips.restore');
        Route::delete('/sampah/trips/{trip}', [TrashController::class, 'forceDeleteTrip'])->whereNumber('trip')->name('trash.trips.forceDelete');
        Route::post('/sampah/participants/{participant}/pulihkan', [TrashController::class, 'restoreParticipant'])->whereNumber('participant')->name('trash.participants.restore');
        Route::delete('/sampah/participants/{participant}', [TrashController::class, 'forceDeleteParticipant'])->whereNumber('participant')->name('trash.participants.forceDelete');
        Route::post('/sampah/manual-invoices/{manualInvoice}/pulihkan', [TrashController::class, 'restoreManualInvoice'])->whereNumber('manualInvoice')->name('trash.manual-invoices.restore');
        Route::delete('/sampah/manual-invoices/{manualInvoice}', [TrashController::class, 'forceDeleteManualInvoice'])->whereNumber('manualInvoice')->name('trash.manual-invoices.forceDelete');
        Route::post('/sampah/estimates/{estimate}/pulihkan', [TrashController::class, 'restoreEstimate'])->whereNumber('estimate')->name('trash.estimates.restore');
        Route::delete('/sampah/estimates/{estimate}', [TrashController::class, 'forceDeleteEstimate'])->whereNumber('estimate')->name('trash.estimates.forceDelete');
        Route::post('/sampah/purchase-orders/{purchaseOrder}/pulihkan', [TrashController::class, 'restorePurchaseOrder'])->whereNumber('purchaseOrder')->name('trash.purchase-orders.restore');
        Route::delete('/sampah/purchase-orders/{purchaseOrder}', [TrashController::class, 'forceDeletePurchaseOrder'])->whereNumber('purchaseOrder')->name('trash.purchase-orders.forceDelete');
        Route::post('/sampah/inventory-items/{inventoryItem}/pulihkan', [TrashController::class, 'restoreInventoryItem'])->whereNumber('inventoryItem')->name('trash.inventory-items.restore');
        Route::delete('/sampah/inventory-items/{inventoryItem}', [TrashController::class, 'forceDeleteInventoryItem'])->whereNumber('inventoryItem')->name('trash.inventory-items.forceDelete');
        Route::post('/sampah/receipts/{receipt}/pulihkan', [TrashController::class, 'restoreReceipt'])->whereNumber('receipt')->name('trash.receipts.restore');
        Route::delete('/sampah/receipts/{receipt}', [TrashController::class, 'forceDeleteReceipt'])->whereNumber('receipt')->name('trash.receipts.forceDelete');
    }); // akhir role operasional (sampah)

    // Token API milik akun yang login (kedua role): daftar + cabut.
    Route::get('/token-api', [ApiTokenController::class, 'index'])->name('api-tokens.index');
    Route::delete('/token-api/{token}', [ApiTokenController::class, 'destroy'])->whereNumber('token')->name('api-tokens.destroy');
    Route::post('/token-api/cabut-semua', [ApiTokenController::class, 'revokeAll'])->name('api-tokens.revokeAll');

    Route::middleware('role:operasional')->group(function () {
        Route::get('/trips/{trip}/report', [ReportController::class, 'show'])->name('trips.report');
        Route::get('/trips/{trip}/manifest.csv', [ReportController::class, 'csv'])->name('trips.csv');
    }); // akhir role operasional (laporan)

    // Peta + status sharelock semua orang: SEMUA akun yang
    // login (owner/operasional/marketing/tour leader) bisa
    // melihat pin siapa yang nyala/basi dan daftar siapa yang
    // mati (tanpa koordinat). Tamu tanpa login tidak bisa.
    Route::get('/sharelock', [TourLeaderController::class, 'sharelockStatus'])
        ->name('sharelock.index');
    Route::get('/sharelock/data', [TourLeaderController::class, 'sharelockStatusJson'])
        ->name('sharelock.data');

    // Lapangan: laporan mandiri + sharelock/SOS tanpa
    // penugasan; trip penugasan lama tetap bisa dibuka; Pantau
    // untuk Pak Rizal (owner) + Teh Syifa (operasional).
    Route::middleware('role:tour_leader')->group(function () {
        Route::get('/trip-saya', [TourLeaderController::class, 'index'])->name('tour-leader.index');
        // Profil sendiri (sebelum {trip} agar 'profil' tidak
        // tertangkap sebagai id trip).
        Route::get('/trip-saya/profil', [TourLeaderController::class, 'profile'])->name('tour-leader.profile');
        Route::post('/trip-saya/profil', [TourLeaderController::class, 'updateProfile'])->name('tour-leader.profile.update');
        // Sharelock global satu tombol dari beranda TL
        // (tanpa harus membuka trip dulu).
        Route::post('/trip-saya/lokasi', [TourLeaderController::class, 'updateOwnLocation'])
            ->middleware('throttle:120,1')->name('tour-leader.location.own');
        Route::post('/trip-saya/lokasi/berhenti', [TourLeaderController::class, 'stopOwnSharing'])
            ->name('tour-leader.location.own.stop');
        Route::post('/trip-saya/lokasi/perpanjang', [TourLeaderController::class, 'extendOwnSharing'])
            ->name('tour-leader.location.own.extend');
        // SOS global tanpa trip/penugasan: darurat tidak
        // menunggu admin menugaskan trip dulu.
        Route::post('/trip-saya/sos', [TourLeaderController::class, 'sosOwn'])
            ->middleware('throttle:20,1')->name('tour-leader.sos.own');
        Route::get('/trip-saya/{trip}', [TourLeaderController::class, 'show'])->name('tour-leader.show');
        Route::post('/trip-saya/{trip}/lokasi', [TourLeaderController::class, 'updateLocation'])
            ->middleware('throttle:120,1')->name('tour-leader.location');
        Route::post('/trip-saya/{trip}/lokasi/berhenti', [TourLeaderController::class, 'stopSharing'])
            ->name('tour-leader.location.stop');
        Route::post('/trip-saya/{trip}/sos', [TourLeaderController::class, 'sos'])
            ->middleware('throttle:20,1')->name('tour-leader.sos');
        Route::post('/trip-saya/{trip}/biaya', [TourLeaderController::class, 'storeExpense'])
            ->name('tour-leader.expenses.store');
        Route::delete('/biaya-trip/{expense}', [TourLeaderController::class, 'destroyExpense'])
            ->name('tour-leader.expenses.destroy');
    });
    // Laporan trip MANDIRI tour leader: TL membuat laporan
    // sendiri (tanggal + nama trip bebas ketik) tanpa
    // penugasan admin; Owner/Admin/marketing melihat daftar
    // + detail (marketing read-only). Kepemilikan ditegakkan
    // controller, bukan cuma menu.
    Route::get('/laporan-trip', [TourLeaderReportController::class, 'index'])
        ->name('tour-leader-reports.index');
    Route::get('/laporan-trip/buat', [TourLeaderReportController::class, 'create'])
        ->name('tour-leader-reports.create');
    Route::post('/laporan-trip', [TourLeaderReportController::class, 'store'])
        ->name('tour-leader-reports.store');
    Route::get('/laporan-trip/{report}', [TourLeaderReportController::class, 'show'])
        ->whereNumber('report')->name('tour-leader-reports.show');
    Route::get('/laporan-trip/{report}/edit', [TourLeaderReportController::class, 'edit'])
        ->whereNumber('report')->name('tour-leader-reports.edit');
    Route::put('/laporan-trip/{report}', [TourLeaderReportController::class, 'update'])
        ->whereNumber('report')->name('tour-leader-reports.update');
    Route::delete('/laporan-trip/{report}', [TourLeaderReportController::class, 'destroy'])
        ->whereNumber('report')->name('tour-leader-reports.destroy');
    Route::post('/laporan-trip/{report}/biaya', [TourLeaderReportController::class, 'storeExpense'])
        ->whereNumber('report')->name('tour-leader-reports.expenses.store');
    Route::delete('/laporan-trip/{report}/biaya/{expense}', [TourLeaderReportController::class, 'destroyExpense'])
        ->whereNumber(['report', 'expense'])->name('tour-leader-reports.expenses.destroy');

    // Pantau + notifikasi: Pak Rizal (owner), Teh Syifa
    // (operasional), Zahran (marketing) sama-sama memantau;
    // mengelola lapangan hanya owner + operasional
    // (canManageField di controller), marketing lihat saja
    // dan notifikasinya hanya SOS miliknya.
    Route::middleware('role:monitor')->group(function () {
        Route::get('/notifikasi', [NotificationController::class, 'index'])->name('notifications.index');
        Route::get('/notifikasi/belum-dibaca', [NotificationController::class, 'unread'])->name('notifications.unread');
        Route::post('/notifikasi/baca-semua', [NotificationController::class, 'markAllRead'])->name('notifications.readAll');
        Route::get('/notifikasi/{notification}/buka', [NotificationController::class, 'open'])->name('notifications.open');
        Route::post('/notifikasi/{notification}/baca', [NotificationController::class, 'markRead'])->name('notifications.read');
        Route::get('/pantau', [TourLeaderController::class, 'pantau'])->name('pantau.index');
        Route::get('/pantau/data', [TourLeaderController::class, 'pantauDataJson'])->name('pantau.data');
        Route::post('/pantau/sos/{sos}/tangani', [TourLeaderController::class, 'acknowledgeSos'])->name('pantau.sos.ack');
        Route::post('/pantau/sos/{sos}/selesai', [TourLeaderController::class, 'resolveSos'])->name('pantau.sos.resolve');
        Route::post('/pantau/tugaskan', [TourLeaderController::class, 'assign'])->name('pantau.assign');
        Route::delete('/pantau/tugaskan/{trip}/{user}', [TourLeaderController::class, 'unassign'])->name('pantau.unassign');
        Route::post('/pantau/akun', [TourLeaderController::class, 'storeAccount'])->name('pantau.accounts.store');
        Route::post('/pantau/akun/{user}/reset-password', [TourLeaderController::class, 'resetAccountPassword'])
            ->name('pantau.accounts.reset-password');
        // Rapikan username akun permanen lama (pakrizal /
        // huruf kecil) ke bentuk persis OwnerBarokah/Risman/
        // Asep/Sahrul tanpa membuat akun dobel.
        Route::post('/pantau/akun/{user}/rapikan-username', [TourLeaderController::class, 'renamePermanentAccount'])
            ->name('pantau.accounts.rename');
        Route::post('/pantau/profil/{user}', [TourLeaderController::class, 'updateLeaderProfile'])->name('pantau.profile.update');
        Route::post('/pantau/lokasi', [TourLeaderController::class, 'updateMonitorLocation'])
            ->middleware('throttle:120,1')->name('pantau.location');
        Route::post('/pantau/lokasi/berhenti', [TourLeaderController::class, 'stopMonitorSharing'])
            ->name('pantau.location.stop');
        Route::post('/pantau/lokasi/perpanjang', [TourLeaderController::class, 'extendMonitorSharing'])
            ->name('pantau.location.extend');
    });
});
