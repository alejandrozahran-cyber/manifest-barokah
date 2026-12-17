<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Estimate;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\ManualInvoice;
use App\Models\PurchaseOrder;
use App\Models\Receipt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Modul ala InvoiceTemple (Estimates, Purchase Orders, Inventory,
 * Receipts) — aturan yang sama untuk web dan API.
 * Matematika dokumen: amount = qty x rate; subtotal = jumlah
 * amount; discount dari subtotal; tax dari (subtotal - discount);
 * total = subtotal - discount + tax; sisa = total - paid.
 * Angka total dari klien diabaikan, server menghitung ulang
 * (ManualInvoices::computeTotals).
 */
class TempleModules
{
    // ---------- Estimates ----------

    public static function saveEstimate(Request $request, ?Estimate $estimate, string $source): Estimate
    {
        $creating = $estimate === null;
        $data = self::validatedDocument($request, $creating, 'client', [
            'estimate_date' => ['nullable', 'date'],
            'expiry_date' => ['nullable', 'date'],
            'status' => ['nullable', Rule::in(['open', 'closed'])],
        ]);
        [$items, $totals] = self::itemsAndTotals($data, $estimate);

        $estimate = DB::transaction(function () use ($request, $data, $items, $totals, $estimate, $creating) {
            $estimate ??= new Estimate;
            self::fillDocument($estimate, $data, $totals, $creating, 'client');
            if (array_key_exists('estimate_date', $data) && $data['estimate_date']) {
                $estimate->estimate_date = $data['estimate_date'];
            }
            if (array_key_exists('expiry_date', $data)) {
                $estimate->expiry_date = $data['expiry_date'];
            }
            if (! empty($data['status'])) {
                $estimate->status = $data['status'];
            }
            $estimate->issued_by = self::trimOrNull($data['issued_by'] ?? null)
                ?? $estimate->issued_by ?? $request->user()?->name;
            $estimate->save();
            if ($items !== null) {
                $estimate->items()->delete();
                $estimate->items()->createMany($items);
            }

            return $estimate;
        });

        AuditLog::record($creating ? 'estimate.created' : 'estimate.updated',
            'Estimate '.$estimate->estimate_no.' untuk '.$estimate->client_name
            .' total '.Rupiah::format((int) $estimate->total).$source.'.', $estimate);

        return $estimate->fresh()->load('items');
    }

    /** Convert estimate jadi invoice Advance satu klik (idempoten). */
    public static function convertEstimate(Estimate $estimate, string $source): ManualInvoice
    {
        if ($estimate->converted_invoice_id && $estimate->convertedInvoice) {
            return $estimate->convertedInvoice->load('items');
        }
        $estimate->loadMissing('items');

        $invoice = DB::transaction(function () use ($estimate) {
            $invoice = new ManualInvoice([
                'client_name' => $estimate->client_name,
                'client_whatsapp' => $estimate->client_whatsapp,
                'category' => $estimate->category,
                'invoice_date' => now()->toDateString(),
                'due_date' => $estimate->expiry_date?->toDateString(),
                'subtotal' => (int) $estimate->subtotal,
                'discount_percent' => $estimate->discount_percent,
                'discount_amount' => (int) $estimate->discount_amount,
                'tax_percent' => $estimate->tax_percent,
                'tax_amount' => (int) $estimate->tax_amount,
                'total' => (int) $estimate->total,
                'paid_amount' => 0,
                'notes' => $estimate->notes,
                'issued_by' => $estimate->issued_by,
                'signer_id' => $estimate->signer_id,
                'signer_name' => $estimate->signer_name,
            ]);
            $invoice->save();
            $invoice->items()->createMany($estimate->items->map(fn ($item) => [
                'description' => $item->description,
                'qty' => (float) $item->qty,
                'rate' => (int) $item->rate,
                'amount' => (int) $item->amount,
                'sort_order' => (int) $item->sort_order,
            ])->all());
            $estimate->status = 'closed';
            $estimate->converted_invoice_id = $invoice->id;
            $estimate->save();

            return $invoice;
        });

        AuditLog::record('estimate.converted',
            'Estimate '.$estimate->estimate_no.' diubah jadi Invoice Advance No. '
            .$invoice->invoice_no.$source.'.', $estimate);

        return $invoice->load('items');
    }

    public static function deleteEstimate(Estimate $estimate, string $source): void
    {
        AuditLog::record('estimate.deleted',
            'Estimate '.$estimate->estimate_no.' untuk '.$estimate->client_name.' dihapus'.$source.'.',
            $estimate);
        $estimate->delete();
    }

