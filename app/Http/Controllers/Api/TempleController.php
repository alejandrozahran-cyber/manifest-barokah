<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Estimate;
use App\Models\InventoryItem;
use App\Models\PurchaseOrder;
use App\Models\Receipt;
use App\Support\TempleModules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Modul ala InvoiceTemple untuk Flutter (admin, token Bearer):
 * Estimates, Purchase Orders, Inventory, Receipts.
 */
class TempleController extends Controller
{
    public function estimates(Request $request): JsonResponse
    {
        $estimates = Estimate::query()->with('items')
            ->search($request->string('q')->toString() ?: null)
            ->when($request->string('status')->toString(),
                fn ($q, $s) => $q->where('status', $s))
            ->latest('estimate_date')->latest('id')->get();

        return response()->json(['data' => [
            'summary' => TempleModules::estimateSummary(),
            'estimates' => $estimates->map(fn (Estimate $e) => $e->toApiArray())->values()->all(),
        ]]);
    }

    public function estimateStore(Request $request): JsonResponse
    {
        $estimate = TempleModules::saveEstimate($request, null, ' lewat API');

        return response()->json(['data' => $estimate->toApiArray()], 201);
    }

    public function estimateShow(Estimate $estimate): JsonResponse
    {
        return response()->json(['data' => $estimate->load('items')->toApiArray()]);
    }

    public function estimateUpdate(Request $request, Estimate $estimate): JsonResponse
    {
        $estimate = TempleModules::saveEstimate($request, $estimate, ' lewat API');

        return response()->json(['data' => $estimate->toApiArray()]);
    }

    public function estimateDestroy(Estimate $estimate): JsonResponse
    {
        TempleModules::deleteEstimate($estimate, ' lewat API');

        return response()->json(['message' => 'Estimate dihapus.']);
    }

    public function estimateConvert(Estimate $estimate): JsonResponse
    {
        $invoice = TempleModules::convertEstimate($estimate, ' lewat API');

        return response()->json(['data' => $invoice->toApiArray()]);
    }

    public function purchaseOrders(Request $request): JsonResponse
    {
        $orders = PurchaseOrder::query()->with('items')
            ->search($request->string('q')->toString() ?: null)
            ->when($request->string('status')->toString(),
                fn ($q, $s) => $q->where('status', $s))
            ->latest('order_date')->latest('id')->get();

        return response()->json(['data' => [
            'summary' => TempleModules::purchaseOrderSummary(),
            'purchase_orders' => $orders->map(fn (PurchaseOrder $p) => $p->toApiArray())->values()->all(),
        ]]);
    }

    public function purchaseOrderStore(Request $request): JsonResponse
    {
        $po = TempleModules::savePurchaseOrder($request, null, ' lewat API');

        return response()->json(['data' => $po->toApiArray()], 201);
    }

    public function purchaseOrderShow(PurchaseOrder $purchaseOrder): JsonResponse
    {
        return response()->json(['data' => $purchaseOrder->load('items')->toApiArray()]);
    }

    public function purchaseOrderUpdate(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $po = TempleModules::savePurchaseOrder($request, $purchaseOrder, ' lewat API');

        return response()->json(['data' => $po->toApiArray()]);
    }

    public function purchaseOrderDestroy(PurchaseOrder $purchaseOrder): JsonResponse
    {
        TempleModules::deletePurchaseOrder($purchaseOrder, ' lewat API');

        return response()->json(['message' => 'Purchase order dihapus.']);
    }

    public function purchaseOrderConvert(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $po = TempleModules::convertPurchaseOrder(
            $purchaseOrder, $request->user()?->name, ' lewat API');

        return response()->json(['data' => $po->toApiArray()]);
    }

    public function inventory(Request $request): JsonResponse
    {
        $items = InventoryItem::query()->with('movements')
            ->search($request->string('q')->toString() ?: null)
            ->when($request->boolean('low'),
                fn ($q) => $q->whereColumn('stock', '<=', 'min_stock'))
            ->orderBy('name')->get();

        return response()->json(['data' => [
            'summary' => TempleModules::inventorySummary(),
            'items' => $items->map(fn (InventoryItem $i) => $i->toApiArray())->values()->all(),
        ]]);
    }

    public function inventoryStore(Request $request): JsonResponse
    {
        $item = TempleModules::saveInventoryItem($request, null, ' lewat API');

        return response()->json(['data' => $item->toApiArray()], 201);
    }

    public function inventoryUpdate(Request $request, InventoryItem $inventoryItem): JsonResponse
    {
        $item = TempleModules::saveInventoryItem($request, $inventoryItem, ' lewat API');

        return response()->json(['data' => $item->toApiArray()]);
    }

    public function inventoryDestroy(InventoryItem $inventoryItem): JsonResponse
    {
        TempleModules::deleteInventoryItem($inventoryItem, ' lewat API');

        return response()->json(['message' => 'Item inventory dihapus.']);
    }

    public function inventoryMovement(Request $request, InventoryItem $inventoryItem): JsonResponse
    {
        $item = TempleModules::recordMovement($request, $inventoryItem, ' lewat API');

        return response()->json(['data' => $item->toApiArray()]);
    }

    public function receipts(Request $request): JsonResponse
    {
        $receipts = Receipt::query()->with('manualInvoice')
            ->search($request->string('q')->toString() ?: null)
            ->latest('receipt_date')->latest('id')->get();

        return response()->json(['data' => [
            'summary' => TempleModules::receiptSummary(),
            'receipts' => $receipts->map(fn (Receipt $r) => $r->toApiArray())->values()->all(),
        ]]);
    }

    public function receiptStore(Request $request): JsonResponse
    {
        $receipt = TempleModules::createReceipt($request, ' lewat API');

        return response()->json(['data' => $receipt->toApiArray()], 201);
    }

    public function receiptShow(Receipt $receipt): JsonResponse
    {
        return response()->json(['data' => $receipt->load('manualInvoice')->toApiArray()]);
    }

    public function receiptDestroy(Receipt $receipt): JsonResponse
    {
        TempleModules::deleteReceipt($receipt, ' lewat API');

        return response()->json(['message' => 'Kwitansi dihapus.']);
    }
}
