<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Estimate;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\InvoiceSigner;
use App\Models\ManualInvoice;
use App\Models\ManualInvoiceItem;
use App\Models\PurchaseOrder;
use App\Models\Receipt;
use Illuminate\Database\QueryException;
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
 *
 * Invarian stok PO: converted_at terisi <=> qty item terhubung
 * sudah ditambahkan ke stok. Edit PO received menyesuaikan stok
 * sebesar selisihnya, mengubah status dari/ke received
 * membalikkan/menambahkan stok, menghapus PO received
 * membalikkan stok, memulihkan dari Sampah menambahkan lagi.
 * Semua transisi mengunci baris PO + inventory dalam satu
 * transaksi bersama audit log.
 */
class TempleModules
{
    /** Stok maksimum kolom decimal(12,2), dalam per-seratus. */
    private const MAX_STOCK_HUNDREDTHS = 999_999_999_999;

    // ---------- Estimates ----------

    public static function saveEstimate(Request $request, ?Estimate $estimate, string $source): Estimate
    {
        $creating = $estimate === null;
        $data = self::validatedDocument($request, $creating, 'client', [
            'estimate_date' => ['nullable', 'date_format:Y-m-d'],
            'expiry_date' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', Rule::in(['open', 'closed'])],
            'signer_id' => ['nullable', 'integer', 'exists:invoice_signers,id'],
            'signer_name' => ['nullable', 'string', 'max:100'],
        ]);
        $save = fn () => DB::transaction(function () use ($request, $data, $estimate, $creating, $source) {
            $doc = $creating
                ? new Estimate
                : Estimate::lockForUpdate()->findOrFail($estimate->id);
            // Totals dihitung SETELAH kunci dari baris terbaru:
            // update parsial tidak memakai subtotal/persen basi.
            [$items, $totals] = self::itemsAndTotals($data, $creating ? null : $doc);
            self::assertDocumentTotalPositive($totals['total'], 'estimate');
            if (! $creating && $doc->converted_invoice_id) {
                throw ValidationException::withMessages([
                    'estimate' => 'Estimate '.$doc->estimate_no.' sudah diubah jadi invoice '
                        .'dan tidak bisa diedit lagi; edit invoice hasil convert-nya.',
                ]);
            }
            $before = $creating ? null : [
                'status' => $doc->status, 'total' => (int) $doc->total,
            ];
            self::fillDocument($doc, $data, $totals, 'client');
            $estimateDate = ! empty($data['estimate_date'])
                ? $data['estimate_date']
                : ($doc->estimate_date?->toDateString() ?? now()->toDateString());
            $expiryDate = array_key_exists('expiry_date', $data)
                ? $data['expiry_date'] : $doc->expiry_date?->toDateString();
            if ($expiryDate && $expiryDate < $estimateDate) {
                throw ValidationException::withMessages([
                    'expiry_date' => 'Tanggal berlaku sampai tidak boleh sebelum tanggal estimate.',
                ]);
            }
            $doc->estimate_date = $estimateDate;
            $doc->expiry_date = $expiryDate;
            if (! empty($data['status'])) {
                $doc->status = $data['status'];
            }
            $doc->issued_by = self::trimOrNull($data['issued_by'] ?? null)
                ?? $doc->issued_by ?? $request->user()?->name;
            self::applyEstimateSigner($doc, $data, $creating);
            $doc->save();
            if ($items !== null) {
                $doc->items()->delete();
                $doc->items()->createMany($items);
            }
            AuditLog::record($creating ? 'estimate.created' : 'estimate.updated',
                'Estimate '.$doc->estimate_no.' untuk '.$doc->client_name
                .' total '.Rupiah::format((int) $doc->total).$source.'.',
                $doc, details: [
                    'estimate_no' => $doc->estimate_no,
                    'before' => $before,
                    'after' => ['status' => $doc->status, 'total' => (int) $doc->total],
                    'signer_id' => $doc->signer_id,
                    'signer_name' => $doc->signer_name,
                ], strict: true);

            return $doc;
        });

        $estimate = $creating
            ? DocumentNumbers::retry($save, 'estimate_no')
            : $save();

        return $estimate->fresh()->load('items');
    }