    public static function estimateSummary(): array
    {
        $row = Estimate::query()
            ->selectRaw('count(*) as total_count')
            ->selectRaw("coalesce(sum(case when status = 'open' then 1 else 0 end),0) as open_count")
            ->selectRaw("coalesce(sum(case when status = 'closed' then 1 else 0 end),0) as closed_count")
            ->selectRaw("coalesce(sum(case when status = 'open' then total else 0 end),0) as open_amount")
            ->selectRaw('coalesce(sum(total),0) as total_amount')
            ->first();

        return [
            'total_count' => (int) $row->total_count,
            'open_count' => (int) $row->open_count,
            'closed_count' => (int) $row->closed_count,
            'open_amount' => (int) $row->open_amount,
            'total_amount' => (int) $row->total_amount,
        ];
    }

    // ---------- Purchase Orders ----------

    public static function savePurchaseOrder(Request $request, ?PurchaseOrder $po, string $source): PurchaseOrder
    {
        $creating = $po === null;
        $data = self::validatedDocument($request, $creating, 'vendor', [
            'order_date' => ['nullable', 'date'],
            'expected_date' => ['nullable', 'date'],
            'paid' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'paid_date' => ['nullable', 'date'],
            'status' => ['nullable', Rule::in(['draft', 'sent', 'received'])],
            'items.*.inventory_item_id' => ['nullable', 'integer', 'exists:inventory_items,id'],
        ]);
        [$items, $totals] = self::itemsAndTotals($data, $po, true);
        $paid = array_key_exists('paid', $data)
            ? (int) ($data['paid'] ?? 0) : (int) ($po?->paid_amount ?? 0);
        if ($paid > $totals['total']) {
            throw ValidationException::withMessages([
                'paid' => 'Jumlah dibayar tidak boleh melebihi total purchase order.',
            ]);
        }

        $po = DB::transaction(function () use ($request, $data, $items, $totals, $po, $creating, $paid) {
            $po ??= new PurchaseOrder;
            self::fillDocument($po, $data, $totals, $creating, 'vendor');
            if (array_key_exists('order_date', $data) && $data['order_date']) {
                $po->order_date = $data['order_date'];
            }
            if (array_key_exists('expected_date', $data)) {
                $po->expected_date = $data['expected_date'];
            }
            if (array_key_exists('paid_date', $data)) {
                $po->paid_date = $data['paid_date'];
            }
            if (! empty($data['status'])) {
                $po->status = $data['status'];
            }
            $po->paid_amount = $paid;
            $po->issued_by = self::trimOrNull($data['issued_by'] ?? null)
                ?? $po->issued_by ?? $request->user()?->name;
            $po->save();
            if ($items !== null) {
                $po->items()->delete();
                $po->items()->createMany($items);
            }

            return $po;
        });

        AuditLog::record($creating ? 'purchase_order.created' : 'purchase_order.updated',
            'Purchase Order '.$po->po_no.' ke '.$po->vendor_name
            .' total '.Rupiah::format((int) $po->total).$source.'.', $po);

        return $po->fresh()->load('items');
    }

    /**
     * Convert PO jadi purchase record: status received,
     * converted_at terisi, stok inventory bertambah untuk item
     * yang terhubung ke inventory. Idempoten.
     */
    public static function convertPurchaseOrder(PurchaseOrder $po, ?string $actorName, string $source): PurchaseOrder
    {
        if ($po->status === 'received' && $po->converted_at) {
            return $po->load('items');
        }
        $po->loadMissing('items');

        DB::transaction(function () use ($po, $actorName) {
            foreach ($po->items as $item) {
                if ($item->inventory_item_id) {
                    $stock = InventoryItem::lockForUpdate()->find($item->inventory_item_id);
                    if ($stock) {
                        self::applyMovement($stock, 'in', (float) $item->qty,
                            'Purchase record '.$po->po_no, $actorName);
                    }
                }
            }
            $po->status = 'received';
            $po->converted_at = now();
            $po->save();
        });

        AuditLog::record('purchase_order.converted',
            'Purchase Order '.$po->po_no.' diubah jadi purchase record'.$source.'.', $po);

        return $po->fresh()->load('items');
    }

    public static function deletePurchaseOrder(PurchaseOrder $po, string $source): void
    {
        AuditLog::record('purchase_order.deleted',
            'Purchase Order '.$po->po_no.' ke '.$po->vendor_name.' dihapus'.$source.'.', $po);
        $po->delete();
    }

