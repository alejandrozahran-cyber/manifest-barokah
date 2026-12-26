<?php

namespace App\Models;

use App\Support\LikePattern;
use App\Support\Rupiah;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Receipt / kwitansi pembayaran ala InvoiceTemple.
 * Bila terhubung ke invoice Advance, nominalnya menambah
 * paid_amount invoice itu (sisa = total - paid ikut berubah);
 * menghapus kwitansi membalikkan nominalnya.
 */
class Receipt extends Model
{
    use SoftDeletes;

    public const METHODS = ['Transfer', 'Tunai', 'QRIS', 'Kartu', 'Lainnya'];

    protected $fillable = [
        'receipt_no', 'manual_invoice_id', 'client_name', 'client_whatsapp',
        'amount', 'method', 'receipt_date', 'notes', 'issued_by',
    ];

    protected $casts = ['receipt_date' => 'date', 'amount' => 'integer'];

    protected static function booted(): void
    {
        static::creating(function (Receipt $receipt) {
            $receipt->receipt_no ??= static::generateNo();
            $receipt->receipt_date ??= now()->toDateString();
            $receipt->method ??= 'Transfer';
        });
    }

    public static function generateNo(): string
    {
        do {
            $candidate = 'RCPT-'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        } while (static::withTrashed()->where('receipt_no', $candidate)->exists());

        return $candidate;
    }

    public function manualInvoice(): BelongsTo
    {
        return $this->belongsTo(ManualInvoice::class, 'manual_invoice_id');
    }

    /**
     * Kwitansi yang terhitung di total/laporan: kwitansi mandiri
     * (tanpa invoice) + kwitansi invoice Advance yang masih aktif.
     * Kwitansi milik invoice yang masuk Sampah TIDAK terhitung —
     * invoice-nya sendiri juga keluar dari ringkasan invoice,
     * jadi kedua laporan rekonsiliasi. Baris kwitansinya tetap
     * ada/terlihat di daftar dan terhitung lagi bila invoice
     * dipulihkan dari Sampah.
     */
    public function scopeCountedInTotals(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->whereNull('receipts.manual_invoice_id')
            ->orWhereExists(fn ($sub) => $sub->selectRaw('1')
                ->from('manual_invoices')
                ->whereColumn('manual_invoices.id', 'receipts.manual_invoice_id')
                ->whereNull('manual_invoices.deleted_at')));
    }

    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        return LikePattern::search($query,
            ['client_name', 'receipt_no', 'method'], $search);
    }

    public function receiptText(): string
    {
        $this->loadMissing('manualInvoice');
        $lines = [
            "Halo Kak {$this->client_name}, terima kasih 🙏", '',
            '*KWITANSI PEMBAYARAN / RECEIPT*', 'Barokah Tour Indonesia',
            'Receipt No: '.$this->receipt_no,
            'Tanggal: '.($this->receipt_date?->translatedFormat('d F Y') ?? '-'),
            'Diterima dari: '.$this->client_name,
            'Jumlah: '.Rupiah::format((int) $this->amount),
            'Metode: '.$this->method,
        ];
        if ($this->manualInvoice) {
            $lines[] = 'Untuk Invoice No: '.$this->manualInvoice->invoice_no;
            $lines[] = 'Total invoice: '.Rupiah::format((int) $this->manualInvoice->total);
            $lines[] = 'Sisa pelunasan: '.Rupiah::format($this->manualInvoice->balanceDue());
            $lines[] = 'Status: '.strtoupper($this->manualInvoice->statusLabel());
        }
        if ($this->notes) {
            $lines[] = 'Catatan: '.$this->notes;
        }
        if ($this->issued_by) {
            $lines[] = 'Diterima oleh: '.$this->issued_by;
        }
        $lines[] = '';
        $lines[] = '— Barokah Tour Indonesia';
        $lines[] = 'Ingat Liburan, Ingat Barokah Tour Indonesia! Barokah Tour? Barokallah!';

        return implode("\n", $lines);
    }

    public function receiptLink(): ?string
    {
        return Estimate::waLink($this->client_whatsapp, $this->receiptText());
    }

    public function toApiArray(): array
    {
        $this->loadMissing('manualInvoice');

        return [
            'id' => $this->id,
            'receipt_no' => $this->receipt_no,
            'client_name' => $this->client_name,
            'client_whatsapp' => $this->client_whatsapp,
            'manual_invoice_id' => $this->manual_invoice_id,
            'invoice_no' => $this->manualInvoice?->invoice_no,
            'amount' => (int) $this->amount,
            'method' => $this->method,
            'receipt_date' => $this->receipt_date?->toDateString(),
            'notes' => $this->notes,
            'issued_by' => $this->issued_by,
            'receipt_text' => $this->receiptText(),
            'receipt_link' => $this->receiptLink(),
        ];
    }
}