    /**
     * Convert estimate jadi invoice Advance satu klik.
     * Idempoten dan aman balapan: baris estimate dikunci,
     * source_estimate_id unik di invoice, invoice hasil convert
     * yang masuk Sampah dipulihkan (bukan dibuatkan duplikat).
     */
    public static function convertEstimate(Estimate $estimate, string $source): ManualInvoice
    {
        try {
            $invoice = DocumentNumbers::retry(fn () => DB::transaction(
                function () use ($estimate, $source) {
                    $locked = Estimate::lockForUpdate()->findOrFail($estimate->id);
                    $reconvertAfterForceDelete = false;
                    if ($locked->converted_invoice_id) {
                        $existing = ManualInvoice::withTrashed()
                            ->lockForUpdate()->find($locked->converted_invoice_id);
                        if ($existing) {
                            if ($existing->trashed()) {
                                $existing->restore();
                                AuditLog::record('estimate.converted',
                                    'Estimate '.$locked->estimate_no
                                    .' invoice hasil convert No. '.$existing->invoice_no
                                    .' dipulihkan dari Sampah'.$source.'.',
                                    $locked, details: [
                                        'estimate_no' => $locked->estimate_no,
                                        'invoice_no' => $existing->invoice_no,
                                        'restored_from_trash' => true,
                                    ], strict: true);
                            }

                            return $existing;
                        }
                        // Invoice hasil convert sudah dihapus permanen:
                        // estimate boleh di-convert ulang (status
                        // closed-nya berasal dari convert pertama).
                        $locked->converted_invoice_id = null;
                        $reconvertAfterForceDelete = true;
                    }
                    // Closed/kedaluwarsa tidak bisa di-convert, juga
                    // lewat POST langsung (bukan hanya tombol UI yang
                    // dinonaktifkan). Estimate yang SUDAH ter-convert
                    // ditangani idempoten di atas sebelum cek ini,
                    // karena convert sendiri menutup statusnya.
                    if ($locked->status === 'closed' && ! $reconvertAfterForceDelete) {
                        throw ValidationException::withMessages([
                            'estimate' => 'Estimate '.$locked->estimate_no
                                .' sudah Closed dan tidak bisa di-convert jadi invoice. '
                                .'Buka lagi (Open) dulu bila penawaran ini masih berlaku.',
                        ]);
                    }
                    if ($locked->isExpired()) {
                        throw ValidationException::withMessages([
                            'estimate' => 'Estimate '.$locked->estimate_no
                                .' sudah kedaluwarsa (berlaku sampai '
                                .$locked->expiry_date->translatedFormat('d F Y')
                                .') dan tidak bisa di-convert jadi invoice. '
                                .'Edit tanggal berlakunya dulu.',
                        ]);
                    }
                    if ((int) $locked->total <= 0) {
                        throw ValidationException::withMessages([
                            'estimate' => 'Estimate total Rp0 tidak bisa diubah jadi invoice; '
                                .'perbaiki item/diskon estimate dulu.',
                        ]);
                    }
                    $locked->load('items');
                    [$signerId, $signerName, $signerSignaturePath] = self::signerForConvert($locked);
                    $invoice = new ManualInvoice([
                        'client_name' => $locked->client_name,
                        'client_whatsapp' => $locked->client_whatsapp,
                        'category' => $locked->category,
                        'invoice_date' => now()->toDateString(),
                        // Jatuh tempo tidak boleh sebelum tanggal invoice:
                        // expiry yang sudah lewat tidak dipakai.
                        'due_date' => $locked->expiry_date
                            && $locked->expiry_date->toDateString() >= now()->toDateString()
                            ? $locked->expiry_date->toDateString() : null,
                        'subtotal' => (int) $locked->subtotal,
                        'discount_percent' => $locked->discount_percent,
                        'discount_amount' => (int) $locked->discount_amount,
                        'tax_percent' => $locked->tax_percent,
                        'tax_amount' => (int) $locked->tax_amount,
                        'total' => (int) $locked->total,
                        'paid_amount' => 0,
                        'notes' => $locked->notes,
                        'issued_by' => $locked->issued_by,
                        'signer_id' => $signerId,
                        'signer_name' => $signerName,
                        'signer_signature_path' => $signerSignaturePath,
                        'source_estimate_id' => $locked->id,
                    ]);
                    $invoice->save();
                    $invoice->items()->createMany($locked->items->map(fn ($item) => [
                        'description' => $item->description,
                        'qty' => (string) $item->qty,
                        'rate' => (int) $item->rate,
                        'amount' => (int) $item->amount,
                        'sort_order' => (int) $item->sort_order,
                    ])->all());
                    $locked->status = 'closed';
                    $locked->converted_invoice_id = $invoice->id;
                    $locked->save();
                    AuditLog::record('estimate.converted',
                        'Estimate '.$locked->estimate_no.' diubah jadi Invoice Advance No. '
                        .$invoice->invoice_no.$source.'.',
                        $locked, details: [
                            'estimate_no' => $locked->estimate_no,
                            'invoice_no' => $invoice->invoice_no,
                            'total' => (int) $invoice->total,
                            'signer_id' => $signerId,
                            'signer_name' => $signerName,
                        ], strict: true);

                    return $invoice;
                }), 'invoice_no');
        } catch (QueryException $e) {
            // Balapan di luar kunci baris (mis. SQLite): unique
            // source_estimate_id yang menang, yang kalah menerima
            // invoice yang sama.
            if (! DocumentNumbers::isUniqueViolation($e, 'source_estimate_id')) {
                throw $e;
            }
            $invoice = ManualInvoice::withTrashed()
                ->where('source_estimate_id', $estimate->id)->firstOrFail();
            if ($invoice->trashed()) {
                $invoice = ManualInvoices::restore($invoice->id, $source);
            }
        }

        return $invoice->load('items');
    }

    public static function deleteEstimate(Estimate $estimate, string $source): void
    {
        DB::transaction(function () use ($estimate, $source) {
            $locked = Estimate::lockForUpdate()->find($estimate->id);
            if (! $locked) {
                return;
            }
            $locked->delete();
            AuditLog::record('estimate.deleted',
                'Estimate '.$locked->estimate_no.' untuk '.$locked->client_name.' dihapus'.$source.'.',
                $locked, details: [
                    'estimate_no' => $locked->estimate_no,
                    'total' => (int) $locked->total,
                    'converted_invoice_id' => $locked->converted_invoice_id,
                ], strict: true);
        });
    }

    public static function restoreEstimate(int $id, string $source): Estimate
    {
        return DB::transaction(function () use ($id, $source) {
            $estimate = Estimate::onlyTrashed()->lockForUpdate()->findOrFail($id);
            $estimate->restore();
            AuditLog::record('estimate.restored',
                'Estimate '.$estimate->estimate_no.' untuk '.$estimate->client_name
                .' dipulihkan dari Sampah'.$source.'.',
                $estimate, details: ['estimate_no' => $estimate->estimate_no], strict: true);

            return $estimate->load('items');
        });
    }

    public static function forceDeleteEstimate(int $id, string $source): void
    {
        DB::transaction(function () use ($id, $source) {
            $estimate = Estimate::onlyTrashed()->lockForUpdate()->findOrFail($id);
            $summary = 'Estimate '.$estimate->estimate_no.' untuk '
                .$estimate->client_name.' dihapus permanen'.$source.'.';
            $details = ['estimate_no' => $estimate->estimate_no, 'total' => (int) $estimate->total];
            $estimate->forceDelete();
            AuditLog::record('estimate.force_deleted', $summary,
                $estimate, details: $details, strict: true);
        });
    }

    public static function estimateSummary(): array
    {
        // Open yang sudah kedaluwarsa (expiry_date lewat dari hari
        // ini, sama dengan Estimate::isExpired()) bukan open lagi:
        // tidak bisa di-convert dan tidak boleh menggelembungkan
        // nilai penawaran terbuka. Hari terakhir expiry masih open.
        $today = now()->toDateString();
        $open = "(status = 'open' and (expiry_date is null or expiry_date >= '$today'))";
        $expired = "(status = 'open' and expiry_date is not null and expiry_date < '$today')";
        $row = Estimate::query()
            ->selectRaw('count(*) as total_count')
            ->selectRaw("coalesce(sum(case when $open then 1 else 0 end),0) as open_count")
            ->selectRaw("coalesce(sum(case when status = 'closed' then 1 else 0 end),0) as closed_count")
            ->selectRaw("coalesce(sum(case when $expired then 1 else 0 end),0) as expired_count")
            ->selectRaw("coalesce(sum(case when $open then total else 0 end),0) as open_amount")
            ->selectRaw("coalesce(sum(case when $expired then total else 0 end),0) as expired_amount")
            ->selectRaw('coalesce(sum(total),0) as total_amount')
            ->first();

        return [
            'total_count' => (int) $row->total_count,
            'open_count' => (int) $row->open_count,
            'closed_count' => (int) $row->closed_count,
            'expired_count' => (int) $row->expired_count,
            'open_amount' => (int) $row->open_amount,
            'expired_amount' => (int) $row->expired_amount,
            'total_amount' => (int) $row->total_amount,
        ];
    }