    public static function purchaseOrderSummary(): array
    {
        $row = PurchaseOrder::query()
            ->selectRaw('count(*) as total_count')
            ->selectRaw("coalesce(sum(case when status != 'received' then 1 else 0 end),0) as open_count")
            ->selectRaw("coalesce(sum(case when status = 'received' then 1 else 0 end),0) as received_count")
            ->selectRaw('coalesce(sum(total),0) as total_amount')
            ->selectRaw('coalesce(sum(total - paid_amount),0) as outstanding')
            ->first();

        return [
            'total_count' => (int) $row->total_count,
            'open_count' => (int) $row->open_count,
            'received_count' => (int) $row->received_count,
            'total_amount' => (int) $row->total_amount,
            'outstanding' => (int) $row->outstanding,
        ];
    }

    // ---------- Inventory ----------

    public static function saveInventoryItem(Request $request, ?InventoryItem $item, string $source): InventoryItem
    {
        $creating = $item === null;
        $required = $creating ? ['required'] : ['sometimes', 'required'];
        $data = $request->validate([
            'name' => [...$required, 'string', 'max:150'],
            'sku' => ['nullable', 'string', 'max:50',
                Rule::unique('inventory_items', 'sku')->ignore($item?->id)],
            'unit' => ['nullable', 'string', 'max:30'],
            'stock' => ['nullable', 'numeric', 'min:0', 'max:1000000000'],
            'min_stock' => ['nullable', 'numeric', 'min:0', 'max:1000000000'],
            'purchase_price' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'selling_price' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $item = DB::transaction(function () use ($request, $data, $item, $creating) {
            $item ??= new InventoryItem;
            $oldStock = $creating ? null : (float) $item->stock;
            foreach (['name', 'sku', 'unit', 'min_stock', 'purchase_price', 'selling_price', 'notes'] as $field) {
                if (array_key_exists($field, $data)) {
                    $item->{$field} = $field === 'sku' || $field === 'notes'
                        ? self::trimOrNull($data[$field]) : $data[$field];
                }
            }
            $item->unit = self::trimOrNull($item->unit) ?? 'pcs';
            if ($creating) {
                $item->stock = (float) ($data['stock'] ?? 0);
            }
            $item->save();
            if ($creating && (float) $item->stock > 0) {
                InventoryMovement::create([
                    'inventory_item_id' => $item->id, 'type' => 'adjust',
                    'qty' => (float) $item->stock, 'stock_after' => (float) $item->stock,
                    'note' => 'Stok awal', 'created_by' => $request->user()?->name,
                ]);
            }
            // Edit stok langsung = penyesuaian tercatat.
            if (! $creating && array_key_exists('stock', $data)
                && (float) $data['stock'] !== $oldStock) {
                self::applyMovement($item, 'adjust', (float) $data['stock'],
                    'Penyesuaian stok dari edit item', $request->user()?->name);
            }

            return $item;
        });

        AuditLog::record($creating ? 'inventory.created' : 'inventory.updated',
            'Inventory '.$item->name.' stok '.$item->stockValue().' '.$item->unit.$source.'.', $item);

        return $item->fresh()->load('movements');
    }

    public static function recordMovement(Request $request, InventoryItem $item, string $source): InventoryItem
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['in', 'out', 'adjust'])],
            'qty' => ['required', 'numeric', 'gt:0', 'max:1000000000'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $item = DB::transaction(function () use ($request, $data, $item) {
            $locked = InventoryItem::lockForUpdate()->findOrFail($item->id);
            self::applyMovement($locked, $data['type'], (float) $data['qty'],
                self::trimOrNull($data['note'] ?? null), $request->user()?->name);

            return $locked;
        });

        AuditLog::record('inventory.movement',
            'Stok '.$item->name.' '.$data['type'].' '.$data['qty']
            .' jadi '.$item->stockValue().' '.$item->unit.$source.'.', $item);

        return $item->fresh()->load('movements');
    }

