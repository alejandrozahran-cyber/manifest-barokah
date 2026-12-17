<?php

namespace App\Http\Controllers;

use App\Models\Estimate;
use App\Models\InventoryItem;
use App\Models\ManualInvoice;
use App\Models\Participant;
use App\Models\PurchaseOrder;
use App\Models\Receipt;
use App\Models\Trip;
use App\Support\ManualInvoices;
use App\Support\ParticipantActions;
use App\Support\TempleModules;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Sampah: trip, peserta, invoice Advance, dan modul Temple
 * (estimate, purchase order, inventory, kwitansi) yang
 * soft-deleted, bisa dipulihkan/dihapus permanen. Pulihkan PO
 * received menambahkan stok lagi; pulihkan kwitansi memasukkan
 * nominalnya lagi ke paid invoice.
 */
class TrashController extends Controller
{
    public function index(): View
    {
        return view('trash.index', [
            'trips' => Trip::onlyTrashed()->withCount(['participants' => fn ($q) => $q->withTrashed()])
                ->latest('deleted_at')->paginate(50, ['*'], 'trips_page'),
            'participants' => Participant::onlyTrashed()
                ->with(['trip' => fn ($q) => $q->withTrashed()])
                ->latest('deleted_at')->paginate(50, ['*'], 'participants_page'),
            'manualInvoices' => ManualInvoice::onlyTrashed()
                ->latest('deleted_at')->paginate(50, ['*'], 'invoices_page'),
            'estimates' => Estimate::onlyTrashed()
                ->latest('deleted_at')->paginate(50, ['*'], 'estimates_page'),
            'purchaseOrders' => PurchaseOrder::onlyTrashed()
                ->latest('deleted_at')->paginate(50, ['*'], 'purchase_orders_page'),
            'inventoryItems' => InventoryItem::onlyTrashed()
                ->latest('deleted_at')->paginate(50, ['*'], 'inventory_page'),
            'receipts' => Receipt::onlyTrashed()
                ->latest('deleted_at')->paginate(50, ['*'], 'receipts_page'),
        ]);
    }

    public function restoreTrip(int $trip): RedirectResponse
    {
        $restored = ParticipantActions::restoreTrip($trip);

        return back()->with('success', 'Trip "'.$restored->name.'" dipulihkan dari Sampah.');
    }

    public function forceDeleteTrip(int $trip): RedirectResponse
    {
        ParticipantActions::forceDeleteTrip($trip);

        return back()->with('success', 'Trip beserta manifestnya dihapus permanen.');
    }

    public function restoreParticipant(int $participant): RedirectResponse
    {
        $restored = ParticipantActions::restoreParticipant($participant);

        return back()->with('success', 'Peserta '.$restored->name.' dipulihkan dari Sampah.');
    }

    public function forceDeleteParticipant(int $participant): RedirectResponse
    {
        ParticipantActions::forceDeleteParticipant($participant);

        return back()->with('success', 'Peserta dihapus permanen.');
    }

    public function restoreManualInvoice(int $manualInvoice): RedirectResponse
    {
        $restored = ManualInvoices::restore($manualInvoice, '');

        return back()->with('success',
            'Invoice Advance No. '.$restored->invoice_no.' dipulihkan dari Sampah.');
    }

    public function forceDeleteManualInvoice(int $manualInvoice): RedirectResponse
    {
        ManualInvoices::forceDelete($manualInvoice, '');

        return back()->with('success', 'Invoice Advance dihapus permanen.');
    }

    public function restoreEstimate(int $estimate): RedirectResponse
    {
        $restored = TempleModules::restoreEstimate($estimate, '');

        return back()->with('success',
            'Estimate '.$restored->estimate_no.' dipulihkan dari Sampah.');
    }

    public function forceDeleteEstimate(int $estimate): RedirectResponse
    {
        TempleModules::forceDeleteEstimate($estimate, '');

        return back()->with('success', 'Estimate dihapus permanen.');
    }

    public function restorePurchaseOrder(int $purchaseOrder): RedirectResponse
    {
        $restored = TempleModules::restorePurchaseOrder($purchaseOrder, '');

        return back()->with('success',
            'Purchase Order '.$restored->po_no.' dipulihkan dari Sampah.');
    }

    public function forceDeletePurchaseOrder(int $purchaseOrder): RedirectResponse
    {
        TempleModules::forceDeletePurchaseOrder($purchaseOrder, '');

        return back()->with('success', 'Purchase Order dihapus permanen.');
    }

    public function restoreInventoryItem(int $inventoryItem): RedirectResponse
    {
        $restored = TempleModules::restoreInventoryItem($inventoryItem, '');

        return back()->with('success',
            'Item inventory '.$restored->name.' dipulihkan dari Sampah.');
    }

    public function forceDeleteInventoryItem(int $inventoryItem): RedirectResponse
    {
        TempleModules::forceDeleteInventoryItem($inventoryItem, '');

        return back()->with('success', 'Item inventory dihapus permanen.');
    }

    public function restoreReceipt(int $receipt): RedirectResponse
    {
        $restored = TempleModules::restoreReceipt($receipt, '');

        return back()->with('success',
            'Kwitansi '.$restored->receipt_no.' dipulihkan dari Sampah.');
    }

    public function forceDeleteReceipt(int $receipt): RedirectResponse
    {
        TempleModules::forceDeleteReceipt($receipt, '');

        return back()->with('success', 'Kwitansi dihapus permanen.');
    }
}
