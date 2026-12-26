<?php

namespace App\Models;

use App\Support\LikePattern;
use App\Support\ManifestRules;
use App\Support\Rupiah;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

/**
 * Invoice Advance — invoice buatan sendiri satu per satu ala
 * InvoiceTemple, bebas untuk apa saja: open trip, sewa bus,
 * gathering, study tour, event, jasa lain. Beda dari invoice
 * peserta trip (Participant), invoice ini berdiri sendiri:
 * klien bebas, item bebas multi-baris, kategori bebas.
 *
 * Rumus InvoiceTemple: amount item = qty x rate;
 * subtotal = jumlah amount; discount dari subtotal;
 * tax dari (subtotal - discount);
 * total = subtotal - discount + tax;
 * sisa (balance due) = total - paid.
 * discount tidak boleh melebihi subtotal, paid tidak boleh
 * melebihi total. Angka dari klien tidak dipercaya: server
 * menghitung ulang (persen diisi = nominal dari persen).
 */
class ManualInvoice extends Model
{
    use SoftDeletes;

    /** Saran kategori/jenis layanan (tetap teks bebas). */
    public const CATEGORIES = [
        'Open Trip', 'Sewa Bus', 'Gathering', 'Study Tour', 'Event', 'Lainnya',
    ];

    protected $fillable = [
        'invoice_no', 'client_name', 'client_whatsapp', 'category',
        'invoice_date', 'due_date', 'subtotal',
        'discount_percent', 'discount_amount', 'tax_percent', 'tax_amount',
        'total', 'paid_amount',
        'paid_date', 'notes', 'issued_by', 'signer_id', 'signer_name', 'signer_signature_path', 'source_estimate_id',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'due_date' => 'date',
        'paid_date' => 'date',
        'subtotal' => 'integer',
        'discount_percent' => 'decimal:2',
        'discount_amount' => 'integer',
        'tax_percent' => 'decimal:2',
        'tax_amount' => 'integer',
        'total' => 'integer',
        'paid_amount' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (ManualInvoice $invoice) {
            if (! $invoice->invoice_no) {
                $invoice->invoice_no = static::generateInvoiceNo();
            }
            if (! $invoice->invoice_date) {
                $invoice->invoice_date = now()->toDateString();
            }
        });

