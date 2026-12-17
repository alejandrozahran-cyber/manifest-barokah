<?php

namespace App\Http\Controllers;

use App\Models\Estimate;
use App\Models\InventoryItem;
use App\Models\InvoiceSigner;
use App\Models\ManualInvoice;
use App\Models\PurchaseOrder;
use App\Models\Receipt;
use App\Support\Idempotency;
use App\Support\LikePattern;
use App\Support\TempleModules;
use Illuminate\Validation\ValidationException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Modul ala InvoiceTemple di Invoice Advance (web):
 * Estimates, Purchase Orders, Inventory, Receipts.
 */
class TempleController extends Controller
{
    // ---------- Estimates ----------

    public function estimates(Request $request): View
    {
        return view('invoices.advance.modules.estimates.index', [
            'summary' => TempleModules::estimateSummary(),
            'estimates' => Estimate::query()->with('items')
                ->search($request->string('q')->toString() ?: null)
                ->when($request->string('status')->toString(),
                    fn ($q, $s) => $q->where('status', $s))
                ->latest('estimate_date')->latest('id')
                ->paginate(50)->withQueryString(),
            'search' => $request->string('q')->toString() ?: null,
            'status' => $request->string('status')->toString() ?: null,
        ]);
    }

    public function estimateCreate(): View
    {
        return view('invoices.advance.modules.document-form', [
            'kind' => 'estimate', 'doc' => null, 'inventoryItems' => collect(),
            'signers' => InvoiceSigner::orderByDesc('is_default')->orderBy('name')->get(),
        ]);
    }

    public function estimateStore(Request $request): RedirectResponse
    {
        return $this->guarded($request, 'estimate.store', function () use ($request) {
            $estimate = TempleModules::saveEstimate($request, null, '');

            return redirect()->route('invoices.advance.estimates.show', $estimate)
                ->with('success', 'Estimate '.$estimate->estimate_no.' berhasil dibuat.');
        });
    }

    public function estimateShow(Estimate $estimate): View
    {
        $estimate->load('items', 'convertedInvoice');

        return view('invoices.advance.modules.estimates.show', ['estimate' => $estimate]);
    }

    public function estimateEdit(Estimate $estimate): View
    {
        $estimate->load('items');

        return view('invoices.advance.modules.document-form', [
            'kind' => 'estimate', 'doc' => $estimate, 'inventoryItems' => collect(),
            'signers' => InvoiceSigner::orderByDesc('is_default')->orderBy('name')->get(),
        ]);
    }

    public function estimateUpdate(Request $request, Estimate $estimate): RedirectResponse
    {
        return $this->guarded($request, 'estimate.update.'.$estimate->id,
            function () use ($request, $estimate) {
                TempleModules::saveEstimate($request, $estimate, '');

                return redirect()->route('invoices.advance.estimates.show', $estimate)
                    ->with('success', 'Estimate '.$estimate->estimate_no.' diperbarui.');
            });
    }

    public function estimateDestroy(Estimate $estimate): RedirectResponse
    {
        TempleModules::deleteEstimate($estimate, '');

        return redirect()->route('invoices.advance.estimates.index')
            ->with('success', 'Estimate '.$estimate->estimate_no.' dihapus.');
    }

    public function estimateConvert(Estimate $estimate): RedirectResponse
    {
        $invoice = TempleModules::convertEstimate($estimate, '');

        return redirect()->route('invoices.advance.show', $invoice)
            ->with('success', 'Estimate '.$estimate->estimate_no
                .' diubah jadi Invoice Advance No. '.$invoice->invoice_no.'.');
    }

    // ---------- Purchase Orders ----------

    public function purchaseOrders(Request $request): View
    {
        return view('invoices.advance.modules.purchase-orders.index', [
            'summary' => TempleModules::purchaseOrderSummary(),
            'orders' => PurchaseOrder::query()->with('items')
                ->search($request->string('q')->toString() ?: null)
                ->when($request->string('status')->toString(),
                    fn ($q, $s) => $q->where('status', $s))
                ->latest('order_date')->latest('id')
                ->paginate(50)->withQueryString(),
            'search' => $request->string('q')->toString() ?: null,
            'status' => $request->string('status')->toString() ?: null,
        ]);
    }