    // ---------- Purchase Orders ----------

    public static function savePurchaseOrder(Request $request, ?PurchaseOrder $po, string $source): PurchaseOrder
    {
        $creating = $po === null;
        $data = self::validatedDocument($request, $creating, 'vendor', [
            'order_date' => ['nullable', 'date_format:Y-m-d'],
            'expected_date' => ['nullable', 'date_format:Y-m-d'],
            'paid' => ['nullable', 'integer', 'min:0', 'max:'.ManualInvoices::MAX_MONEY],
            'expected_paid' => ['nullable', 'integer', 'min:0', 'max:'.ManualInvoices::MAX_MONEY],
            'paid_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'status' => ['nullable', Rule::in(['draft', 'sent', 'received'])],
            // Referensi inventory yang sudah masuk Sampah ditolak.
            'items.*.inventory_item_id' => ['nullable', 'integer',
                Rule::exists('inventory_items', 'id')->whereNull('deleted_at')],
        ]);
        $save = fn () => DB::transaction(function () use ($request, $data, $po, $creating, $source) {
            $doc = $creating
                ? new PurchaseOrder
                : PurchaseOrder::lockForUpdate()->findOrFail($po->id);
            [$items, $totals] = self::itemsAndTotals($data, $creating ? null : $doc, true);
            self::assertDocumentTotalPositive($totals['total'], 'purchase order');
            $before = $creating ? null : [
                'status' => $doc->status,
                'total' => (int) $doc->total,
                'paid' => (int) $doc->paid_amount,
                'stock_applied' => $doc->converted_at !== null,
            ];
            $oldApplied = ! $creating && $doc->converted_at !== null;
            $oldQuantities = $oldApplied
                ? self::inventoryQuantities($doc->items()->get()) : [];
            $newItems = $items ?? $doc->items()->get()->map(fn ($item) => [
                'description' => $item->description,
                'qty' => (string) $item->qty,
                'rate' => (int) $item->rate,
                'amount' => (int) $item->amount,
                'sort_order' => (int) $item->sort_order,
                'inventory_item_id' => $item->inventory_item_id,
            ])->all();
            $newStatus = ! empty($data['status']) ? $data['status'] : ($doc->status ?? 'draft');
            $newApplied = $newStatus === 'received';
            $newQuantities = $newApplied
                ? self::inventoryQuantities($newItems) : [];

            // expected_paid: paid saat form dibuka; perubahan diterapkan
            // sebagai selisih ke paid terkini agar pembayaran yang masuk
            // saat form terbuka tidak tertimpa (pola ManualInvoices).
            $paid = array_key_exists('paid', $data)
                ? (! $creating && array_key_exists('expected_paid', $data)
                    && $data['expected_paid'] !== null
                    ? (int) $doc->paid_amount
                        + ((int) ($data['paid'] ?? 0) - (int) $data['expected_paid'])
                    : (int) ($data['paid'] ?? 0))
                : (int) ($doc->paid_amount ?? 0);
            if ($paid < 0 || $paid > ManualInvoices::MAX_MONEY) {
                throw ValidationException::withMessages([
                    'expected_paid' => 'Jumlah dibayar hasil perhitungan tidak valid '
                        .'(expected_paid tidak cocok dengan data terbaru). '
                        .'Muat ulang halaman lalu coba lagi.',
                ]);
            }
            if ($paid > $totals['total']) {
                throw ValidationException::withMessages([
                    'paid' => 'Jumlah dibayar tidak boleh melebihi total purchase order.',
                ]);
            }
            $orderDate = ! empty($data['order_date'])
                ? $data['order_date']
                : ($doc->order_date?->toDateString() ?? now()->toDateString());
            $expectedDate = array_key_exists('expected_date', $data)
                ? $data['expected_date'] : $doc->expected_date?->toDateString();
            if ($expectedDate && $expectedDate < $orderDate) {
                throw ValidationException::withMessages([
                    'expected_date' => 'Tanggal diharapkan tiba tidak boleh sebelum tanggal order.',
                ]);
            }

            self::fillDocument($doc, $data, $totals, 'vendor');
            $doc->order_date = $orderDate;
            $doc->expected_date = $expectedDate;
            if (array_key_exists('paid_date', $data)) {
                $doc->paid_date = $data['paid_date'];
            }
            if ($paid === 0) {
                $doc->paid_date = null;
            }
            $doc->status = $newStatus;
            $doc->paid_amount = $paid;
            $doc->issued_by = self::trimOrNull($data['issued_by'] ?? null)
                ?? $doc->issued_by ?? $request->user()?->name;
            if ($newApplied && ! $oldApplied) {
                $doc->converted_at = now();
            } elseif (! $newApplied && $oldApplied) {
                $doc->converted_at = null;
            }
            $doc->save();
            if ($items !== null) {
                $doc->items()->delete();
                $doc->items()->createMany($items);
            }
            // Selisih stok diterapkan dalam transaksi yang sama;
            // stok tidak cukup untuk pembalikan = edit ditolak utuh.
            $stockDeltas = self::applyStockDeltas(
                $oldQuantities, $newQuantities, $doc, $request->user()?->name);
            AuditLog::record($creating ? 'purchase_order.created' : 'purchase_order.updated',
                'Purchase Order '.$doc->po_no.' ke '.$doc->vendor_name
                .' total '.Rupiah::format((int) $doc->total).$source.'.',
                $doc, details: [
                    'po_no' => $doc->po_no,
                    'before' => $before,
                    'after' => [
                        'status' => $doc->status,
                        'total' => (int) $doc->total,
                        'paid' => $paid,
                        'stock_applied' => $newApplied,
                    ],
                    'stock_deltas' => $stockDeltas,
                ], strict: true);

            return $doc;
        });

        $po = $creating ? DocumentNumbers::retry($save, 'po_no') : $save();

        return $po->fresh()->load('items');
    }

