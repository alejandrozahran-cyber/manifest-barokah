<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\InvoiceSigner;
use App\Models\ManualInvoice;
use App\Models\ManualInvoiceItem;
use App\Models\Receipt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Aturan + penyimpanan invoice Advance yang sama untuk web dan API:
 * validasi, rumus item/subtotal/total/sisa, penanda tangan,
 * admin pembuat, dan audit log.
 *
 * Paid selalu sinkron dengan kwitansi:
 *   paid_amount = paid manual (tanpa kwitansi) + total kwitansi aktif.
 * Form edit mengirim expected_paid (paid saat form dibuka); bila
 * kwitansi masuk setelah form dibuka, perubahan paid dari form
 * diterapkan sebagai selisih terhadap paid terbaru, bukan
 * menimpa paid terbaru dengan angka lama. Paid tidak boleh lebih
 * kecil dari total kwitansi aktif.
 */
class ManualInvoices
{
    /** Batas nominal satu dokumen (selaras batas field uang). */
    public const MAX_MONEY = 999_999_999_999;

    /**
     * Validasi request buat/edit invoice Advance.
     * Buat: client_name + items wajib. Edit (PUT): semua field
     * opsional (partial), field yang dikirim null dikosongkan.
     */
    public static function validated(Request $request, bool $creating): array
    {
        // Alias lama: paid_amount diterima sebagai paid.
        if (! $request->has('paid') && $request->has('paid_amount')) {
            $request->merge(['paid' => $request->input('paid_amount')]);
        }

        $money = [];
        foreach (['paid', 'expected_paid', 'discount_amount', 'tax_amount'] as $name) {
            if ($request->has($name)) {
                $money[$name] = Rupiah::canonicalInput($request->input($name));
            }
        }
        $items = $request->input('items');
        if (is_array($items)) {
            foreach ($items as $index => $item) {
                if (is_array($item) && array_key_exists('rate', $item)) {
                    $items[$index]['rate'] = Rupiah::canonicalInput($item['rate']);
                }
            }
            $money['items'] = $items;
        }
        $request->merge($money);

        $required = $creating ? ['required'] : ['sometimes', 'required'];

        return $request->validate([
            'client_name' => [...$required, 'string', 'max:150'],
            'client_whatsapp' => [
                'nullable', 'string', 'max:20',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if ($value !== null && trim((string) $value) !== ''
                        && ! ManifestRules::whatsappValid((string) $value)) {
                        $fail('Nomor WhatsApp tidak valid. Gunakan format 08xxxxxxxxxx (9-15 digit), boleh +62/spasi/strip.');
                    }
                },
            ],
            'category' => ['nullable', 'string', 'max:100'],
            // date_format menolak tanggal kalender mustahil
            // (mis. 2026-02-31) yang oleh rule "date" digeser.
            'invoice_date' => ['nullable', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'items' => [...$required, 'array', 'min:1', 'max:100'],
            'items.*.description' => ['required', 'string', 'max:500'],
            // Qty kolom decimal(12,2): maksimal 2 desimal supaya
            // amount = qty x rate eksak, tidak dibulatkan diam-diam
            // oleh database.
            'items.*.qty' => ['required', ...ManifestRules::decimalQty()],
            'items.*.rate' => ['required', 'integer', 'min:0', 'max:'.self::MAX_MONEY],
            // Discount & tax: persen diisi -> server hitung nominalnya;
            // persen kosong -> nominal dipakai. Angka amount/subtotal/
            // total/balance dari klien diabaikan (dihitung ulang).
            'discount_percent' => ['nullable', ...ManifestRules::decimalQty('min:0', 100)],
            'discount_amount' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_MONEY],
            'tax_percent' => ['nullable', ...ManifestRules::decimalQty('min:0', 100)],
            'tax_amount' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_MONEY],
            'paid' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_MONEY],
            // Paid saat form edit dibuka (anti form lama menimpa
            // kwitansi yang masuk belakangan).
            'expected_paid' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_MONEY],
            'paid_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'issued_by' => ['nullable', 'string', 'max:100'],
            'signer_id' => ['nullable', 'integer', 'exists:invoice_signers,id'],
            'signer_name' => ['nullable', 'string', 'max:100'],
        ]);
    }

    /**
     * Normalisasi item: amount = qty x rate (integer eksak).
     * Urutan baris dipertahankan walau indeks kiriman tidak
     * berurutan (items[2], items[5]); inventory_item_id menempel
     * pada barisnya sendiri, bukan pada posisi urutan.
     */
    public static function normalizeItems(array $items, bool $withInventory = false): array
    {
        $normalized = [];
        $subtotal = 0;
        foreach (array_values($items) as $i => $item) {
            $amount = ManualInvoiceItem::amountFor($item['qty'], (int) $item['rate']);
            if ($amount > self::MAX_MONEY) {
                throw ValidationException::withMessages([
                    'items' => 'Amount satu item ('.Rupiah::format($amount)
                        .') melebihi batas '.Rupiah::format(self::MAX_MONEY)
                        .'; kurangi qty/rate.',
                ]);
            }
            $subtotal += $amount;
            if ($subtotal > self::MAX_MONEY) {
                throw ValidationException::withMessages([
                    'items' => 'Subtotal melebihi batas '.Rupiah::format(self::MAX_MONEY)
                        .'; kurangi qty/rate item.',
                ]);
            }
            $row = [
                'description' => trim((string) $item['description']),
                'qty' => ManualInvoiceItem::hundredthsToDecimal(
                    ManualInvoiceItem::qtyHundredths($item['qty'])),
                'rate' => (int) $item['rate'],
                'amount' => $amount,
                'sort_order' => $i,
            ];
            if ($withInventory) {
                $row['inventory_item_id'] = isset($item['inventory_item_id'])
                    && $item['inventory_item_id'] !== ''
                    ? (int) $item['inventory_item_id'] : null;
            }
            $normalized[] = $row;
        }

        return $normalized;
    }

    /**
     * Matematika InvoiceTemple, dihitung ulang server:
     * subtotal = jumlah amount item; discount dari subtotal;
     * tax dari (subtotal - discount);
     * total = subtotal - discount + tax.
     * Persen terisi (termasuk 0) menang atas nominal kiriman klien.
     * Persen dihitung integer per-seratus, bukan float.
     *
     * @return array{subtotal:int,discount_amount:int,tax_amount:int,total:int}
     */
    public static function computeTotals(
        int $subtotal,
        int|float|string|null $discountPercent,
        ?int $discountAmount,
        int|float|string|null $taxPercent,
        ?int $taxAmount,
    ): array {
        if ($subtotal < 0 || $subtotal > self::MAX_MONEY) {
            throw ValidationException::withMessages([
                'items' => 'Subtotal melebihi batas '.Rupiah::format(self::MAX_MONEY).'.',
            ]);
        }
        $discount = ($discountPercent !== null && $discountPercent !== '')
            ? self::percentOf($subtotal, $discountPercent)
            : (int) ($discountAmount ?? 0);
        if ($discount > $subtotal) {
            throw ValidationException::withMessages([
                'discount_amount' => 'Diskon ('.Rupiah::format($discount)
                    .') tidak boleh melebihi subtotal ('
                    .Rupiah::format($subtotal).').',
            ]);
        }
        $taxBase = $subtotal - $discount;
        $tax = ($taxPercent !== null && $taxPercent !== '')
            ? self::percentOf($taxBase, $taxPercent)
            : (int) ($taxAmount ?? 0);
        $total = $taxBase + $tax;
        if ($total > self::MAX_MONEY) {
            throw ValidationException::withMessages([
                'tax_amount' => 'Total invoice ('.Rupiah::format($total)
                    .') melebihi batas '.Rupiah::format(self::MAX_MONEY).'.',
            ]);
        }

        return [
            'subtotal' => $subtotal,
            'discount_amount' => $discount,
            'tax_amount' => $tax,
            'total' => $total,
        ];
    }

    /** round($base x persen/100) eksak: persen per-seratus. */
    private static function percentOf(int $base, int|float|string $percent): int
    {
        $percentHundredths = ManualInvoiceItem::qtyHundredths($percent);
        // base x ph/10000 dipecah supaya tidak overflow integer.
        $whole = intdiv($base, 10_000) * $percentHundredths;
        $rest = intdiv(($base % 10_000) * $percentHundredths + 5_000, 10_000);

        return $whole + $rest;
    }

    public static function createFromRequest(Request $request, string $source): ManualInvoice
    {
        $data = self::validated($request, true);
        $items = self::normalizeItems($data['items']);
        $totals = self::computeTotals(
            (int) array_sum(array_column($items, 'amount')),
            $data['discount_percent'] ?? null,
            isset($data['discount_amount']) ? (int) $data['discount_amount'] : null,
            $data['tax_percent'] ?? null,
            isset($data['tax_amount']) ? (int) $data['tax_amount'] : null,
        );
        self::assertTotalPositive($totals['total']);
        self::assertDateOrder(
            $data['invoice_date'] ?? now()->toDateString(), $data['due_date'] ?? null);
        $paid = (int) ($data['paid'] ?? 0);
        self::assertPaidNotOverTotal($paid, $totals['total']);

        // Tabrakan nomor invoice acak dicoba ulang, bukan 500.
        $invoice = DocumentNumbers::retry(fn () => DB::transaction(
            function () use ($request, $data, $items, $totals, $paid, $source) {
                $invoice = new ManualInvoice([
                    'client_name' => trim($data['client_name']),
                    'client_whatsapp' => self::normalizeWhatsapp($data['client_whatsapp'] ?? null),
                    'category' => self::trimOrNull($data['category'] ?? null),
                    'invoice_date' => $data['invoice_date'] ?? now()->toDateString(),
                    'due_date' => $data['due_date'] ?? null,
                    'subtotal' => $totals['subtotal'],
                    'discount_percent' => $data['discount_percent'] ?? null,
                    'discount_amount' => $totals['discount_amount'],
                    'tax_percent' => $data['tax_percent'] ?? null,
                    'tax_amount' => $totals['tax_amount'],
                    'total' => $totals['total'],
                    'paid_amount' => $paid,
                    'paid_date' => $paid > 0 ? ($data['paid_date'] ?? null) : null,
                    'notes' => self::trimOrNull($data['notes'] ?? null),
                    // Admin pembuat: isi form, atau admin yang login.
                    'issued_by' => self::trimOrNull($data['issued_by'] ?? null)
                        ?? $request->user()?->name,
                ]);
                self::applySigner($invoice, $data, true);
                $invoice->save();
                $invoice->items()->createMany($items);
                AuditLog::record('manual_invoice.created',
                    'Invoice Advance No. '.$invoice->invoice_no.' dibuat untuk '
                    .$invoice->client_name
                    .($invoice->category ? ' ('.$invoice->category.')' : '')
                    .' total '.Rupiah::format((int) $invoice->total).$source.'.',
                    $invoice, details: [
                        'invoice_no' => $invoice->invoice_no,
                        'subtotal' => $totals['subtotal'],
                        'discount_amount' => $totals['discount_amount'],
                        'tax_amount' => $totals['tax_amount'],
                        'total' => $totals['total'],
                        'paid' => $paid,
                        'items' => count($items),
                    ], strict: true);

                return $invoice;
            }), 'invoice_no');

        return $invoice->load('items');
    }

    public static function updateFromRequest(
        Request $request, ManualInvoice $invoice, string $source
    ): ManualInvoice {
        $data = self::validated($request, false);
        $items = array_key_exists('items', $data)
            ? self::normalizeItems($data['items']) : null;

        $updated = DB::transaction(function () use ($data, $items, $invoice, $source) {
            // Kunci baris: edit bersamaan dengan kwitansi masuk /
            // kwitansi dihapus tidak saling menimpa paid.
            $locked = ManualInvoice::lockForUpdate()->findOrFail($invoice->id);
            $before = [
                'total' => (int) $locked->total,
                'paid' => (int) $locked->paid_amount,
                'status' => $locked->status(),
            ];

            // Item berubah -> persen discount/tax lama dihitung ulang
            // dari subtotal baru; nominal lama dipertahankan bila
            // persen kosong. Partial update yang HANYA mengirim
            // nominal (tanpa persen) berarti nominal itu yang dipakai:
            // persen lama dibersihkan, bukan mengabaikan nominal baru.
            $discountPercent = array_key_exists('discount_percent', $data)
                ? $data['discount_percent']
                : (array_key_exists('discount_amount', $data) ? null : $locked->discount_percent);
            $taxPercent = array_key_exists('tax_percent', $data)
                ? $data['tax_percent']
                : (array_key_exists('tax_amount', $data) ? null : $locked->tax_percent);
            $totals = self::computeTotals(
                $items !== null
                    ? (int) array_sum(array_column($items, 'amount'))
                    : (int) $locked->subtotal,
                $discountPercent,
                array_key_exists('discount_amount', $data)
                    ? (isset($data['discount_amount']) ? (int) $data['discount_amount'] : null)
                    : (int) $locked->discount_amount,
                $taxPercent,
                array_key_exists('tax_amount', $data)
                    ? (isset($data['tax_amount']) ? (int) $data['tax_amount'] : null)
                    : (int) $locked->tax_amount,
            );
            self::assertTotalPositive($totals['total']);

            $invoiceDate = ! empty($data['invoice_date'])
                ? $data['invoice_date'] : $locked->invoice_date?->toDateString();
            $dueDate = array_key_exists('due_date', $data)
                ? $data['due_date'] : $locked->due_date?->toDateString();
            self::assertDateOrder($invoiceDate, $dueDate);

            // Paid sinkron kwitansi (lihat docblock kelas).
            $receiptsTotal = (int) Receipt::query()
                ->where('manual_invoice_id', $locked->id)->sum('amount');
            $manualPaid = max(0, (int) $locked->paid_amount - $receiptsTotal);
            if (array_key_exists('paid', $data)) {
                $submitted = (int) ($data['paid'] ?? 0);
                $paid = array_key_exists('expected_paid', $data)
                    && $data['expected_paid'] !== null
                    ? (int) $locked->paid_amount + ($submitted - (int) $data['expected_paid'])
                    : $submitted;
                if ($paid < 0 || $paid > self::MAX_MONEY) {
                    throw ValidationException::withMessages([
                        'expected_paid' => 'Jumlah dibayar hasil perhitungan tidak valid '
                            .'(expected_paid tidak cocok dengan data terbaru). '
                            .'Muat ulang form invoice lalu coba lagi.',
                    ]);
                }
                if ($paid < $receiptsTotal) {
                    throw ValidationException::withMessages([
                        'paid' => 'Jumlah dibayar tidak boleh kurang dari total kwitansi aktif ('
                            .Rupiah::format($receiptsTotal)
                            .'). Hapus kwitansi dulu bila pembayaran itu batal.',
                    ]);
                }
                $manualPaid = $paid - $receiptsTotal;
            } else {
                $paid = $manualPaid + $receiptsTotal;
            }
            self::assertPaidNotOverTotal($paid, $totals['total']);

            if (array_key_exists('client_name', $data)) {
                $locked->client_name = trim($data['client_name']);
            }
            if (array_key_exists('client_whatsapp', $data)) {
                $locked->client_whatsapp = self::normalizeWhatsapp($data['client_whatsapp']);
            }
            if (array_key_exists('category', $data)) {
                $locked->category = self::trimOrNull($data['category']);
            }
            $locked->invoice_date = $invoiceDate;
            $locked->due_date = $dueDate;
            if (array_key_exists('paid_date', $data)) {
                $locked->paid_date = $data['paid_date'];
            }
            if ($paid === 0) {
                $locked->paid_date = null;
            }
            if (array_key_exists('notes', $data)) {
                $locked->notes = self::trimOrNull($data['notes']);
            }
            if (! empty(trim((string) ($data['issued_by'] ?? '')))) {
                $locked->issued_by = trim($data['issued_by']);
            }
            $locked->subtotal = $totals['subtotal'];
            $locked->discount_percent = $discountPercent;
            $locked->discount_amount = $totals['discount_amount'];
            $locked->tax_percent = $taxPercent;
            $locked->tax_amount = $totals['tax_amount'];
            $locked->total = $totals['total'];
            $locked->paid_amount = $paid;
            self::applySigner($locked, $data, false);
            $locked->save();

            if ($items !== null) {
                $locked->items()->delete();
                $locked->items()->createMany($items);
            }
            AuditLog::record('manual_invoice.updated',
                'Invoice Advance No. '.$locked->invoice_no.' untuk '
                .$locked->client_name.' diperbarui'.$source
                .' (total '.Rupiah::format((int) $locked->total)
                .', sisa '.Rupiah::format($locked->balanceDue()).').',
                $locked, details: [
                    'invoice_no' => $locked->invoice_no,
                    'before' => $before,
                    'after' => [
                        'total' => (int) $locked->total,
                        'paid' => $paid,
                        'manual_paid' => $manualPaid,
                        'receipts_total' => $receiptsTotal,
                        'status' => $locked->status(),
                    ],
                ], strict: true);

            return $locked;
        });

        return $updated->fresh()->load('items');
    }

    public static function delete(ManualInvoice $invoice, string $source): void
    {
        DB::transaction(function () use ($invoice, $source) {
            $locked = ManualInvoice::lockForUpdate()->find($invoice->id);
            if (! $locked) {
                return; // sudah dihapus request lain: idempoten
            }
            $locked->delete(); // soft delete, masuk Sampah
            AuditLog::record('manual_invoice.deleted',
                'Invoice Advance No. '.$locked->invoice_no.' untuk '
                .$locked->client_name.' dihapus'.$source.'.',
                $locked, details: [
                    'invoice_no' => $locked->invoice_no,
                    'total' => (int) $locked->total,
                    'paid' => (int) $locked->paid_amount,
                ], strict: true);
        });
    }

    /** Pulihkan invoice Advance dari Sampah; paid disinkronkan ulang. */
    public static function restore(int $id, string $source): ManualInvoice
    {
        return DB::transaction(function () use ($id, $source) {
            $invoice = ManualInvoice::onlyTrashed()->lockForUpdate()->findOrFail($id);
            $invoice->restore();
            $receiptsTotal = (int) Receipt::query()
                ->where('manual_invoice_id', $invoice->id)->sum('amount');
            $manualPaid = max(0, (int) $invoice->paid_amount - $receiptsTotal);
            $invoice->paid_amount = min((int) $invoice->total, $manualPaid + $receiptsTotal);
            $invoice->save();
            AuditLog::record('manual_invoice.restored',
                'Invoice Advance No. '.$invoice->invoice_no.' untuk '
                .$invoice->client_name.' dipulihkan dari Sampah'.$source.'.',
                $invoice, details: [
                    'invoice_no' => $invoice->invoice_no,
                    'paid' => (int) $invoice->paid_amount,
                    'receipts_total' => $receiptsTotal,
                ], strict: true);

            return $invoice->load('items');
        });
    }

    /**
     * Hapus permanen dari Sampah. Ditolak bila masih ada kwitansi
     * terkait, AKTIF MAUPUN DI SAMPAH: kwitansi adalah bukti
     * pembayaran. Kwitansi sampah yang tidak dihitung di sini
     * akan kehilangan manual_invoice_id-nya (FK nullOnDelete)
     * saat invoice dihapus permanen, lalu hidup lagi sebagai
     * kwitansi mandiri yang terhitung begitu dipulihkan dari
     * Sampah — padahal invoice-nya sudah tidak ada. Hapus
     * permanen kwitansinya dulu (dari Sampah kwitansi).
     */
    public static function forceDelete(int $id, string $source): void
    {
        DB::transaction(function () use ($id, $source) {
            $invoice = ManualInvoice::onlyTrashed()->lockForUpdate()->findOrFail($id);
            $receipts = Receipt::withTrashed()
                ->where('manual_invoice_id', $invoice->id)->count();
            if ($receipts > 0) {
                throw ValidationException::withMessages([
                    'invoice' => 'Invoice No. '.$invoice->invoice_no.' masih punya '
                        .$receipts.' kwitansi terkait (termasuk yang di Sampah); '
                        .'hapus permanen kwitansinya dulu sebelum '
                        .'menghapus invoice permanen.',
                ]);
            }
            $details = [
                'invoice_no' => $invoice->invoice_no,
                'total' => (int) $invoice->total,
                'paid' => (int) $invoice->paid_amount,
            ];
            $summary = 'Invoice Advance No. '.$invoice->invoice_no.' untuk '
                .$invoice->client_name.' dihapus permanen'.$source.'.';
            $invoice->forceDelete();
            AuditLog::record('manual_invoice.force_deleted', $summary,
                $invoice, details: $details, strict: true);
        });
    }

    /**
     * Penanda tangan: profil atau nama manual (pola invoice peserta).
     * Buat baru tanpa pilihan = profil default. Edit tanpa field
     * signer = penanda tangan lama dipertahankan.
     */
    private static function applySigner(ManualInvoice $invoice, array $data, bool $creating): void
    {
        $hasSigner = array_key_exists('signer_id', $data)
            || array_key_exists('signer_name', $data);
        $signerId = isset($data['signer_id']) ? (int) $data['signer_id'] : null;
        $signerName = self::trimOrNull($data['signer_name'] ?? null);

        if ($hasSigner && ($signerId || $signerName)) {
            $invoice->applySigner($signerId ?: null, $signerName);
        } elseif ($creating) {
            $default = InvoiceSigner::defaultSigner();
            $invoice->signer_id = $default->id;
            $invoice->signer_name = $default->name;
            $invoice->signer_signature_path = $default->signature_path;
        }
    }

    /** Invoice Rp0 tidak bermakna dan langsung terlihat "lunas". */
    private static function assertTotalPositive(int $total): void
    {
        if ($total <= 0) {
            throw ValidationException::withMessages([
                'items' => 'Total invoice tidak boleh Rp0; isi rate item '
                    .'atau kurangi diskon supaya total di atas Rp0.',
            ]);
        }
    }

    private static function assertDateOrder(?string $invoiceDate, ?string $dueDate): void
    {
        if ($invoiceDate && $dueDate && $dueDate < $invoiceDate) {
            throw ValidationException::withMessages([
                'due_date' => 'Jatuh tempo tidak boleh sebelum tanggal invoice.',
            ]);
        }
    }

    private static function assertPaidNotOverTotal(int $paid, int $total): void
    {
        if ($paid > $total) {
            throw ValidationException::withMessages([
                'paid' => 'Jumlah dibayar ('.Rupiah::format($paid)
                    .') tidak boleh melebihi total invoice ('
                    .Rupiah::format($total).').',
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

    /** Kategori yang sudah pernah dipakai (untuk filter). */
    public static function categories(): array
    {
        return ManualInvoice::query()
            ->whereNotNull('category')->where('category', '!=', '')
            ->distinct()->orderBy('category')
            ->pluck('category')->all();
    }

    /**
     * Ringkasan semua invoice Advance (satu query agregat),
     * kunci mengikuti ringkasan dashboard invoice peserta.
     * Invoice lama total Rp0 tidak dihitung lunas.
     */
    public static function summary(): array
    {
        $today = now()->toDateString();
        $status = "(case when total > 0 and paid_amount >= total then 'lunas'"
            ." when due_date is not null and due_date < '$today' and paid_amount < total then 'overdue'"
            ." else 'belum' end)";
        $balance = '(total - paid_amount)';

        $row = ManualInvoice::query()
            ->selectRaw('count(*) as total_count')
            ->selectRaw('coalesce(sum(total),0) as total_bill')
            ->selectRaw('coalesce(sum(paid_amount),0) as money_in')
            ->selectRaw("coalesce(sum($balance),0) as outstanding")
            ->selectRaw("coalesce(sum(case when $status = 'lunas' then 1 else 0 end),0) as lunas_count")
            ->selectRaw("coalesce(sum(case when $status = 'lunas' then total else 0 end),0) as lunas_amount")
            ->selectRaw("coalesce(sum(case when $status = 'belum' then 1 else 0 end),0) as belum_count")
            ->selectRaw("coalesce(sum(case when $status = 'belum' then $balance else 0 end),0) as belum_balance")
            ->selectRaw("coalesce(sum(case when $status = 'overdue' then 1 else 0 end),0) as overdue_count")
            ->selectRaw("coalesce(sum(case when $status = 'overdue' then $balance else 0 end),0) as overdue_balance")
            ->first();

        return [
            'total_count' => (int) $row->total_count,
            'total_bill' => (int) $row->total_bill,
            'money_in' => (int) $row->money_in,
            'outstanding' => (int) $row->outstanding,
            'lunas_count' => (int) $row->lunas_count,
            'lunas_amount' => (int) $row->lunas_amount,
            'belum_count' => (int) $row->belum_count,
            'belum_balance' => (int) $row->belum_balance,
            'overdue_count' => (int) $row->overdue_count,
            'overdue_balance' => (int) $row->overdue_balance,
            'unpaid_count' => (int) $row->total_count - (int) $row->lunas_count,
            'unpaid_balance' => (int) $row->outstanding,
            'categories' => self::categories(),
        ];
    }
}
