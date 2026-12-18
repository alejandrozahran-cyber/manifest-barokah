<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Estimate;
use App\Models\InventoryItem;
use App\Models\ManualInvoice;
use App\Models\Participant;
use App\Models\PurchaseOrder;
use App\Models\Receipt;
use App\Models\Trip;
use App\Support\Idempotency;
use App\Support\ManualInvoices;
use App\Support\ParticipantActions;
use App\Support\TempleModules;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API Sampah untuk Flutter: daftar, pulihkan, hapus permanen.
 * Termasuk invoice Advance dan modul Temple (estimate, purchase
 * order, inventory, kwitansi). Pagination per jenis memakai
 * parameter trips_page/participants_page/invoices_page/
 * estimates_page/purchase_orders_page/inventory_page/receipts_page
 * (parameter page lama tetap diterima sebagai cadangan).
 */
class TrashController extends Controller
{
    use PresentsManifest;

    /** GET /api/trash */
    public function index(Request $request): JsonResponse
    {
        $perPage = min(100, max(1, $request->integer('per_page', 50)));
        $page = fn (string $name) => max(1, $request->integer($name, $request->integer('page', 1)));

        $trips = Trip::onlyTrashed()->latest('deleted_at')
            ->paginate($perPage, ['*'], 'trips_page', $page('trips_page'));
        $participants = Participant::onlyTrashed()
            ->with(['trip' => fn ($q) => $q->withTrashed()])
            ->latest('deleted_at')
            ->paginate($perPage, ['*'], 'participants_page', $page('participants_page'));
        $invoices = ManualInvoice::onlyTrashed()->latest('deleted_at')
            ->paginate($perPage, ['*'], 'invoices_page', $page('invoices_page'));
        $estimates = Estimate::onlyTrashed()->latest('deleted_at')
            ->paginate($perPage, ['*'], 'estimates_page', $page('estimates_page'));
        $purchaseOrders = PurchaseOrder::onlyTrashed()->latest('deleted_at')
            ->paginate($perPage, ['*'], 'purchase_orders_page', $page('purchase_orders_page'));
        $inventory = InventoryItem::onlyTrashed()->latest('deleted_at')
            ->paginate($perPage, ['*'], 'inventory_page', $page('inventory_page'));
        $receipts = Receipt::onlyTrashed()->latest('deleted_at')
            ->paginate($perPage, ['*'], 'receipts_page', $page('receipts_page'));

        $meta = fn (LengthAwarePaginator $p) => [
            'current_page' => $p->currentPage(),
            'per_page' => $p->perPage(),
            'total' => $p->total(),
            'last_page' => $p->lastPage(),
        ];

        return response()->json([
            'data' => [
                'trips' => $trips->getCollection()->map(fn (Trip $t) => [
                    'id' => $t->id, 'name' => $t->name,
                    'departure_date' => $t->departure_date->toDateString(),
                    'deleted_at' => $t->deleted_at?->toIso8601String(),
                ])->values()->all(),
                'participants' => $participants->getCollection()->map(fn (Participant $p) => [
                    'id' => $p->id, 'trip_id' => $p->trip_id,
                    'trip_name' => $p->trip?->name, 'name' => $p->name,
                    'pax' => (int) $p->pax,
                    'deleted_at' => $p->deleted_at?->toIso8601String(),
                ])->values()->all(),
                'manual_invoices' => $invoices->getCollection()->map(fn (ManualInvoice $i) => [
                    'id' => $i->id, 'invoice_no' => $i->invoice_no,
                    'client_name' => $i->client_name, 'total' => (int) $i->total,
                    'paid' => (int) $i->paid_amount,
                    'deleted_at' => $i->deleted_at?->toIso8601String(),
                ])->values()->all(),
                'estimates' => $estimates->getCollection()->map(fn (Estimate $e) => [
                    'id' => $e->id, 'estimate_no' => $e->estimate_no,
                    'client_name' => $e->client_name, 'total' => (int) $e->total,
                    'status' => $e->status,
                    'deleted_at' => $e->deleted_at?->toIso8601String(),
                ])->values()->all(),
                'purchase_orders' => $purchaseOrders->getCollection()->map(fn (PurchaseOrder $p) => [
                    'id' => $p->id, 'po_no' => $p->po_no,
                    'vendor_name' => $p->vendor_name, 'total' => (int) $p->total,
                    'status' => $p->status,
                    'deleted_at' => $p->deleted_at?->toIso8601String(),
                ])->values()->all(),
                'inventory_items' => $inventory->getCollection()->map(fn (InventoryItem $i) => [
                    'id' => $i->id, 'name' => $i->name, 'sku' => $i->sku,
                    'stock' => $i->stockValue(), 'unit' => $i->unit,
                    'deleted_at' => $i->deleted_at?->toIso8601String(),
                ])->values()->all(),
                'receipts' => $receipts->getCollection()->map(fn (Receipt $r) => [
                    'id' => $r->id, 'receipt_no' => $r->receipt_no,
                    'client_name' => $r->client_name, 'amount' => (int) $r->amount,
                    'manual_invoice_id' => $r->manual_invoice_id,
                    'deleted_at' => $r->deleted_at?->toIso8601String(),
                ])->values()->all(),
            ],
            'meta' => [
                'trips_total' => $trips->total(),
                'participants_total' => $participants->total(),
                'manual_invoices_total' => $invoices->total(),
                'estimates_total' => $estimates->total(),
                'purchase_orders_total' => $purchaseOrders->total(),
                'inventory_items_total' => $inventory->total(),
                'receipts_total' => $receipts->total(),
                'per_page' => $perPage,
                'pagination' => [
                    'trips' => $meta($trips),
                    'participants' => $meta($participants),
                    'manual_invoices' => $meta($invoices),
                    'estimates' => $meta($estimates),
                    'purchase_orders' => $meta($purchaseOrders),
                    'inventory_items' => $meta($inventory),
                    'receipts' => $meta($receipts),
                ],
            ],
            'message' => 'Isi Sampah (soft-delete).',
        ]);
    }