    /** Terapkan mutasi stok; stok keluar tidak boleh minus. */
    private static function applyMovement(
        InventoryItem $item, string $type, float $qty, ?string $note, ?string $actorName
    ): void {
        $newStock = match ($type) {
            'in' => (float) $item->stock + $qty,
            'out' => (float) $item->stock - $qty,
            default => $qty,
        };
        if ($newStock < 0) {
            throw ValidationException::withMessages([
                'qty' => 'Stok '.$item->name.' tidak cukup (tersedia '
                    .$item->stockValue().' '.$item->unit.').',
            ]);
        }
        $item->stock = $newStock;
        $item->save();
        InventoryMovement::create([
            'inventory_item_id' => $item->id,
            'type' => $type,
            'qty' => $qty,
            'stock_after' => $newStock,
            'note' => $note,
            'created_by' => $actorName,
        ]);
    }

    public static function deleteInventoryItem(InventoryItem $item, string $source): void
    {
        AuditLog::record('inventory.deleted',
            'Inventory '.$item->name.' dihapus'.$source.'.', $item);
        $item->delete();
    }

    public static function inventorySummary(): array
    {
        $items = InventoryItem::query()->get(['stock', 'min_stock', 'purchase_price']);
        $totalStock = $items->sum(fn ($i) => (float) $i->stock);

        return [
            'total_items' => $items->count(),
            'low_stock_count' => $items->filter(fn ($i) => (float) $i->stock <= (float) $i->min_stock)->count(),
            'total_stock' => floor($totalStock) === $totalStock ? (int) $totalStock : $totalStock,
            'stock_value' => (int) round($items->sum(
                fn ($i) => (float) $i->stock * (int) $i->purchase_price)),
        ];
    }

    // ---------- Receipts ----------

    public static function createReceipt(Request $request, string $source): Receipt
    {
        $data = $request->validate([
            'client_name' => ['nullable', 'string', 'max:150'],
            'client_whatsapp' => ['nullable', 'string', 'max:20'],
            'manual_invoice_id' => ['nullable', 'integer', 'exists:manual_invoices,id'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'method' => ['nullable', 'string', 'max:50'],
            'receipt_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'issued_by' => ['nullable', 'string', 'max:100'],
        ]);
        if (empty($data['manual_invoice_id']) && empty(trim((string) ($data['client_name'] ?? '')))) {
            throw ValidationException::withMessages([
                'client_name' => 'Nama klien wajib diisi bila kwitansi tidak terhubung ke invoice.',
            ]);
        }

        $receipt = DB::transaction(function () use ($request, $data) {
            $invoice = null;
            if (! empty($data['manual_invoice_id'])) {
                $invoice = ManualInvoice::lockForUpdate()->findOrFail($data['manual_invoice_id']);
                if ((int) $data['amount'] > $invoice->balanceDue()) {
                    throw ValidationException::withMessages([
                        'amount' => 'Nominal kwitansi ('.Rupiah::format((int) $data['amount'])
                            .') melebihi sisa invoice ('.Rupiah::format($invoice->balanceDue()).').',
                    ]);
                }
            }
            $receipt = Receipt::create([
                'manual_invoice_id' => $invoice?->id,
                'client_name' => self::trimOrNull($data['client_name'] ?? null)
                    ?? $invoice->client_name,
                'client_whatsapp' => self::normalizeWhatsapp($data['client_whatsapp'] ?? null)
                    ?? $invoice?->client_whatsapp,
                'amount' => (int) $data['amount'],
                'method' => self::trimOrNull($data['method'] ?? null) ?? 'Transfer',
                'receipt_date' => $data['receipt_date'] ?? now()->toDateString(),
                'notes' => self::trimOrNull($data['notes'] ?? null),
                'issued_by' => self::trimOrNull($data['issued_by'] ?? null)
                    ?? $request->user()?->name,
            ]);
            if ($invoice) {
                $invoice->paid_amount = (int) $invoice->paid_amount + (int) $data['amount'];
                $invoice->paid_date = $receipt->receipt_date;
                $invoice->save();
            }

            return $receipt;
        });

        AuditLog::record('receipt.created',
            'Kwitansi '.$receipt->receipt_no.' dari '.$receipt->client_name
            .' '.Rupiah::format((int) $receipt->amount).$source.'.', $receipt);

        return $receipt->load('manualInvoice');
    }

    /** Hapus kwitansi membalikkan nominalnya dari invoice terkait. */
    public static function deleteReceipt(Receipt $receipt, string $source): void
    {
        DB::transaction(function () use ($receipt) {
            if ($receipt->manual_invoice_id) {
                $invoice = ManualInvoice::lockForUpdate()->find($receipt->manual_invoice_id);
                if ($invoice) {
                    $invoice->paid_amount = max(0,
                        (int) $invoice->paid_amount - (int) $receipt->amount);
                    $invoice->save();
                }
            }
            $receipt->delete();
        });
        AuditLog::record('receipt.deleted',
            'Kwitansi '.$receipt->receipt_no.' dari '.$receipt->client_name.' dihapus'.$source.'.',
            $receipt);
    }

    public static function receiptSummary(): array
    {
        $row = Receipt::query()
            ->selectRaw('count(*) as total_count')
            ->selectRaw('coalesce(sum(amount),0) as total_amount')
            ->first();

        return [
            'total_count' => (int) $row->total_count,
            'total_amount' => (int) $row->total_amount,
        ];
    }

    // ---------- Bersama ----------

    private static function validatedDocument(
        Request $request, bool $creating, string $party, array $extra
    ): array {
        if (! $request->has('paid') && $request->has('paid_amount')) {
            $request->merge(['paid' => $request->input('paid_amount')]);
        }
        $required = $creating ? ['required'] : ['sometimes', 'required'];

        return $request->validate(array_merge([
            $party.'_name' => [...$required, 'string', 'max:150'],
            $party.'_whatsapp' => [
                'nullable', 'string', 'max:20',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if ($value !== null && trim((string) $value) !== ''
                        && ! ManifestRules::whatsappValid((string) $value)) {
                        $fail('Nomor WhatsApp tidak valid. Gunakan format 08xxxxxxxxxx (9-15 digit).');
                    }
                },
            ],
            'category' => ['nullable', 'string', 'max:100'],
            'items' => [...$required, 'array', 'min:1', 'max:100'],
            'items.*.description' => ['required', 'string', 'max:500'],
            'items.*.qty' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'items.*.rate' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'discount_amount' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'tax_amount' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'issued_by' => ['nullable', 'string', 'max:100'],
        ], $extra));
    }