    /**
     * Convert PO jadi purchase record: status received,
     * converted_at terisi, stok inventory bertambah untuk item
     * yang terhubung ke inventory. Idempoten dan aman balapan
     * (baris PO dikunci; convert kedua tidak menambah stok lagi).
     */
    public static function convertPurchaseOrder(PurchaseOrder $po, ?string $actorName, string $source): PurchaseOrder
    {
        $converted = DB::transaction(function () use ($po, $actorName, $source) {
            $locked = PurchaseOrder::lockForUpdate()->findOrFail($po->id);
            if ($locked->converted_at) {
                if ($locked->status !== 'received') {
                    // Keadaan lama tidak konsisten (stok sudah masuk
                    // tapi status bukan received): samakan status
                    // tanpa menambah stok lagi.
                    $locked->status = 'received';
                    $locked->save();
                    AuditLog::record('purchase_order.converted',
                        'Purchase Order '.$locked->po_no
                        .' status disamakan jadi received (stok sudah tercatat)'.$source.'.',
                        $locked, details: ['po_no' => $locked->po_no, 'healed' => true],
                        strict: true);
                }

                return $locked;
            }
            $quantities = self::inventoryQuantities($locked->items()->get());
            $locked->status = 'received';
            $locked->converted_at = now();
            $locked->save();
            $stockDeltas = self::applyStockDeltas([], $quantities, $locked, $actorName);
            AuditLog::record('purchase_order.converted',
                'Purchase Order '.$locked->po_no.' diubah jadi purchase record'.$source.'.',
                $locked, details: [
                    'po_no' => $locked->po_no,
                    'stock_deltas' => $stockDeltas,
                ], strict: true);

            return $locked;
        });

        return $converted->fresh()->load('items');
    }

    public static function deletePurchaseOrder(PurchaseOrder $po, string $source): void
    {
        DB::transaction(function () use ($po, $source) {
            $locked = PurchaseOrder::lockForUpdate()->find($po->id);
            if (! $locked) {
                return;
            }
            $stockDeltas = [];
            if ($locked->converted_at) {
                // Hapus PO received membalikkan stoknya.
                $stockDeltas = self::applyStockDeltas(
                    self::inventoryQuantities($locked->items()->get()), [], $locked, null);
                $locked->converted_at = null;
                $locked->save();
            }
            $locked->delete();
            AuditLog::record('purchase_order.deleted',
                'Purchase Order '.$locked->po_no.' ke '.$locked->vendor_name.' dihapus'.$source.'.',
                $locked, details: [
                    'po_no' => $locked->po_no,
                    'total' => (int) $locked->total,
                    'stock_deltas' => $stockDeltas,
                ], strict: true);
        });
    }

    public static function restorePurchaseOrder(int $id, string $source): PurchaseOrder
    {
        return DB::transaction(function () use ($id, $source) {
            $po = PurchaseOrder::onlyTrashed()->lockForUpdate()->findOrFail($id);
            $po->restore();
            $stockDeltas = [];
            if ($po->status === 'received' && ! $po->converted_at) {
                $stockDeltas = self::applyStockDeltas(
                    [], self::inventoryQuantities($po->items()->get()), $po, null);
                $po->converted_at = now();
                $po->save();
            }
            AuditLog::record('purchase_order.restored',
                'Purchase Order '.$po->po_no.' ke '.$po->vendor_name
                .' dipulihkan dari Sampah'.$source.'.',
                $po, details: [
                    'po_no' => $po->po_no,
                    'stock_deltas' => $stockDeltas,
                ], strict: true);

            return $po->load('items');
        });
    }