    public function purchaseOrderCreate(): View
    {
        return view('invoices.advance.modules.document-form', [
            'kind' => 'purchase-order', 'doc' => null,
            'inventoryItems' => InventoryItem::orderBy('name')->get(), 'signers' => collect(),
        ]);
    }

    public function purchaseOrderStore(Request $request): RedirectResponse
    {
        return $this->guarded($request, 'purchase_order.store', function () use ($request) {
            $po = TempleModules::savePurchaseOrder($request, null, '');

            return redirect()->route('invoices.advance.purchase-orders.show', $po)
                ->with('success', 'Purchase Order '.$po->po_no.' berhasil dibuat.');
        });
    }

    public function purchaseOrderShow(PurchaseOrder $purchaseOrder): View
    {
        $purchaseOrder->load('items');

        return view('invoices.advance.modules.purchase-orders.show', ['order' => $purchaseOrder]);
    }

    public function purchaseOrderEdit(PurchaseOrder $purchaseOrder): View
    {
        $purchaseOrder->load('items');

        return view('invoices.advance.modules.document-form', [
            'kind' => 'purchase-order', 'doc' => $purchaseOrder,
            'inventoryItems' => InventoryItem::orderBy('name')->get(), 'signers' => collect(),
        ]);
    }

    public function purchaseOrderUpdate(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        return $this->guarded($request, 'purchase_order.update.'.$purchaseOrder->id,
            function () use ($request, $purchaseOrder) {
                TempleModules::savePurchaseOrder($request, $purchaseOrder, '');

                return redirect()->route('invoices.advance.purchase-orders.show', $purchaseOrder)
                    ->with('success', 'Purchase Order '.$purchaseOrder->po_no.' diperbarui.');
            });
    }

    public function purchaseOrderDestroy(PurchaseOrder $purchaseOrder): RedirectResponse
    {
        TempleModules::deletePurchaseOrder($purchaseOrder, '');

        return redirect()->route('invoices.advance.purchase-orders.index')
            ->with('success', 'Purchase Order '.$purchaseOrder->po_no.' dihapus.');
    }

    public function purchaseOrderConvert(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        TempleModules::convertPurchaseOrder($purchaseOrder, $request->user()?->name, '');

        return redirect()->route('invoices.advance.purchase-orders.show', $purchaseOrder)
            ->with('success', 'Purchase Order '.$purchaseOrder->po_no
                .' diubah jadi purchase record, stok inventory diperbarui.');
    }

    // ---------- Inventory ----------

    public function inventory(Request $request): View
    {
        $items = InventoryItem::query()->withCount('movements')
            ->search($request->string('q')->toString() ?: null)
            ->when($request->boolean('low'),
                fn ($q) => $q->whereColumn('stock', '<=', 'min_stock'))
            ->orderBy('name')->paginate(50)->withQueryString();
        // Riwayat per item dibatasi 10 terakhir, bukan seluruh mutasi.
        foreach ($items as $item) {
            $item->setRelation('movements', $item->movements()->limit(10)->get());
        }

        return view('invoices.advance.modules.inventory.index', [
            'summary' => TempleModules::inventorySummary(),
            'items' => $items,
            'search' => $request->string('q')->toString() ?: null,
            'low' => $request->boolean('low'),
        ]);
    }

    public function inventoryStore(Request $request): RedirectResponse
    {
        return $this->guarded($request, 'inventory.store', function () use ($request) {
            $item = TempleModules::saveInventoryItem($request, null, '');

            return redirect()->route('invoices.advance.inventory.index')
                ->with('success', 'Item inventory '.$item->name.' ditambahkan.');
        });
    }