    public function restoreTrip(Request $request, int $trip): JsonResponse
    {
        return Idempotency::api($request, 'trash.trip.restore.'.$trip,
            function () use ($trip) {
                $restored = ParticipantActions::restoreTrip($trip, ' lewat API');

                return response()->json([
                    'data' => $this->tripArray($restored),
                    'message' => 'Trip "'.$restored->name.'" dipulihkan dari Sampah.',
                ]);
            });
    }

    public function forceDeleteTrip(Request $request, int $trip): JsonResponse
    {
        return Idempotency::api($request, 'trash.trip.force_delete.'.$trip,
            function () use ($trip) {
                ParticipantActions::forceDeleteTrip($trip, ' lewat API');

                return response()->json(['message' => 'Trip beserta manifestnya dihapus permanen.']);
            });
    }

    public function restoreParticipant(Request $request, int $participant): JsonResponse
    {
        return Idempotency::api($request, 'trash.participant.restore.'.$participant,
            function () use ($participant) {
                $restored = ParticipantActions::restoreParticipant($participant, ' lewat API');
                $restored->load('trip', 'payments');

                return response()->json([
                    'data' => $this->participantArray($restored),
                    'message' => 'Peserta '.$restored->name.' dipulihkan dari Sampah.',
                ]);
            });
    }

    public function forceDeleteParticipant(Request $request, int $participant): JsonResponse
    {
        return Idempotency::api($request, 'trash.participant.force_delete.'.$participant,
            function () use ($participant) {
                ParticipantActions::forceDeleteParticipant($participant, ' lewat API');

                return response()->json(['message' => 'Peserta dihapus permanen.']);
            });
    }

    public function restoreManualInvoice(Request $request, int $manualInvoice): JsonResponse
    {
        return Idempotency::api($request, 'trash.manual_invoice.restore.'.$manualInvoice,
            function () use ($manualInvoice) {
                $restored = ManualInvoices::restore($manualInvoice, ' lewat API');

                return response()->json([
                    'data' => $restored->toApiArray(),
                    'message' => 'Invoice Advance No. '.$restored->invoice_no
                        .' dipulihkan dari Sampah.',
                ]);
            });
    }