    public static function forceDeletePurchaseOrder(int $id, string $source): void
    {
        DB::transaction(function () use ($id, $source) {
            $po = PurchaseOrder::onlyTrashed()->lockForUpdate()->findOrFail($id);
            $stockDeltas = [];
            if ($po->converted_at) {
                $stockDeltas = self::applyStockDeltas(
                    self::inventoryQuantities($po->items()->get()), [], $po, null);
            }
            $summary = 'Purchase Order '.$po->po_no.' ke '.$po->vendor_name
                .' dihapus permanen'.$source.'.';
            $details = ['po_no' => $po->po_no, 'stock_deltas' => $stockDeltas];
            $po->forceDelete();
            AuditLog::record('purchase_order.force_deleted', $summary,
                $po, details: $details, strict: true);
        });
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

    /**
     * Qty terhubung inventory per item, dalam per-seratus.
     * Menerima koleksi model item atau array item ternormalisasi.
     *
     * @return array<int,int> inventory_item_id => qty per-seratus
     */
    private static function inventoryQuantities(iterable $items): array
    {
        $quantities = [];
        foreach ($items as $item) {
            $inventoryId = is_array($item)
                ? ($item['inventory_item_id'] ?? null)
                : $item->inventory_item_id;
            if (! $inventoryId) {
                continue;
            }
            $qty = is_array($item) ? $item['qty'] : (string) $item->qty;
            $quantities[(int) $inventoryId] = ($quantities[(int) $inventoryId] ?? 0)
                + ManualInvoiceItem::qtyHundredths($qty);
        }

        return $quantities;
    }

    /**
     * Terapkan selisih stok PO (baru - lama) per inventory item.
     * Baris inventory dikunci urut id (anti deadlock), item yang
     * sudah masuk Sampah/hilang menolak transisi, stok hasil
     * tidak boleh minus atau melewati batas kolom.
     *
     * @return array<int,array{inventory_item_id:int,delta:float|int,stock_after:float|int}>
     */
    private static function applyStockDeltas(
        array $oldQuantities, array $newQuantities, PurchaseOrder $po, ?string $actorName
    ): array {
        $ids = array_values(array_unique(array_merge(
            array_keys($oldQuantities), array_keys($newQuantities))));
        sort($ids);
        $deltas = [];
        foreach ($ids as $id) {
            $delta = ($newQuantities[$id] ?? 0) - ($oldQuantities[$id] ?? 0);
            if ($delta === 0) {
                continue;
            }
            $stock = InventoryItem::lockForUpdate()->find($id);
            if (! $stock) {
                throw ValidationException::withMessages([
                    'items' => 'Item inventory #'.$id.' terhubung ke Purchase Order '
                        .$po->po_no.' sudah dihapus; pulihkan item itu dari Sampah '
                        .'atau lepas hubungannya dulu.',
                ]);
            }
            $after = self::applyMovementHundredths(
                $stock, $delta, 'Purchase Order '.$po->po_no, $actorName, $po->id);
            $deltas[] = [
                'inventory_item_id' => $id,
                'delta' => $delta % 100 === 0 ? intdiv($delta, 100) : $delta / 100,
                'stock_after' => $after % 100 === 0 ? intdiv($after, 100) : $after / 100,
            ];
        }

        return $deltas;
    }

    // ---------- Inventory ----------

    public static function saveInventoryItem(Request $request, ?InventoryItem $item, string $source): InventoryItem
    {
        $creating = $item === null;
        $required = $creating ? ['required'] : ['sometimes', 'required'];
        $data = $request->validate([
            'name' => [...$required, 'string', 'max:150'],
            'sku' => ['nullable', 'string', 'max:50',
                Rule::unique('inventory_items', 'sku')->ignore($item?->id)
                    ->whereNull('deleted_at')],
            'unit' => ['nullable', 'string', 'max:30'],
            'stock' => ['nullable', ...ManifestRules::decimalQty('min:0', 1000000000)],
            'min_stock' => ['nullable', ...ManifestRules::decimalQty('min:0', 1000000000)],
            'purchase_price' => ['nullable', 'integer', 'min:0', 'max:'.ManualInvoices::MAX_MONEY],
            'selling_price' => ['nullable', 'integer', 'min:0', 'max:'.ManualInvoices::MAX_MONEY],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $item = DB::transaction(function () use ($request, $data, $item, $creating, $source) {
            $doc = $creating
                ? new InventoryItem
                : InventoryItem::lockForUpdate()->findOrFail($item->id);
            $oldStock = $creating
                ? null : ManualInvoiceItem::qtyHundredths((string) $doc->stock);
            // SKU item Sampah dibebaskan (index unik DB mencakup
            // trashed): SKU lama diarsipkan dengan sufiks, bukan 500.
            $newSku = array_key_exists('sku', $data) ? self::trimOrNull($data['sku']) : null;
            if ($newSku !== null) {
                foreach (InventoryItem::onlyTrashed()->where('sku', $newSku)
                    ->lockForUpdate()->get() as $trashedItem) {
                    // Sufiks wajib muat: SKU 50 char dipotong dari
                    // pangkalnya, bukan sufiksnya (kalau tidak, SKU
                    // hasil arsip sama dengan SKU baru -> tabrakan unik).
                    $suffix = '-sampah-'.$trashedItem->id;
                    $trashedItem->update(['sku' => mb_substr(
                        $newSku, 0, 50 - mb_strlen($suffix)).$suffix]);
                }
            }
            foreach (['name', 'sku', 'unit', 'min_stock', 'purchase_price', 'selling_price', 'notes'] as $field) {
                if (array_key_exists($field, $data)) {
                    $doc->{$field} = match ($field) {
                        'sku', 'notes' => self::trimOrNull($data[$field]),
                        // Kolom angka tidak nullable: null berarti 0.
                        'min_stock', 'purchase_price', 'selling_price' => $data[$field] ?? 0,
                        default => $data[$field],
                    };
                }
            }
            $doc->unit = self::trimOrNull($doc->unit) ?? 'pcs';
            if ($creating) {
                $doc->stock = ManualInvoiceItem::hundredthsToDecimal(
                    ManualInvoiceItem::qtyHundredths($data['stock'] ?? 0));
            }
            $doc->save();
            if ($creating && ManualInvoiceItem::qtyHundredths((string) $doc->stock) > 0) {
                InventoryMovement::create([
                    'inventory_item_id' => $doc->id, 'type' => 'adjust',
                    'qty' => (string) $doc->stock, 'stock_after' => (string) $doc->stock,
                    'note' => 'Stok awal', 'created_by' => $request->user()?->name,
                ]);
            }
            // Edit stok langsung = penyesuaian tercatat.
            if (! $creating && array_key_exists('stock', $data) && $data['stock'] !== null) {
                $target = ManualInvoiceItem::qtyHundredths($data['stock']);
                if ($target !== $oldStock) {
                    self::applyMovementHundredths($doc, $target - $oldStock,
                        'Penyesuaian stok dari edit item', $request->user()?->name,
                        null, 'adjust', $target);
                }
            }
            AuditLog::record($creating ? 'inventory.created' : 'inventory.updated',
                'Inventory '.$doc->name.' stok '.$doc->stockValue().' '.$doc->unit.$source.'.',
                $doc, details: [
                    'stock_before' => $oldStock === null ? null
                        : ($oldStock % 100 === 0 ? intdiv($oldStock, 100) : $oldStock / 100),
                    'stock_after' => $doc->stockValue(),
                    'unit' => $doc->unit,
                ], strict: true);

            return $doc;
        });

        return $item->fresh()->load(['movements' => fn ($q) => $q->limit(50)]);
    }

    public static function recordMovement(Request $request, InventoryItem $item, string $source): InventoryItem
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['in', 'out', 'adjust'])],
            // adjust boleh ke 0; in/out wajib > 0 (dicek di bawah).
            'qty' => ['required', ...ManifestRules::decimalQty('min:0', 1000000000)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        if ($data['type'] !== 'adjust'
            && ManualInvoiceItem::qtyHundredths($data['qty']) <= 0) {
            throw ValidationException::withMessages([
                'qty' => 'Jumlah stok masuk/keluar harus lebih dari 0.',
            ]);
        }

        $item = DB::transaction(function () use ($request, $data, $item, $source) {
            $locked = InventoryItem::lockForUpdate()->findOrFail($item->id);
            $qty = ManualInvoiceItem::qtyHundredths($data['qty']);
            $before = ManualInvoiceItem::qtyHundredths((string) $locked->stock);
            $delta = match ($data['type']) {
                'in' => $qty,
                'out' => -$qty,
                default => $qty - $before,
            };
            $after = self::applyMovementHundredths($locked, $delta,
                self::trimOrNull($data['note'] ?? null), $request->user()?->name,
                null, $data['type'], $data['type'] === 'adjust' ? $qty : null);
            AuditLog::record('inventory.movement',
                'Stok '.$locked->name.' '.$data['type'].' '.$data['qty']
                .' jadi '.$locked->stockValue().' '.$locked->unit.$source.'.',
                $locked, details: [
                    'type' => $data['type'],
                    'qty' => $qty % 100 === 0 ? intdiv($qty, 100) : $qty / 100,
                    'stock_before' => $before % 100 === 0 ? intdiv($before, 100) : $before / 100,
                    'stock_after' => $after % 100 === 0 ? intdiv($after, 100) : $after / 100,
                ], strict: true);

            return $locked;
        });

        return $item->fresh()->load(['movements' => fn ($q) => $q->limit(50)]);
    }

    /**
     * Terapkan perubahan stok (per-seratus, boleh negatif) dan
     * catat mutasinya. Stok hasil tidak boleh minus/melewati
     * batas kolom decimal(12,2).
     *
     * @return int stok sesudah, per-seratus
     */
    private static function applyMovementHundredths(
        InventoryItem $item,
        int $deltaHundredths,
        ?string $note,
        ?string $actorName,
        ?int $purchaseOrderId = null,
        ?string $forceType = null,
        ?int $adjustTargetHundredths = null,
    ): int {
        $before = ManualInvoiceItem::qtyHundredths((string) $item->stock);
        $after = $before + $deltaHundredths;
        if ($after < 0) {
            throw ValidationException::withMessages([
                'qty' => 'Stok '.$item->name.' tidak cukup (tersedia '
                    .$item->stockValue().' '.$item->unit.'); stok yang sudah '
                    .'terpakai tidak bisa dibalikkan.',
            ]);
        }
        if ($after > self::MAX_STOCK_HUNDREDTHS) {
            throw ValidationException::withMessages([
                'qty' => 'Stok '.$item->name.' akan melewati batas maksimum '
                    .'9.999.999.999,99 '.$item->unit.'.',
            ]);
        }
        $type = $forceType ?? ($deltaHundredths >= 0 ? 'in' : 'out');
        $movementQty = $type === 'adjust' && $adjustTargetHundredths !== null
            ? $adjustTargetHundredths
            : abs($deltaHundredths);
        $item->stock = ManualInvoiceItem::hundredthsToDecimal($after);
        $item->save();
        InventoryMovement::create([
            'inventory_item_id' => $item->id,
            'purchase_order_id' => $purchaseOrderId,
            'type' => $type,
            'qty' => ManualInvoiceItem::hundredthsToDecimal($movementQty),
            'stock_after' => ManualInvoiceItem::hundredthsToDecimal($after),
            'note' => $note,
            'created_by' => $actorName,
        ]);

        return $after;
    }

    public static function deleteInventoryItem(InventoryItem $item, string $source): void
    {
        DB::transaction(function () use ($item, $source) {
            $locked = InventoryItem::lockForUpdate()->find($item->id);
            if (! $locked) {
                return;
            }
            // PO di Sampah pun masih merujuk item ini; menghapusnya
            // membuat PO hasil restore kehilangan hubungan stok.
            $referenced = DB::table('purchase_order_items')
                ->where('inventory_item_id', $locked->id)
                ->exists();
            if ($referenced) {
                throw ValidationException::withMessages([
                    'inventory' => 'Item inventory '.$locked->name
                        .' masih terhubung ke purchase order (termasuk di Sampah); lepas '
                        .'hubungannya di PO / hapus permanen PO itu dulu sebelum menghapus item ini.',
                ]);
            }
            $locked->delete();
            AuditLog::record('inventory.deleted',
                'Inventory '.$locked->name.' dihapus'.$source.'.',
                $locked, details: [
                    'stock' => $locked->stockValue(), 'unit' => $locked->unit,
                ], strict: true);
        });
    }

    public static function restoreInventoryItem(int $id, string $source): InventoryItem
    {
        return DB::transaction(function () use ($id, $source) {
            $item = InventoryItem::onlyTrashed()->lockForUpdate()->findOrFail($id);
            $item->restore();
            AuditLog::record('inventory.restored',
                'Inventory '.$item->name.' dipulihkan dari Sampah'.$source.'.',
                $item, details: ['stock' => $item->stockValue(), 'unit' => $item->unit],
                strict: true);

            return $item->load(['movements' => fn ($q) => $q->limit(50)]);
        });
    }

    public static function forceDeleteInventoryItem(int $id, string $source): void
    {
        DB::transaction(function () use ($id, $source) {
            $item = InventoryItem::onlyTrashed()->lockForUpdate()->findOrFail($id);
            $applied = DB::table('purchase_order_items')
                ->where('inventory_item_id', $item->id)
                ->exists();
            if ($applied) {
                throw ValidationException::withMessages([
                    'inventory' => 'Item inventory '.$item->name
                        .' masih terhubung ke purchase order (termasuk di Sampah); '
                        .'lepas hubungannya / hapus permanen PO itu dulu sebelum menghapus permanen.',
                ]);
            }
            $summary = 'Inventory '.$item->name.' dihapus permanen'.$source.'.';
            $details = ['stock' => $item->stockValue(), 'unit' => $item->unit];
            $item->forceDelete();
            AuditLog::record('inventory.force_deleted', $summary,
                $item, details: $details, strict: true);
        });
    }

    public static function inventorySummary(): array
    {
        $items = InventoryItem::query()->get(['stock', 'min_stock', 'purchase_price']);
        $totalHundredths = 0;
        $stockValue = 0;
        $low = 0;
        foreach ($items as $i) {
            $stock = ManualInvoiceItem::qtyHundredths((string) $i->stock);
            $totalHundredths += $stock;
            if ($stock <= ManualInvoiceItem::qtyHundredths((string) $i->min_stock)) {
                $low++;
            }
            // Nilai stok = stok x harga beli, integer eksak per item
            // selama masih di dalam integer 64-bit; sesudah melewati
            // batas, konsisten float (tidak overflow jadi negatif).
            $price = (int) $i->purchase_price;
            $whole = intdiv($stock, 100);
            $remainderValue = intdiv(($stock % 100) * $price + 50, 100);
            if (is_float($stockValue)
                || ($price > 0 && $whole > intdiv(PHP_INT_MAX - $remainderValue - (int) $stockValue, $price))) {
                $stockValue = (float) $stockValue + ($stock / 100) * $price;
            } else {
                $stockValue += $whole * $price + $remainderValue;
            }
        }

        return [
            'total_items' => $items->count(),
            'low_stock_count' => $low,
            'total_stock' => $totalHundredths % 100 === 0
                ? intdiv($totalHundredths, 100) : $totalHundredths / 100,
            'stock_value' => $stockValue,
        ];
    }

    // ---------- Receipts ----------

    public static function createReceipt(Request $request, string $source): Receipt
    {
        $data = $request->validate([
            'client_name' => ['nullable', 'string', 'max:150'],
            'client_whatsapp' => [
                'nullable', 'string', 'max:20',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if ($value !== null && trim((string) $value) !== ''
                        && ! ManifestRules::whatsappValid((string) $value)) {
                        $fail('Nomor WhatsApp tidak valid. Gunakan format 08xxxxxxxxxx (9-15 digit).');
                    }
                },
            ],
            // Invoice yang sudah masuk Sampah tidak bisa dibayar.
            'manual_invoice_id' => ['nullable', 'integer',
                Rule::exists('manual_invoices', 'id')->whereNull('deleted_at')],
            'amount' => ['required', 'integer', 'min:1', 'max:'.ManualInvoices::MAX_MONEY],
            'method' => ['nullable', 'string', 'max:50'],
            'receipt_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'issued_by' => ['nullable', 'string', 'max:100'],
        ]);
        if (empty($data['manual_invoice_id']) && empty(trim((string) ($data['client_name'] ?? '')))) {
            throw ValidationException::withMessages([
                'client_name' => 'Nama klien wajib diisi bila kwitansi tidak terhubung ke invoice.',
            ]);
        }

        $receipt = DocumentNumbers::retry(fn () => DB::transaction(
            function () use ($request, $data, $source) {
                $invoice = null;
                $paidBefore = null;
                $manualPaid = 0;
                $receiptsBefore = 0;
                if (! empty($data['manual_invoice_id'])) {
                    $invoice = ManualInvoice::lockForUpdate()
                        ->findOrFail($data['manual_invoice_id']);
                    $receiptsBefore = (int) Receipt::query()
                        ->where('manual_invoice_id', $invoice->id)->sum('amount');
                    $manualPaid = max(0, (int) $invoice->paid_amount - $receiptsBefore);
                    $paidBefore = $manualPaid + $receiptsBefore;
                    $balance = (int) $invoice->total - $paidBefore;
                    if ((int) $data['amount'] > $balance) {
                        throw ValidationException::withMessages([
                            'amount' => 'Nominal kwitansi ('.Rupiah::format((int) $data['amount'])
                                .') melebihi sisa invoice ('.Rupiah::format(max(0, $balance)).').',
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
                    // Paid dihitung ulang dari komponennya, bukan
                    // ditambah buta: paid = manual + kwitansi aktif.
                    $invoice->paid_amount = $manualPaid + $receiptsBefore + (int) $data['amount'];
                    $receiptDate = $receipt->receipt_date->toDateString();
                    if (! $invoice->paid_date
                        || $receiptDate > $invoice->paid_date->toDateString()) {
                        $invoice->paid_date = $receiptDate;
                    }
                    $invoice->save();
                }
                AuditLog::record('receipt.created',
                    'Kwitansi '.$receipt->receipt_no.' dari '.$receipt->client_name
                    .' '.Rupiah::format((int) $receipt->amount).$source.'.',
                    $receipt, details: [
                        'receipt_no' => $receipt->receipt_no,
                        'amount' => (int) $receipt->amount,
                        'manual_invoice_id' => $invoice?->id,
                        'invoice_no' => $invoice?->invoice_no,
                        'invoice_paid_before' => $paidBefore,
                        'invoice_paid_after' => $invoice ? (int) $invoice->paid_amount : null,
                    ], strict: true);

                return $receipt;
            }), 'receipt_no');

        return $receipt->load('manualInvoice');
    }

    /**
     * Hapus kwitansi membalikkan nominalnya dari invoice terkait.
     * Aman balapan: baris kwitansi dikunci dan status trashed
     * diperiksa ulang, jadi penghapusan kedua tidak mengurangi
     * paid dua kali.
     */
    public static function deleteReceipt(Receipt $receipt, string $source): void
    {
        DB::transaction(function () use ($receipt, $source) {
            $locked = Receipt::withTrashed()->lockForUpdate()->find($receipt->id);
            if (! $locked || $locked->trashed()) {
                return;
            }
            $invoice = $locked->manual_invoice_id
                ? ManualInvoice::withTrashed()->lockForUpdate()->find($locked->manual_invoice_id)
                : null;
            $paidBefore = $invoice ? (int) $invoice->paid_amount : null;
            $receiptsBefore = $invoice
                ? (int) Receipt::query()->where('manual_invoice_id', $invoice->id)->sum('amount')
                : 0;
            $manualPaid = $invoice
                ? max(0, (int) $invoice->paid_amount - $receiptsBefore) : 0;
            $locked->delete();
            if ($invoice) {
                $receiptsAfter = (int) Receipt::query()
                    ->where('manual_invoice_id', $invoice->id)->sum('amount');
                $invoice->paid_amount = $manualPaid + $receiptsAfter;
                if ($invoice->paid_amount === 0) {
                    $invoice->paid_date = null;
                } elseif ($manualPaid === 0) {
                    // Tanpa komponen manual, paid_date = tanggal
                    // kwitansi aktif terakhir yang tersisa.
                    $invoice->paid_date = Receipt::query()
                        ->where('manual_invoice_id', $invoice->id)
                        ->max('receipt_date');
                }
                $invoice->save();
            }
            AuditLog::record('receipt.deleted',
                'Kwitansi '.$locked->receipt_no.' dari '.$locked->client_name.' dihapus'.$source.'.',
                $locked, details: [
                    'receipt_no' => $locked->receipt_no,
                    'amount' => (int) $locked->amount,
                    'manual_invoice_id' => $invoice?->id,
                    'invoice_no' => $invoice?->invoice_no,
                    'invoice_paid_before' => $paidBefore,
                    'invoice_paid_after' => $invoice ? (int) $invoice->paid_amount : null,
                ], strict: true);
        });
    }

    /** Pulihkan kwitansi dari Sampah; nominalnya masuk paid lagi. */
    public static function restoreReceipt(int $id, string $source): Receipt
    {
        return DB::transaction(function () use ($id, $source) {
            $receipt = Receipt::onlyTrashed()->lockForUpdate()->findOrFail($id);
            $invoice = null;
            $paidBefore = null;
            if ($receipt->manual_invoice_id) {
                $invoice = ManualInvoice::withTrashed()->lockForUpdate()
                    ->find($receipt->manual_invoice_id);
                if (! $invoice) {
                    // Invoice terkait sudah dihapus permanen (data
                    // lama sebelum force-delete invoice menghitung
                    // kwitansi sampah): kwitansi ini tidak boleh
                    // hidup lagi sebagai kwitansi mandiri yang
                    // terhitung di total. Satu-satunya jalan keluar
                    // adalah hapus permanen kwitansinya.
                    throw ValidationException::withMessages([
                        'receipt' => 'Invoice terkait kwitansi '.$receipt->receipt_no
                            .' sudah dihapus permanen; kwitansi tidak bisa dipulihkan '
                            .'sebagai kwitansi mandiri. Hapus permanen kwitansi ini dari Sampah.',
                    ]);
                }
                if ($invoice->trashed()) {
                    throw ValidationException::withMessages([
                        'receipt' => 'Invoice No. '.$invoice->invoice_no
                            .' masih di Sampah; pulihkan invoice itu dulu '
                            .'sebelum memulihkan kwitansinya.',
                    ]);
                }
                if ($invoice) {
                    $receiptsBefore = (int) Receipt::query()
                        ->where('manual_invoice_id', $invoice->id)->sum('amount');
                    $manualPaid = max(0, (int) $invoice->paid_amount - $receiptsBefore);
                    $paidBefore = $manualPaid + $receiptsBefore;
                    if ((int) $receipt->amount > (int) $invoice->total - $paidBefore) {
                        throw ValidationException::withMessages([
                            'receipt' => 'Kwitansi '.Rupiah::format((int) $receipt->amount)
                                .' melebihi sisa invoice No. '.$invoice->invoice_no
                                .' ('.Rupiah::format(max(0, (int) $invoice->total - $paidBefore))
                                .'); kwitansi tidak dipulihkan.',
                        ]);
                    }
                }
            }
            $receipt->restore();
            if ($invoice) {
                $receiptsAfter = (int) Receipt::query()
                    ->where('manual_invoice_id', $invoice->id)->sum('amount');
                $manualPaid = max(0, $paidBefore - ($receiptsAfter - (int) $receipt->amount));
                $invoice->paid_amount = $manualPaid + $receiptsAfter;
                $receiptDate = $receipt->receipt_date->toDateString();
                if (! $invoice->paid_date
                    || $receiptDate > $invoice->paid_date->toDateString()) {
                    $invoice->paid_date = $receiptDate;
                }
                $invoice->save();
            }
            AuditLog::record('receipt.restored',
                'Kwitansi '.$receipt->receipt_no.' dari '.$receipt->client_name
                .' dipulihkan dari Sampah'.$source.'.',
                $receipt, details: [
                    'receipt_no' => $receipt->receipt_no,
                    'amount' => (int) $receipt->amount,
                    'manual_invoice_id' => $invoice?->id,
                    'invoice_paid_before' => $paidBefore,
                    'invoice_paid_after' => $invoice ? (int) $invoice->paid_amount : null,
                ], strict: true);

            return $receipt->load('manualInvoice');
        });
    }

    public static function forceDeleteReceipt(int $id, string $source): void
    {
        DB::transaction(function () use ($id, $source) {
            $receipt = Receipt::onlyTrashed()->lockForUpdate()->findOrFail($id);
            $summary = 'Kwitansi '.$receipt->receipt_no.' dari '
                .$receipt->client_name.' dihapus permanen'.$source.'.';
            $details = [
                'receipt_no' => $receipt->receipt_no,
                'amount' => (int) $receipt->amount,
                'manual_invoice_id' => $receipt->manual_invoice_id,
            ];
            $receipt->forceDelete();
            AuditLog::record('receipt.force_deleted', $summary,
                $receipt, details: $details, strict: true);
        });
    }

    public static function receiptSummary(): array
    {
        // Kwitansi invoice di Sampah tidak terhitung (lihat
        // Receipt::scopeCountedInTotals) supaya total kwitansi
        // rekonsiliasi dengan ringkasan invoice Advance.
        $row = Receipt::query()->countedInTotals()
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
            'items.*.qty' => ['required', ...ManifestRules::decimalQty()],
            'items.*.rate' => ['required', 'integer', 'min:0', 'max:'.ManualInvoices::MAX_MONEY],
            'discount_percent' => ['nullable', ...ManifestRules::decimalQty('min:0', 100)],
            'discount_amount' => ['nullable', 'integer', 'min:0', 'max:'.ManualInvoices::MAX_MONEY],
            'tax_percent' => ['nullable', ...ManifestRules::decimalQty('min:0', 100)],
            'tax_amount' => ['nullable', 'integer', 'min:0', 'max:'.ManualInvoices::MAX_MONEY],
            'notes' => ['nullable', 'string', 'max:2000'],
            'issued_by' => ['nullable', 'string', 'max:100'],
        ], $extra));
    }