        // discount <= subtotal dan paid <= total, di jalur mana pun.
        static::saving(function (ManualInvoice $invoice) {
            if ((int) $invoice->discount_amount > (int) $invoice->subtotal) {
                throw ValidationException::withMessages([
                    'discount_amount' => 'Diskon ('.Rupiah::format((int) $invoice->discount_amount)
                        .') tidak boleh melebihi subtotal ('
                        .Rupiah::format((int) $invoice->subtotal).').',
                ]);
            }
            if ((int) $invoice->paid_amount < 0) {
                throw ValidationException::withMessages([
                    'paid' => 'Jumlah dibayar tidak boleh negatif.',
                ]);
            }
            if ((int) $invoice->paid_amount > (int) $invoice->total) {
                throw ValidationException::withMessages([
                    'paid' => 'Jumlah dibayar ('.Rupiah::format((int) $invoice->paid_amount)
                        .') tidak boleh melebihi total invoice ('
                        .Rupiah::format((int) $invoice->total).').',
                ]);
            }
        });
    }

    /**
     * Nomor acak 11 digit unik — tidak tabrakan dengan invoice
     * Advance lain (termasuk yang sudah dihapus) maupun nomor
     * invoice peserta (participants.invoice_no).
     */
    public static function generateInvoiceNo(): string
    {
        do {
            $candidate = str_pad((string) random_int(0, 99999999999), 11, '0', STR_PAD_LEFT);
        } while (
            static::withTrashed()->where('invoice_no', $candidate)->exists()
            || Participant::withTrashed()->where('invoice_no', $candidate)->exists()
        );

        return $candidate;
    }

    public function items(): HasMany
    {
        return $this->hasMany(ManualInvoiceItem::class)
            ->orderBy('sort_order')->orderBy('id');
    }

    public function signerProfile(): BelongsTo
    {
        return $this->belongsTo(InvoiceSigner::class, 'signer_id');
    }

    /** Kwitansi aktif yang terhubung ke invoice ini. */
    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class, 'manual_invoice_id')->latest('receipt_date')->latest('id');
    }

    public function sourceEstimate(): BelongsTo
    {
        return $this->belongsTo(Estimate::class, 'source_estimate_id')->withTrashed();
    }

    /** Subtotal dari item: jumlah amount (qty x rate). */
    public function subtotalFromItems(): int
    {
        $items = $this->relationLoaded('items')
            ? $this->items
            : ($this->exists ? $this->items()->get() : collect());

        return (int) $items->sum('amount');
    }

    /** Persen untuk JSON/tampilan: null bila nominal, int bila utuh. */
    public static function percentValue(mixed $percent): int|float|null
    {
        if ($percent === null || $percent === '') {
            return null;
        }
        $hundredths = ManualInvoiceItem::qtyHundredths((string) $percent);

        return $hundredths % 100 === 0 ? intdiv($hundredths, 100) : $hundredths / 100;
    }

    public function discountPercent(): int|float|null
    {
        return static::percentValue($this->discount_percent);
    }

    public function taxPercent(): int|float|null
    {
        return static::percentValue($this->tax_percent);
    }

    public function paid(): int
    {
        return (int) $this->paid_amount;
    }

    /** Sisa yang belum dibayar = total - paid. */
    public function balanceDue(): int
    {
        return max(0, (int) $this->total - $this->paid());
    }

    /**
     * Status: lunas bila sisa 0; overdue bila jatuh tempo sudah
     * lewat dan masih ada sisa; selain itu belum (belum lunas).
     */
    public function status(): string
    {
        if ((int) $this->total > 0 && $this->balanceDue() <= 0) {
            return 'lunas';
        }
        if ($this->due_date && $this->due_date->lt(now()->startOfDay())) {
            return 'overdue';
        }

        return 'belum';
    }

    public function statusLabel(): string
    {
        return match ($this->status()) {
            'lunas' => 'Lunas',
            'overdue' => 'Overdue',
            default => 'Belum Lunas',
        };
    }

    /** Filter status turunan (lunas/belum/overdue) di query. */
    public function scopeStatus(Builder $query, ?string $status): Builder
    {
        $today = now()->toDateString();

        return match ($status) {
            'lunas' => $query->where('total', '>', 0)->whereColumn('paid_amount', '>=', 'total'),
            'overdue' => $query->whereColumn('paid_amount', '<', 'total')
                ->whereNotNull('due_date')->where('due_date', '<', $today),
            'belum' => $query->where(fn (Builder $q) => $q
                    ->where('total', '<=', 0)
                    ->orWhereColumn('paid_amount', '<', 'total'))
                ->where(fn (Builder $q) => $q->whereNull('due_date')
                    ->orWhere('due_date', '>=', $today)),
            default => $query,
        };
    }

    /** Cari berdasarkan nama klien, nomor invoice, kategori, atau WA. */
    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        $search = trim((string) $search);
        if ($search === '') {
            return $query;
        }
        $digits = preg_replace('/\D+/', '', $search);
        // Semua cabang OR dibungkus satu grup: orWhere WA di level
        // atas akan membocorkan baris soft-deleted (deleted_at is
        // null OR client_whatsapp LIKE ...) ke hasil pencarian.
        return $query->where(function (Builder $q) use ($search, $digits) {
            LikePattern::search($q,
                ['client_name', 'invoice_no', 'category'], $search);
            if ($digits !== '') {
                // WA tersimpan 08..., dicari +62.../62... tetap ketemu.
                $normalized = str_starts_with($digits, '62') ? '0'.substr($digits, 2) : $digits;
                $q->orWhereRaw('client_whatsapp like ? escape ?',
                    ['%'.LikePattern::escape($normalized).'%', '\\']);
            }
        });
    }

    public function scopeCategory(Builder $query, ?string $category): Builder
    {
        $category = trim((string) $category);

        return $category === '' ? $query : $query->where('category', $category);
    }

    /**
     * Pilih penanda tangan: profil tersimpan (nama + gambar TTD)
     * atau nama manual — pola Participant::setInvoiceSigner.
     * Nama manual yang beda dari profil melepas profilnya supaya
     * gambar TTD orang lain tidak ikut tercetak. Hanya mengisi
     * atribut; pemanggil yang menyimpan.
     */
    public function applySigner(?int $signerId, ?string $manualName): void
    {
        $manualName = $manualName !== null ? trim($manualName) : null;
        if ($signerId) {
            $profile = InvoiceSigner::findOrFail($signerId);
            if ($manualName === null || $manualName === '' || $manualName === $profile->name) {
                $this->signer_id = $profile->id;
                $this->signer_name = $profile->name;
                $this->signer_signature_path = $profile->signature_path;

                return;
            }
        }
        if ($manualName !== null && $manualName !== '') {
            $this->signer_id = null;
            $this->signer_name = $manualName;
            $this->signer_signature_path = null;
        }
    }

    /** Seperti applySigner(), tetapi langsung disimpan. */
    public function setInvoiceSigner(?int $signerId, ?string $manualName): void
    {
        $this->applySigner($signerId, $manualName);
        if ($this->exists && $this->isDirty(['signer_id', 'signer_name', 'signer_signature_path'])) {
            $this->save();
        }
    }

    /** Nama penanda tangan invoice ini (profil terpilih / manual / default). */
    public function signerName(): ?string
    {
        return $this->signer_name
            ?: $this->signerProfile?->name
            ?: InvoiceSigner::where('is_default', true)->value('name')
            ?: InvoiceSetting::query()->value('signer_name')
            ?: 'Syifa Indah';
    }

    /** URL gambar tanda tangan invoice ini, bila profilnya punya gambar. */
    public function signatureUrl(): ?string
    {
        if (! empty($this->signer_signature_path)) {
            return InvoiceSigner::signatureUrlForPath($this->signer_signature_path, $this->signer_id);
        }
        if ($this->signer_id && $this->signerProfile) {
            return $this->signerProfile->signatureUrl();
        }
        // Nama manual tanpa profil tidak meminjam TTD default orang lain.
        return null;
    }

    /** Teks invoice lengkap untuk WhatsApp. */
    public function invoiceText(): string
    {
        $this->loadMissing('items');
        $lines = [
            "Halo Kak {$this->client_name}, terima kasih 🙏",
            '',
            '*INVOICE / BUKTI PEMBAYARAN*',
            'Barokah Tour Indonesia',
            'Invoice No: '.$this->invoice_no,
        ];
        if ($this->category) {
            $lines[] = 'Jenis layanan: '.$this->category;
        }
        $lines[] = 'Tanggal invoice: '
            .($this->invoice_date?->translatedFormat('d F Y') ?? '-');
        if ($this->due_date) {
            $lines[] = 'Jatuh tempo: '.$this->due_date->translatedFormat('d F Y');
        }
        $lines[] = '';
        $lines[] = 'Rincian:';
        foreach ($this->items as $item) {
            $lines[] = '- '.$item->description.' — '.$item->qtyValue()
                .' x '.Rupiah::format((int) $item->rate)
                .' = '.Rupiah::format((int) $item->amount);
        }
        $lines[] = '';
        $lines[] = 'Subtotal: '.Rupiah::format((int) $this->subtotal);
        if ((int) $this->discount_amount > 0) {
            $lines[] = 'Diskon'.($this->discountPercent() !== null
                ? ' ('.$this->discountPercent().'%)' : '')
                .': -'.Rupiah::format((int) $this->discount_amount);
        }
        if ((int) $this->tax_amount > 0) {
            $lines[] = 'Pajak'.($this->taxPercent() !== null
                ? ' ('.$this->taxPercent().'%)' : '')
                .': '.Rupiah::format((int) $this->tax_amount);
        }
        $lines[] = 'Total tagihan: '.Rupiah::format((int) $this->total);
        $lines[] = 'Sudah dibayar: '.Rupiah::format($this->paid())
            .($this->paid_date
                ? ' ('.$this->paid_date->translatedFormat('d F Y').')' : '');
        $lines[] = 'Sisa pelunasan: '.Rupiah::format($this->balanceDue());
        $lines[] = 'Status: '.strtoupper($this->statusLabel());
        $lines[] = '';
        $lines[] = match ($this->status()) {
            'lunas' => 'Pembayaran Kakak sudah LUNAS ✅ Terima kasih sudah mempercayakan perjalanan Kakak ke Barokah Tour Indonesia.',
            'overdue' => 'Invoice ini sudah melewati jatuh tempo. Mohon sisa pelunasannya segera dibayar ya Kak.',
            default => 'Mohon sisa pelunasannya dibayar sebelum jatuh tempo ya Kak.',
        };
        $setting = InvoiceSetting::current();
        if ($this->balanceDue() > 0 && $setting->bank_account_number) {
            $lines[] = '';
            $lines[] = 'Pembayaran transfer ke:';
            $lines[] = trim(($setting->bank_name ?? '').' '.$setting->bank_account_number);
            if ($setting->bank_account_name) {
                $lines[] = 'a.n '.$setting->bank_account_name;
            }
        }
        if ($this->notes) {
            $lines[] = '';
            $lines[] = 'Catatan: '.$this->notes;
        }
        if ($this->issued_by) {
            $lines[] = '';
            $lines[] = 'Dibuat oleh: '.$this->issued_by;
        }
        $lines[] = '';
        $lines[] = '— Barokah Tour Indonesia';
        $lines[] = 'Ingat Liburan, Ingat Barokah Tour Indonesia! Barokah Tour? Barokallah!';

        return implode("\n", $lines);
    }

    /** Link wa.me berisi teks invoice, atau null bila tanpa nomor WA. */
    public function invoiceLink(): ?string
    {
        // 0062... mentah dari form/data lama -> 62..., 08... -> 628...
        $number = ManifestRules::whatsappInternational($this->client_whatsapp);
        if ($number === '') {
            return null;
        }

        return 'https://wa.me/'.$number.'?text='.urlencode($this->invoiceText());
    }

    /**
     * Data lembar invoice format Barokah (invoices._sheet),
     * sama persis dengan invoice peserta + item multi-baris,
     * kategori, jatuh tempo, dan catatan.
     */
    public function sheetData(?InvoiceSetting $setting = null): array
    {
        $setting ??= InvoiceSetting::current();
        $this->loadMissing('items');

        return [
            'company_name' => $setting->company_name,
            'brand_name' => $setting->brand_name,
            'address' => $setting->address,
            'mobile' => $setting->mobile,
            'telephone' => $setting->telephone,
            'email' => $setting->email,
            'website' => $setting->website,
            'bill_to' => $this->client_name,
            'category' => $this->category,
            'invoice_no' => $this->invoice_no,
            'invoice_date' => Participant::tanggalSingkat($this->invoice_date ?? now()),
            'due_date' => $this->due_date
                ? Participant::tanggalSingkat($this->due_date) : null,
            'items' => $this->items->map(fn (ManualInvoiceItem $item) => [
                'description' => $item->description,
                'qty' => $item->qtyValue(),
                'rate' => (int) $item->rate,
                'amount' => (int) $item->amount,
            ])->values()->all(),
            'subtotal' => (int) $this->subtotal,
            'discount_percent' => $this->discountPercent(),
            'discount_amount' => (int) $this->discount_amount,
            'tax_percent' => $this->taxPercent(),
            'tax_amount' => (int) $this->tax_amount,
            'total' => (int) $this->total,
            'paid' => $this->paid(),
            'paid_date' => $this->paid_date
                ? Participant::tanggalSingkat($this->paid_date) : null,
            'balance' => $this->balanceDue(),
            'notes' => $this->notes,
            'bank_name' => $setting->bank_name,
            'bank_account_number' => $setting->bank_account_number,
            'bank_account_name' => $setting->bank_account_name,
            'terms' => $setting->termLines(),
            'signer_name' => $this->signerName(),
            'signature_url' => $this->signatureUrl(),
            'issued_by' => $this->issued_by,
        ];
    }

    /** Bentuk JSON satu invoice Advance untuk API/Flutter. */
    public function toApiArray(): array
    {
        $this->loadMissing('items');

        return [
            'id' => $this->id,
            'invoice_no' => $this->invoice_no,
            'client_name' => $this->client_name,
            'client_whatsapp' => $this->client_whatsapp,
            'category' => $this->category,
            'invoice_date' => $this->invoice_date?->toDateString(),
            'due_date' => $this->due_date?->toDateString(),
            'items' => $this->items->map(fn (ManualInvoiceItem $item) => [
                'description' => $item->description,
                'qty' => $item->qtyValue(),
                'rate' => (int) $item->rate,
                'amount' => (int) $item->amount,
            ])->values()->all(),
            'subtotal' => (int) $this->subtotal,
            'discount_percent' => $this->discountPercent(),
            'discount_amount' => (int) $this->discount_amount,
            'tax_percent' => $this->taxPercent(),
            'tax_amount' => (int) $this->tax_amount,
            'total' => (int) $this->total,
            'paid' => $this->paid(),
            // Rincian paid bila query memuat withSum('receipts', 'amount'):
            // paid = manual_paid + receipts_total (selalu sinkron).
            'receipts_total' => isset($this->receipts_sum_amount)
                ? (int) $this->receipts_sum_amount : null,
            'manual_paid' => isset($this->receipts_sum_amount)
                ? max(0, $this->paid() - (int) $this->receipts_sum_amount) : null,
            'paid_date' => $this->paid_date?->toDateString(),
            'balance_due' => $this->balanceDue(),
            'status' => $this->status(),
            'status_label' => $this->statusLabel(),
            'notes' => $this->notes,
            'issued_by' => $this->issued_by,
            'signer_id' => $this->signer_id,
            'signer_name' => $this->signerName(),
            'source_estimate_id' => $this->source_estimate_id,
            'signature_url' => $this->signatureUrl(),
            'invoice_text' => $this->invoiceText(),
            'invoice_link' => $this->invoiceLink(),
        ];
    }
}
