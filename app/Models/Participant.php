<?php

namespace App\Models;

use App\Support\Rupiah;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Participant extends Model
{
    protected $fillable = [
        'trip_id', 'name', 'whatsapp', 'pax', 'meeting_point', 'lead_source', 'checked_in_at', 'booking_status', 'refund_amount', 'refunded_at', 'refund_note', 'invoice_no', 'invoice_issued_at', 'invoice_issued_by', 'invoice_signer_name', 'invoice_signer_id',
    ];

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    protected static function booted(): void
    {
        static::created(fn (Participant $participant) => AdminNotification::participantCreated($participant));
    }

    /** Catatan bebas admin untuk peserta ini (permintaan khusus, alergi, janji pelunasan, dll). */
    public function notes(): HasMany
    {
        return $this->hasMany(ParticipantNote::class)
            ->orderByDesc('is_important')->latest();
    }

    public function importantNotesCount(): int
    {
        $this->loadMissing('notes');

        return $this->notes->where('is_important', true)->count();
    }

    public function invoiceSignerProfile(): BelongsTo
    {
        return $this->belongsTo(InvoiceSigner::class, 'invoice_signer_id');
    }

    /** Kursi-kursi peserta ini di denah duduk trip-nya. */
    public function seatAssignments(): HasMany
    {
        return $this->hasMany(SeatAssignment::class)->orderBy('seat_number');
    }

    /** Nomor kursi peserta ini, mis. "3, 4" (kosong bila belum ditempatkan). */
    public function seatNumbers(): string
    {
        $this->loadMissing('seatAssignments');

        return $this->seatAssignments
            ->map(fn (SeatAssignment $a) => $a->displayLabel())
            ->implode(', ');
    }

    protected $casts = ['checked_in_at' => 'datetime', 'refunded_at' => 'datetime', 'invoice_issued_at' => 'date'];
    public const LEAD_SOURCES = ['Instagram','TikTok','Facebook','WhatsApp','Lainnya'];
    public function histories(): HasMany { return $this->hasMany(ParticipantHistory::class)->latest(); }
    public function isRefunded(): bool { return $this->booking_status === 'refund'; }
    public function netPaid(): int { return $this->totalPaid() - (int) $this->refund_amount; }
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('paid_at');
    }

    public function totalDue(): int
    {
        return $this->trip->price_per_person * $this->pax;
    }

    public function totalPaid(): int
    {
        return (int) $this->payments->sum('amount');
    }

    public function balance(): int
    {
        return $this->isRefunded() ? 0 : max(0, $this->totalDue() - $this->totalPaid());
    }

    public function status(): string
    {
        if ($this->isRefunded()) return 'Refund';
        $paid = $this->totalPaid();
        if ($paid <= 0) {
            return 'Belum DP';
        }
        return $paid >= $this->totalDue() ? 'Lunas' : 'Sudah DP';
    }

    public function whatsappLink(string $text): string
    {
        $number = preg_replace('/\D+/', '', $this->whatsapp);
        if (str_starts_with($number, '0')) {
            $number = '62'.substr($number, 1);
        }
        return 'https://wa.me/'.$number.'?text='.urlencode($text);
    }

    private function tripLabel(): string
    {
        return $this->trip->name.' ('.$this->trip->departure_date->translatedFormat('d F Y').')';
    }

    public function billingLink(?int $daysLeft = null): string
    {
        $kapan = $daysLeft === null ? '' : ($daysLeft <= 0
            ? "Keberangkatan hari ini (H-0), mohon pelunasannya hari ini juga ya Kak.\n\n"
            : "Keberangkatan tinggal {$daysLeft} hari lagi (H-{$daysLeft}).\n\n");
        $text = "Halo Kak {$this->name}, kami dari Barokah Tour Indonesia.\n\n"
            .$kapan
            ."Mengingatkan pembayaran untuk {$this->tripLabel()} sebanyak {$this->pax} orang:\n"
            .'Total tagihan: '.Rupiah::format($this->totalDue())."\n"
            .'Sudah dibayar: '.Rupiah::format($this->totalPaid())."\n"
            .'Sisa pembayaran: '.Rupiah::format($this->balance())."\n\n"
            .'Mohon konfirmasi setelah transfer ya Kak. Terima kasih 🙏';
        return $this->whatsappLink($text);
    }

    /**
     * Terbitkan invoice bila belum: nomor acak 11 digit + tanggal terbit +
     * nama admin pembuat (issued_by) + penanda tangan. Yang sudah tercatat
     * tidak ditimpa — menggantinya lewat form custom per invoice.
     */
    public function issueInvoice(?string $issuedBy = null): string
    {
        // Aksi menulis eksplisit (POST terbitkan / PUT custom / API),
        // bukan efek samping membuka halaman. Dikunci supaya dua admin
        // bersamaan tidak menerbitkan dua nomor berbeda.
        if ($this->exists && (! $this->invoice_no || ($issuedBy && ! $this->invoice_issued_by)
            || (! $this->invoice_signer_id && ! $this->invoice_signer_name))) {
            return \Illuminate\Support\Facades\DB::transaction(function () use ($issuedBy) {
                $locked = static::whereKey($this->id)->lockForUpdate()->firstOrFail();
                $number = $locked->issueInvoiceLocked($issuedBy);
                $this->forceFill($locked->only([
                    'invoice_no', 'invoice_issued_at', 'invoice_issued_by',
                    'invoice_signer_id', 'invoice_signer_name',
                ]));

                return $number;
            });
        }

        return $this->issueInvoiceLocked($issuedBy);
    }

    private function issueInvoiceLocked(?string $issuedBy = null): string
    {
        $changed = false;
        if (! $this->invoice_no) {
            do {
                $candidate = str_pad((string) random_int(0, 99999999999), 11, '0', STR_PAD_LEFT);
            } while (static::where('invoice_no', $candidate)->exists());
            $this->invoice_no = $candidate;
            $this->invoice_issued_at = $this->invoice_issued_at ?? now()->toDateString();
            $changed = true;
        }
        if ($issuedBy && ! $this->invoice_issued_by) {
            $this->invoice_issued_by = $issuedBy;
            $changed = true;
        }
        if (! $this->invoice_signer_id && ! $this->invoice_signer_name) {
            $default = InvoiceSigner::defaultSigner();
            $this->invoice_signer_id = $default->id;
            $this->invoice_signer_name = $default->name;
            $changed = true;
        }
        if ($changed && $this->exists) {
            $this->saveQuietly();
        }
        return $this->invoice_no;
    }

    public function invoiceNumber(?string $issuedBy = null): string
    {
        return $this->issueInvoice($issuedBy);
    }

    /** Nama penanda tangan invoice ini (profil terpilih / custom manual / default). */
    public function invoiceSigner(): ?string
    {
        // Tanpa menulis: profil default dibaca saja, tidak dibuat di sini.
        return $this->invoice_signer_name
            ?: $this->invoiceSignerProfile?->name
            ?: InvoiceSigner::where('is_default', true)->value('name')
            ?: InvoiceSetting::query()->value('signer_name')
            ?: 'Syifa Indah';
    }

    /** URL gambar tanda tangan invoice ini, bila profilnya punya gambar. */
    public function invoiceSignatureUrl(): ?string
    {
        if ($this->invoiceSignerProfile) {
            return $this->invoiceSignerProfile->signatureUrl();
        }
        // Nama manual tanpa profil: hanya Syifa Indah yang punya TTD bawaan.
        return $this->invoiceSigner() === 'Syifa Indah'
            ? asset('images/tanda-tangan-syifa.jpg')
            : null;
    }

    /**
     * Pilih penanda tangan invoice ini: profil tersimpan (nama + gambar TTD)
     * atau nama manual. Nama manual yang beda dari profil melepas profilnya
     * supaya gambar TTD orang lain tidak ikut tercetak.
     */
    public function setInvoiceSigner(?int $signerId, ?string $manualName): void
    {
        $manualName = $manualName !== null ? trim($manualName) : null;
        if ($signerId) {
            $profile = InvoiceSigner::findOrFail($signerId);
            if ($manualName === null || $manualName === '' || $manualName === $profile->name) {
                $this->update([
                    'invoice_signer_id' => $profile->id,
                    'invoice_signer_name' => $profile->name,
                ]);
                return;
            }
        }
        if ($manualName !== null && $manualName !== '') {
            $this->update([
                'invoice_signer_id' => null,
                'invoice_signer_name' => $manualName,
            ]);
        }
    }

    public function invoiceDate(): string
    {
        return self::tanggalSingkat($this->invoice_issued_at ?? now());
    }

    public static function tanggalSingkat($date): string
    {
        $bulan = [1=>'Jan',2=>'Feb',3=>'Mar',4=>'Apr',5=>'Mei',6=>'Jun',7=>'Jul',8=>'Agu',9=>'Sep',10=>'Okt',11=>'Nov',12=>'Des'];
        $d = \Illuminate\Support\Carbon::parse($date);
        return $d->format('d').'-'.$bulan[(int) $d->format('n')].'-'.$d->format('Y');
    }

    public function lastPaymentDate(): ?string
    {
        $last = $this->payments->sortBy('paid_at')->last();
        return $last ? self::tanggalSingkat($last->paid_at) : null;
    }

    public function invoiceText(): string
    {
        $status = $this->status();
        $lines = [
            "Halo Kak {$this->name}, terima kasih 🙏",
            '',
            '*INVOICE / BUKTI PEMBAYARAN*',
            'Barokah Tour Indonesia',
            'Invoice No: '.($this->invoice_no ?: '(belum diterbitkan)'),
            '',
            'Trip: '.$this->trip->name,
            'Tanggal keberangkatan: '.$this->trip->departure_date->translatedFormat('l, d F Y'),
            "Jumlah peserta: {$this->pax} orang",
            ...($this->seatNumbers() !== '' ? ['Nomor kursi: '.$this->seatNumbers()] : []),
        ];
        if ($this->meeting_point) {
            $lines[] = 'Titik kumpul: '.$this->meeting_point;
        }
        $lines[] = '';
        $lines[] = 'Total tagihan: '.Rupiah::format($this->totalDue());
        $lines[] = 'Sudah dibayar: '.Rupiah::format($this->totalPaid());
        $lines[] = 'Sisa pelunasan: '.Rupiah::format($this->balance());
        $lines[] = 'Status: '.strtoupper($status);
        $lines[] = '';
        $lines[] = match ($status) {
            'Lunas' => 'Pembayaran Kakak sudah LUNAS ✅ Kursi sudah terkunci. Sampai jumpa di hari keberangkatan.',
            'Sudah DP' => 'DP Kakak sudah kami terima dan kursi sudah terkunci. Sisa pelunasan mohon dibayar sebelum keberangkatan ya Kak.',
            'Refund' => 'Pendaftaran Kakak tercatat REFUND. Hubungi admin bila ada pertanyaan.',
            default => 'Pendaftaran Kakak sudah tercatat. Mohon lakukan DP untuk mengunci kursi ya Kak.',
        };
        $setting = InvoiceSetting::current();
        if ($this->balance() > 0 && $setting->bank_account_number) {
            $lines[] = '';
            $lines[] = 'Pembayaran transfer ke:';
            $lines[] = trim(($setting->bank_name ?? '').' '.$setting->bank_account_number);
            if ($setting->bank_account_name) {
                $lines[] = 'a.n '.$setting->bank_account_name;
            }
        }
        if ($this->invoice_issued_by) {
            $lines[] = '';
            $lines[] = 'Dibuat oleh: '.$this->invoice_issued_by;
        }
        $lines[] = '';
        $lines[] = '— Barokah Tour Indonesia';
        $lines[] = 'Ingat Liburan, Ingat Barokah Tour Indonesia! Barokah Tour? Barokallah!';
        return implode("\n", $lines);
    }

    public function invoiceLink(): string
    {
        return $this->whatsappLink($this->invoiceText());
    }

    public function receiptLink(): string
    {
        $text = "Halo Kak {$this->name}, kami dari Barokah Tour Indonesia.\n\n"
            ."Pembayaran Kakak untuk {$this->tripLabel()} sebanyak {$this->pax} orang sebesar "
            .Rupiah::format($this->totalPaid())." sudah kami terima dan statusnya LUNAS ✅\n\n"
            .'Sampai jumpa di hari keberangkatan. Terima kasih 🙏';
        return $this->whatsappLink($text);
    }

}