    /** @return array{0: ?array, 1: array} item ternormalisasi + total server */
    private static function itemsAndTotals(array $data, mixed $existing, bool $withInventory = false): array
    {
        $items = null;
        if (array_key_exists('items', $data)) {
            $items = ManualInvoices::normalizeItems($data['items']);
            if ($withInventory) {
                foreach ($items as $i => $item) {
                    $items[$i]['inventory_item_id'] =
                        $data['items'][$i]['inventory_item_id'] ?? null;
                }
            }
        }
        $discountPercent = array_key_exists('discount_percent', $data)
            ? $data['discount_percent'] : $existing?->discount_percent;
        $taxPercent = array_key_exists('tax_percent', $data)
            ? $data['tax_percent'] : $existing?->tax_percent;
        $totals = ManualInvoices::computeTotals(
            $items !== null
                ? (int) array_sum(array_column($items, 'amount'))
                : (int) ($existing?->subtotal ?? 0),
            $discountPercent,
            array_key_exists('discount_amount', $data)
                ? (isset($data['discount_amount']) ? (int) $data['discount_amount'] : null)
                : (int) ($existing?->discount_amount ?? 0),
            $taxPercent,
            array_key_exists('tax_amount', $data)
                ? (isset($data['tax_amount']) ? (int) $data['tax_amount'] : null)
                : (int) ($existing?->tax_amount ?? 0),
        );
        $totals['discount_percent'] = $discountPercent;
        $totals['tax_percent'] = $taxPercent;

        return [$items, $totals];
    }

    private static function fillDocument(
        mixed $doc, array $data, array $totals, bool $creating, string $party
    ): void {
        if (array_key_exists($party.'_name', $data)) {
            $doc->{$party.'_name'} = trim($data[$party.'_name']);
        }
        if (array_key_exists($party.'_whatsapp', $data)) {
            $doc->{$party.'_whatsapp'} = self::normalizeWhatsapp($data[$party.'_whatsapp']);
        }
        if (array_key_exists('category', $data)) {
            $doc->category = self::trimOrNull($data['category']);
        }
        if (array_key_exists('notes', $data)) {
            $doc->notes = self::trimOrNull($data['notes']);
        }
        $doc->subtotal = $totals['subtotal'];
        $doc->discount_percent = $totals['discount_percent'];
        $doc->discount_amount = $totals['discount_amount'];
        $doc->tax_percent = $totals['tax_percent'];
        $doc->tax_amount = $totals['tax_amount'];
        $doc->total = $totals['total'];
    }

    private static function normalizeWhatsapp(?string $number): ?string
    {
        $number = trim((string) $number);

        return $number === '' ? null : ManifestRules::normalizeWhatsapp($number);
    }

    private static function trimOrNull(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
