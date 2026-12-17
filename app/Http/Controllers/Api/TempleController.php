<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Estimate;
use App\Models\InventoryItem;
use App\Models\PurchaseOrder;
use App\Models\Receipt;
use App\Support\ApiPagination;
use App\Support\Idempotency;
use App\Support\TempleModules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Modul ala InvoiceTemple untuk Flutter (admin, token Bearer):
 * Estimates, Purchase Orders, Inventory, Receipts.
 * Daftar memakai pagination (?page=&per_page=1-100, bawaan 50)
 * dengan meta; mutasi mendukung header Idempotency-Key.
 */
class TempleController extends Controller
{
    public function estimates(Request $request): JsonResponse
    {
        $estimates = Estimate::query()->with('items')
            ->search($request->string('q')->toString() ?: null)
            ->when($request->string('status')->toString(),
                fn ($q, $s) => $q->where('status', $s))
            ->latest('estimate_date')->latest('id')
            ->paginate(ApiPagination::perPage($request));

        return response()->json([
            'data' => [
                'summary' => TempleModules::estimateSummary(),
                'estimates' => $estimates->getCollection()
                    ->map(fn (Estimate $e) => $e->toApiArray())->values()->all(),
                'pagination' => ApiPagination::meta($estimates),
            ],
            'meta' => ApiPagination::meta($estimates),
        ]);
    }

    public function estimateStore(Request $request): JsonResponse
    {
        return Idempotency::api($request, 'estimate.store', function () use ($request) {
            $estimate = TempleModules::saveEstimate($request, null, ' lewat API');

            return response()->json(['data' => $estimate->toApiArray()], 201);
        });
    }

    public function estimateShow(Estimate $estimate): JsonResponse
    {
        return response()->json(['data' => $estimate->load('items')->toApiArray()]);
    }

    public function estimateUpdate(Request $request, Estimate $estimate): JsonResponse
    {
        return Idempotency::api($request, 'estimate.update.'.$estimate->id,
            function () use ($request, $estimate) {
                $updated = TempleModules::saveEstimate($request, $estimate, ' lewat API');

                return response()->json(['data' => $updated->toApiArray()]);
            });
    }

    public function estimateDestroy(Request $request, Estimate $estimate): JsonResponse
    {
        return Idempotency::api($request, 'estimate.destroy.'.$estimate->id,
            function () use ($estimate) {
                TempleModules::deleteEstimate($estimate, ' lewat API');

                return response()->json(['message' => 'Estimate dihapus.']);
            });
    }

    public function estimateConvert(Request $request, Estimate $estimate): JsonResponse
    {
        return Idempotency::api($request, 'estimate.convert.'.$estimate->id,
            function () use ($estimate) {
                $invoice = TempleModules::convertEstimate($estimate, ' lewat API');

                return response()->json(['data' => $invoice->toApiArray()]);
            });
    }

    public function purchaseOrders(Request $request): JsonResponse
    {
        $orders = PurchaseOrder::query()->with('items')
            ->search($request->string('q')->toString() ?: null)
            ->when($request->string('status')->toString(),
                fn ($q, $s) => $q->where('status', $s))
            ->latest('order_date')->latest('id')
            ->paginate(ApiPagination::perPage($request));

        return response()->json([
            'data' => [
                'summary' => TempleModules::purchaseOrderSummary(),
                'purchase_orders' => $orders->getCollection()
                    ->map(fn (PurchaseOrder $p) => $p->toApiArray())->values()->all(),
                'pagination' => ApiPagination::meta($orders),
            ],
            'meta' => ApiPagination::meta($orders),
        ]);
    }

    public function purchaseOrderStore(Request $request): JsonResponse
    {
        return Idempotency::api($request, 'purchase_order.store', function () use ($request) {
            $po = TempleModules::savePurchaseOrder($request, null, ' lewat API');

            return response()->json(['data' => $po->toApiArray()], 201);
        });
    }

    public function purchaseOrderShow(PurchaseOrder $purchaseOrder): JsonResponse
    {
        return response()->json(['data' => $purchaseOrder->load('items')->toApiArray()]);
    }

    public function purchaseOrderUpdate(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        return Idempotency::api($request, 'purchase_order.update.'.$purchaseOrder->id,
            function () use ($request, $purchaseOrder) {
                $po = TempleModules::savePurchaseOrder($request, $purchaseOrder, ' lewat API');

                return response()->json(['data' => $po->toApiArray()]);
            });
    }