    /** @return array{0: ?array, 1: array} item ternormalisasi + total server */
    private static function itemsAndTotals(array $data, mixed $existing, bool $withInventory = false): array
    {
        $items = array_key_exists('items', $data)
            ? ManualInvoices::normalizeItems($data['items'], $withInventory)
            : null;
        // Partial update nominal saja: persen lama dibersihkan
        // supaya nominal baru tidak diabaikan (sama ManualInvoices).
        $discountPercent = array_key_exists('discount_percent', $data)
            ? $data['discount_percent']
            : (array_key_exists('discount_amount', $data) ? null : $existing?->discount_percent);
        $taxPercent = array_key_exists('tax_percent', $data)
            ? $data['tax_percent']
            : (array_key_exists('tax_amount', $data) ? null : $existing?->tax_percent);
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
        mixed $doc, array $data, array $totals, string $party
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

    /**
     * Penanda tangan estimate: profil atau nama manual; buat baru
     * tanpa pilihan memakai profil default (sama seperti invoice),
     * supaya hasil convert tidak kehilangan penanda tangan.
     */
    private static function applyEstimateSigner(Estimate $estimate, array $data, bool $creating): void
    {
        $hasSigner = array_key_exists('signer_id', $data)
            || array_key_exists('signer_name', $data);
        $signerId = isset($data['signer_id']) ? (int) $data['signer_id'] : null;
        $signerName = self::trimOrNull($data['signer_name'] ?? null);
        if ($hasSigner && ($signerId || $signerName)) {
            $profile = $signerId ? InvoiceSigner::findOrFail($signerId) : null;
            if ($profile && ($signerName === null || $signerName === $profile->name)) {
                $estimate->signer_id = $profile->id;
                $estimate->signer_name = $profile->name;
                $estimate->signer_signature_path = $profile->signature_path;
            } else {
                // Nama manual yang berbeda melepas profil.
                $estimate->signer_id = null;
                $estimate->signer_name = $signerName;
                $estimate->signer_signature_path = null;
            }
        } elseif ($creating && ! $estimate->signer_id && ! $estimate->signer_name) {
            $default = InvoiceSigner::defaultSigner();
            $estimate->signer_id = $default->id;
            $estimate->signer_name = $default->name;
            $estimate->signer_signature_path = $default->signature_path;
        }
    }

    /** @return array{0: ?int, 1: ?string, 2: ?string} signer invoice hasil convert */
    private static function signerForConvert(Estimate $estimate): array
    {
        if ($estimate->signer_id) {
            $profile = InvoiceSigner::find($estimate->signer_id);
            if ($profile) {
                return [$profile->id, $profile->name,
                    $estimate->signer_signature_path ?: $profile->signature_path];
            }
        }
        if ($estimate->signer_name) {
            return [null, $estimate->signer_name, null];
        }
        $default = InvoiceSigner::defaultSigner();

        return [$default->id, $default->name, $default->signature_path];
    }

    /** Estimate/PO total Rp0 tidak bermakna (sama invoice Advance). */
    private static function assertDocumentTotalPositive(int $total, string $kind): void
    {
        if ($total <= 0) {
            throw ValidationException::withMessages([
                'items' => 'Total '.$kind.' tidak boleh Rp0; isi rate item '
                    .'atau kurangi diskon supaya total di atas Rp0.',
            ]);
        }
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