    public function forceDeleteManualInvoice(Request $request, int $manualInvoice): JsonResponse
    {
        return Idempotency::api($request, 'trash.manual_invoice.force_delete.'.$manualInvoice,
            function () use ($manualInvoice) {
                ManualInvoices::forceDelete($manualInvoice, ' lewat API');

                return response()->json(['message' => 'Invoice Advance dihapus permanen.']);
            });
    }

    public function restoreEstimate(Request $request, int $estimate): JsonResponse
    {
        return Idempotency::api($request, 'trash.estimate.restore.'.$estimate,
            function () use ($estimate) {
                $restored = TempleModules::restoreEstimate($estimate, ' lewat API');

                return response()->json([
                    'data' => $restored->toApiArray(),
                    'message' => 'Estimate '.$restored->estimate_no.' dipulihkan dari Sampah.',
                ]);
            });
    }

    public function forceDeleteEstimate(Request $request, int $estimate): JsonResponse
    {
        return Idempotency::api($request, 'trash.estimate.force_delete.'.$estimate,
            function () use ($estimate) {
                TempleModules::forceDeleteEstimate($estimate, ' lewat API');

                return response()->json(['message' => 'Estimate dihapus permanen.']);
            });
    }

    public function restorePurchaseOrder(Request $request, int $purchaseOrder): JsonResponse
    {
        return Idempotency::api($request, 'trash.purchase_order.restore.'.$purchaseOrder,
            function () use ($purchaseOrder) {
                $restored = TempleModules::restorePurchaseOrder($purchaseOrder, ' lewat API');

                return response()->json([
                    'data' => $restored->toApiArray(),
                    'message' => 'Purchase Order '.$restored->po_no.' dipulihkan dari Sampah.',
                ]);
            });
    }

    public function forceDeletePurchaseOrder(Request $request, int $purchaseOrder): JsonResponse
    {
        return Idempotency::api($request, 'trash.purchase_order.force_delete.'.$purchaseOrder,
            function () use ($purchaseOrder) {
                TempleModules::forceDeletePurchaseOrder($purchaseOrder, ' lewat API');

                return response()->json(['message' => 'Purchase Order dihapus permanen.']);
            });
    }

    public function restoreInventoryItem(Request $request, int $inventoryItem): JsonResponse
    {
        return Idempotency::api($request, 'trash.inventory.restore.'.$inventoryItem,
            function () use ($inventoryItem) {
                $restored = TempleModules::restoreInventoryItem($inventoryItem, ' lewat API');

                return response()->json([
                    'data' => $restored->toApiArray(),
                    'message' => 'Item inventory '.$restored->name.' dipulihkan dari Sampah.',
                ]);
            });
    }

    public function forceDeleteInventoryItem(Request $request, int $inventoryItem): JsonResponse
    {
        return Idempotency::api($request, 'trash.inventory.force_delete.'.$inventoryItem,
            function () use ($inventoryItem) {
                TempleModules::forceDeleteInventoryItem($inventoryItem, ' lewat API');

                return response()->json(['message' => 'Item inventory dihapus permanen.']);
            });
    }

    public function restoreReceipt(Request $request, int $receipt): JsonResponse
    {
        return Idempotency::api($request, 'trash.receipt.restore.'.$receipt,
            function () use ($receipt) {
                $restored = TempleModules::restoreReceipt($receipt, ' lewat API');

                return response()->json([
                    'data' => $restored->toApiArray(),
                    'message' => 'Kwitansi '.$restored->receipt_no.' dipulihkan dari Sampah.',
                ]);
            });
    }

    public function forceDeleteReceipt(Request $request, int $receipt): JsonResponse
    {
        return Idempotency::api($request, 'trash.receipt.force_delete.'.$receipt,
            function () use ($receipt) {
                TempleModules::forceDeleteReceipt($receipt, ' lewat API');

                return response()->json(['message' => 'Kwitansi dihapus permanen.']);
            });
    }
}