    public function purchaseOrderDestroy(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        return Idempotency::api($request, 'purchase_order.destroy.'.$purchaseOrder->id,
            function () use ($purchaseOrder) {
                TempleModules::deletePurchaseOrder($purchaseOrder, ' lewat API');

                return response()->json(['message' => 'Purchase order dihapus.']);
            });
    }

    public function purchaseOrderConvert(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        return Idempotency::api($request, 'purchase_order.convert.'.$purchaseOrder->id,
            function () use ($request, $purchaseOrder) {
                $po = TempleModules::convertPurchaseOrder(
                    $purchaseOrder, $request->user()?->name, ' lewat API');

                return response()->json(['data' => $po->toApiArray()]);
            });
    }

    public function inventory(Request $request): JsonResponse
    {
        $items = InventoryItem::query()->withCount('movements')
            ->search($request->string('q')->toString() ?: null)
            ->when($request->boolean('low'),
                fn ($q) => $q->whereColumn('stock', '<=', 'min_stock'))
            ->orderBy('name')
            ->paginate(ApiPagination::perPage($request));

        return response()->json([
            'data' => [
                'summary' => TempleModules::inventorySummary(),
                'items' => $items->getCollection()
                    ->map(fn (InventoryItem $i) => $i->toApiArray())->values()->all(),
                'pagination' => ApiPagination::meta($items),
            ],
            'meta' => ApiPagination::meta($items),
        ]);
    }

    public function inventoryStore(Request $request): JsonResponse
    {
        return Idempotency::api($request, 'inventory.store', function () use ($request) {
            $item = TempleModules::saveInventoryItem($request, null, ' lewat API');

            return response()->json(['data' => $item->toApiArray()], 201);
        });
    }

    public function inventoryUpdate(Request $request, InventoryItem $inventoryItem): JsonResponse
    {
        return Idempotency::api($request, 'inventory.update.'.$inventoryItem->id,
            function () use ($request, $inventoryItem) {
                $item = TempleModules::saveInventoryItem($request, $inventoryItem, ' lewat API');

                return response()->json(['data' => $item->toApiArray()]);
            });
    }

    public function inventoryDestroy(Request $request, InventoryItem $inventoryItem): JsonResponse
    {
        return Idempotency::api($request, 'inventory.destroy.'.$inventoryItem->id,
            function () use ($inventoryItem) {
                TempleModules::deleteInventoryItem($inventoryItem, ' lewat API');

                return response()->json(['message' => 'Item inventory dihapus.']);
            });
    }

    public function inventoryMovement(Request $request, InventoryItem $inventoryItem): JsonResponse
    {
        return Idempotency::api($request, 'inventory.movement.'.$inventoryItem->id,
            function () use ($request, $inventoryItem) {
                $item = TempleModules::recordMovement($request, $inventoryItem, ' lewat API');

                return response()->json(['data' => $item->toApiArray()]);
            });
    }

    public function receipts(Request $request): JsonResponse
    {
        $receipts = Receipt::query()->with('manualInvoice')
            ->search($request->string('q')->toString() ?: null)
            ->latest('receipt_date')->latest('id')
            ->paginate(ApiPagination::perPage($request));

        return response()->json([
            'data' => [
                'summary' => TempleModules::receiptSummary(),
                'receipts' => $receipts->getCollection()
                    ->map(fn (Receipt $r) => $r->toApiArray())->values()->all(),
                'pagination' => ApiPagination::meta($receipts),
            ],
            'meta' => ApiPagination::meta($receipts),
        ]);
    }

    public function receiptStore(Request $request): JsonResponse
    {
        return Idempotency::api($request, 'receipt.store', function () use ($request) {
            $receipt = TempleModules::createReceipt($request, ' lewat API');

            return response()->json(['data' => $receipt->toApiArray()], 201);
        });
    }

    public function receiptShow(Receipt $receipt): JsonResponse
    {
        return response()->json(['data' => $receipt->load('manualInvoice')->toApiArray()]);
    }

    public function receiptDestroy(Request $request, Receipt $receipt): JsonResponse
    {
        return Idempotency::api($request, 'receipt.destroy.'.$receipt->id,
            function () use ($receipt) {
                TempleModules::deleteReceipt($receipt, ' lewat API');

                return response()->json(['message' => 'Kwitansi dihapus.']);
            });
    }
}
