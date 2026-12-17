<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\InvoiceSigner;
use App\Models\ManualInvoice;
use App\Models\ManualInvoiceItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Aturan + penyimpanan invoice Advance yang sama untuk web dan API:
 * validasi, rumus item/subtotal/total/sisa, penanda tangan,
 * admin pembuat, dan audit log.
 */
class ManualInvoices
{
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
            'invoice_date' => ['nullable', 'date'],
            'due_date' => [
                'nullable', 'date',
                function (string $attribute, mixed $value, \Closure $fail) use ($request) {
                    $invoiceDate = $request->input('invoice_date');
                    if ($value && $invoiceDate
                        && strtotime((string) $value) < strtotime((string) $invoiceDate)) {
                        $fail('Jatuh tempo tidak boleh sebelum tanggal invoice.');
                    }
                },
            ],
            'items' => [...$required, 'array', 'min:1', 'max:100'],
            'items.*.description' => ['required', 'string', 'max:500'],
            'items.*.qty' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'items.*.rate' => ['required', 'integer', 'min:0', 'max:999999999999'],
            // Discount & tax: persen diisi -> server hitung nominalnya;
            // persen kosong -> nominal dipakai. Angka amount/subtotal/
            // total/balance dari klien diabaikan (dihitung ulang).
            'discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'discount_amount' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'tax_amount' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'paid' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'paid_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'issued_by' => ['nullable', 'string', 'max:100'],
            'signer_id' => ['nullable', 'integer', 'exists:invoice_signers,id'],
            'signer_name' => ['nullable', 'string', 'max:100'],
        ]);
    }

    /** Normalisasi item: amount = qty x rate. */
    public static function normalizeItems(array $items): array
    {
        return array_values(array_map(fn (array $item, int $i) => [
            'description' => trim((string) $item['description']),
            'qty' => (float) $item['qty'],
            'rate' => (int) $item['rate'],
            'amount' => ManualInvoiceItem::amountFor($item['qty'], (int) $item['rate']),
            'sort_order' => $i,
        ], $items, array_keys($items)));
    }

    /**
     * Matematika InvoiceTemple, dihitung ulang server:
     * subtotal = jumlah amount item; discount dari subtotal;
     * tax dari (subtotal - discount);
     * total = subtotal - discount + tax.
     * Persen terisi (termasuk 0) menang atas nominal kiriman klien.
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
        $discount = ($discountPercent !== null && $discountPercent !== '')
            ? (int) round($subtotal * ((float) $discountPercent) / 100)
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
            ? (int) round($taxBase * ((float) $taxPercent) / 100)
            : (int) ($taxAmount ?? 0);

        return [
            'subtotal' => $subtotal,
            'discount_amount' => $discount,
            'tax_amount' => $tax,
            'total' => $taxBase + $tax,
        ];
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
        $paid = (int) ($data['paid'] ?? 0);
        self::assertPaidNotOverTotal($paid, $totals['total']);

        $invoice = DB::transaction(function () use ($request, $data, $items, $totals, $paid) {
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
                'paid_date' => $data['paid_date'] ?? null,
                'notes' => self::trimOrNull($data['notes'] ?? null),
                // Admin pembuat: isi form, atau admin yang login.
                'issued_by' => self::trimOrNull($data['issued_by'] ?? null)
                    ?? $request->user()?->name,
            ]);
            self::applySigner($invoice, $data, true);
            $invoice->save();
            $invoice->items()->createMany($items);

            return $invoice;
        });

        AuditLog::record('manual_invoice.created',
            'Invoice Advance No. '.$invoice->invoice_no.' dibuat untuk '
            .$invoice->client_name
            .($invoice->category ? ' ('.$invoice->category.')' : '')
            .' total '.Rupiah::format((int) $invoice->total).$source.'.',
            $invoice);

        return $invoice->load('items');
    }

    public static function updateFromRequest(
        Request $request, ManualInvoice $invoice, string $source
    ): ManualInvoice {
        $data = self::validated($request, false);
        $items = array_key_exists('items', $data)
            ? self::normalizeItems($data['items']) : null;
        // Item berubah -> persen discount/tax lama dihitung ulang dari
        // subtotal baru; nominal lama dipertahankan bila persen kosong.
        $discountPercent = array_key_exists('discount_percent', $data)
            ? $data['discount_percent'] : $invoice->discount_percent;
        $taxPercent = array_key_exists('tax_percent', $data)
            ? $data['tax_percent'] : $invoice->tax_percent;
        $totals = self::computeTotals(
            $items !== null
                ? (int) array_sum(array_column($items, 'amount'))
                : (int) $invoice->subtotal,
            $discountPercent,
            array_key_exists('discount_amount', $data)
                ? (isset($data['discount_amount']) ? (int) $data['discount_amount'] : null)
                : (int) $invoice->discount_amount,
            $taxPercent,
            array_key_exists('tax_amount', $data)
                ? (isset($data['tax_amount']) ? (int) $data['tax_amount'] : null)
                : (int) $invoice->tax_amount,
        );
        $paid = array_key_exists('paid', $data)
            ? (int) ($data['paid'] ?? 0) : (int) $invoice->paid_amount;
        self::assertPaidNotOverTotal($paid, $totals['total']);

        DB::transaction(function () use ($invoice, $data, $items, $totals, $paid, $discountPercent, $taxPercent) {
            if (array_key_exists('client_name', $data)) {
                $invoice->client_name = trim($data['client_name']);
            }
            if (array_key_exists('client_whatsapp', $data)) {
                $invoice->client_whatsapp = self::normalizeWhatsapp($data['client_whatsapp']);
            }
            if (array_key_exists('category', $data)) {
                $invoice->category = self::trimOrNull($data['category']);
            }
            if (! empty($data['invoice_date'])) {
                $invoice->invoice_date = $data['invoice_date'];
            }
            if (array_key_exists('due_date', $data)) {
                $invoice->due_date = $data['due_date'];
            }
            if (array_key_exists('paid_date', $data)) {
                $invoice->paid_date = $data['paid_date'];
            }
            if (array_key_exists('notes', $data)) {
                $invoice->notes = self::trimOrNull($data['notes']);
            }
            if (! empty(trim((string) ($data['issued_by'] ?? '')))) {
                $invoice->issued_by = trim($data['issued_by']);
            }
            $invoice->subtotal = $totals['subtotal'];
            $invoice->discount_percent = $discountPercent;
            $invoice->discount_amount = $totals['discount_amount'];
            $invoice->tax_percent = $taxPercent;
            $invoice->tax_amount = $totals['tax_amount'];
            $invoice->total = $totals['total'];
            $invoice->paid_amount = $paid;
            self::applySigner($invoice, $data, false);
            $invoice->save();

            if ($items !== null) {
                $invoice->items()->delete();
                $invoice->items()->createMany($items);
            }
        });

        AuditLog::record('manual_invoice.updated',
            'Invoice Advance No. '.$invoice->invoice_no.' untuk '
            .$invoice->client_name.' diperbarui'.$source
            .' (total '.Rupiah::format((int) $invoice->total)
            .', sisa '.Rupiah::format($invoice->balanceDue()).').',
            $invoice);

        return $invoice->fresh()->load('items');
    }

    public static function delete(ManualInvoice $invoice, string $source): void
    {
        AuditLog::record('manual_invoice.deleted',
            'Invoice Advance No. '.$invoice->invoice_no.' untuk '
            .$invoice->client_name.' dihapus'.$source.'.',
            $invoice);
        $invoice->delete(); // soft delete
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
     */
    public static function summary(): array
    {
        $today = now()->toDateString();
        $status = "(case when paid_amount >= total then 'lunas'"
            ." when due_date is not null and due_date < '$today' then 'overdue'"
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