    public function inventoryUpdate(Request $request, InventoryItem $inventoryItem): RedirectResponse
    {
        return $this->guarded($request, 'inventory.update.'.$inventoryItem->id,
            function () use ($request, $inventoryItem) {
                TempleModules::saveInventoryItem($request, $inventoryItem, '');

                return redirect()->route('invoices.advance.inventory.index')
                    ->with('success', 'Item inventory '.$inventoryItem->name.' diperbarui.');
            });
    }

    public function inventoryDestroy(InventoryItem $inventoryItem): RedirectResponse
    {
        TempleModules::deleteInventoryItem($inventoryItem, '');

        return redirect()->route('invoices.advance.inventory.index')
            ->with('success', 'Item inventory '.$inventoryItem->name.' dihapus.');
    }

    public function inventoryMovement(Request $request, InventoryItem $inventoryItem): RedirectResponse
    {
        return $this->guarded($request, 'inventory.movement.'.$inventoryItem->id,
            function () use ($request, $inventoryItem) {
                $item = TempleModules::recordMovement($request, $inventoryItem, '');

                return redirect()->route('invoices.advance.inventory.index')
                    ->with('success', 'Stok '.$item->name.' sekarang '
                        .$item->stockValue().' '.$item->unit.'.');
            });
    }

    // ---------- Receipts ----------

    public function receipts(Request $request): View
    {
        $prefillInvoiceId = $request->integer('manual_invoice_id') ?: null;
        $invoiceSearch = $request->string('invoice_q')->toString() ?: null;
        // Pilihan invoice belum lunas bisa dicari (nama/nomor),
        // jadi invoice lama tidak hilang di balik batas daftar.
        $invoices = ManualInvoice::query()
            ->whereColumn('paid_amount', '<', 'total')
            ->when($invoiceSearch, fn ($q) => LikePattern::search(
                $q, ['client_name', 'invoice_no'], $invoiceSearch))
            ->latest('invoice_date')->latest('id')->limit(50)->get();
        if ($prefillInvoiceId && ! $invoices->contains('id', $prefillInvoiceId)) {
            $prefill = ManualInvoice::find($prefillInvoiceId);
            if ($prefill) {
                $invoices->prepend($prefill);
            }
        }

        return view('invoices.advance.modules.receipts.index', [
            'summary' => TempleModules::receiptSummary(),
            'receipts' => Receipt::query()->with('manualInvoice')
                ->search($request->string('q')->toString() ?: null)
                ->latest('receipt_date')->latest('id')
                ->paginate(50)->withQueryString(),
            'invoices' => $invoices,
            'search' => $request->string('q')->toString() ?: null,
            'invoiceSearch' => $invoiceSearch,
            'prefillInvoiceId' => $prefillInvoiceId,
        ]);
    }

    public function receiptStore(Request $request): RedirectResponse
    {
        return $this->guarded($request, 'receipt.store', function () use ($request) {
            $receipt = TempleModules::createReceipt($request, '');

            return redirect()->route('invoices.advance.receipts.show', $receipt)
                ->with('success', 'Kwitansi '.$receipt->receipt_no.' berhasil dibuat.');
        });
    }

    public function receiptShow(Receipt $receipt): View
    {
        $receipt->load('manualInvoice');

        return view('invoices.advance.modules.receipts.show', ['receipt' => $receipt]);
    }

    public function receiptDestroy(Receipt $receipt): RedirectResponse
    {
        TempleModules::deleteReceipt($receipt, '');

        return redirect()->route('invoices.advance.receipts.index')
            ->with('success', 'Kwitansi '.$receipt->receipt_no.' dihapus.');
    }

    /** Submit dobel form web (klik dua kali/refresh) diabaikan. */
    private function guarded(Request $request, string $scope, callable $action): RedirectResponse
    {
        if (Idempotency::webDuplicate($request, $scope)) {
            return back()->with('success', 'Kiriman dobel diabaikan; data sudah tercatat.');
        }
        try {
            return $action();
        } catch (ValidationException $e) {
            Idempotency::webRelease($request, $scope);
            throw $e;
        }
    }
}
