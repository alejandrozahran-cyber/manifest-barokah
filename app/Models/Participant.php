<?php

namespace App\Models;

use App\Support\DocumentNumbers;
use App\Support\ManifestRules;
use App\Support\Rupiah;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Participant extends Model
{
    use SoftDeletes;

    // Kolom qr_token/checked_in_at lama dibiarkan di DB (fitur QR
    // ditunda & check-in dihapus) tetapi tidak lagi dipakai kode.
    protected $fillable = [
        'trip_id', 'name', 'whatsapp', 'pax', 'meeting_point', 'lead_source', 'booking_status', 'refund_amount', 'refunded_at', 'refund_note', 'invoice_no', 'invoice_issued_at', 'invoice_issued_by', 'invoice_signer_name', 'invoice_signer_id', 'invoice_price_per_person',
        'invoice_custom_description', 'invoice_custom_terms', 'invoice_due_date', 'invoice_custom_note', 'invoice_signature_path',
    ];

    public function trip(): BelongsTo
    {
        // Trip di Sampah tetap terbaca untuk peserta historis:
        // harga snapshot/tagihan tidak jadi Rp0 dan label trip
        // tidak 500. Akses trip aktif tetap lewat route binding
        // Trip (trashed = 404) dan query Trip biasa.
        return $this->belongsTo(Trip::class)->withTrashed();
    }

    public function tripIsTrashed(): bool
    {
        $this->loadMissing('trip');

        return $this->trip === null || $this->trip->trashed();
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
        if ($this->relationLoaded('notes')) {
            return $this->notes->where('is_important', true)->count();
        }
        if (array_key_exists('important_notes_count', $this->attributes)) {
            return (int) $this->attributes['important_notes_count'];
        }

        return $this->exists ? $this->notes()->where('is_important', true)->count() : 0;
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
        $assignments = $this->relationLoaded('seatAssignments')
            ? $this->seatAssignments
            : ($this->exists ? $this->seatAssignments()->get() : collect());

        return $assignments
            ->map(fn (SeatAssignment $a) => $a->displayLabel())
            ->implode(', ');
    }

    /**
     * Nomor kursi ASLI peserta ini sebagai daftar integer, mis. [3, 4]
     * (kosong bila belum ditempatkan). Kontrak API untuk klien yang
     * butuh angka (APK): seatNumbers() di atas adalah teks label
     * tampilan ("3A, 4") dan tidak boleh di-parse sebagai daftar.
     *
     * @return int[]
     */
    public function seatNumberList(): array
    {
        $assignments = $this->relationLoaded('seatAssignments')
            ? $this->seatAssignments
            : ($this->exists ? $this->seatAssignments()->get() : collect());

        return $assignments
            ->map(fn (SeatAssignment $a) => (int) $a->seat_number)
            ->values()
            ->all();
    }

    /** Bebaskan semua kursi peserta ini di denah (label nomor custom tetap). */
    public function freeSeats(): void
    {
        foreach ($this->seatAssignments()->get() as $assignment) {
            if ($assignment->label) {
                $assignment->update(['participant_id' => null, 'occupant_name' => null, 'color' => null]);
            } else {
                $assignment->delete();
            }
        }
        $this->unsetRelation('seatAssignments');
    }

    protected $casts = ['refunded_at' => 'datetime', 'invoice_issued_at' => 'date', 'invoice_price_per_person' => 'integer', 'invoice_due_date' => 'date'];

    public const LEAD_SOURCES = ['Instagram', 'TikTok', 'Facebook', 'WhatsApp', 'Lainnya'];

    public function histories(): HasMany
    {
        return $this->hasMany(ParticipantHistory::class)->latest();
    }

    public function isRefunded(): bool
    {
        return $this->booking_status === 'refund';
    }

    /**
     * Uang bersih yang masih dipegang dari peserta ini:
     * total pembayaran dikurangi refund kumulatif. refund_amount
     * adalah total historis yang pernah direfund (tidak dihapus
     * saat reschedule), jadi saldo/status/invoice memakai angka
     * bersih ini — bukan pembayaran kotor.
     */
    public function netPaid(): int
    {
        return $this->totalPaid() - (int) $this->refund_amount;
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('paid_at');
    }

    /**
     * Harga per orang yang berlaku untuk peserta ini: snapshot saat
     * invoice diterbitkan (edit harga trip sesudahnya tidak mengubah
     * invoice/tagihan lama), sebelum itu mengikuti harga trip.
     */
    public function pricePerPerson(): int
    {
        if ($this->invoice_price_per_person !== null) {
            return (int) $this->invoice_price_per_person;
        }
        $this->loadMissing('trip');

        return (int) ($this->trip?->price_per_person ?? 0);
    }

    public function totalDue(): int
    {
        return $this->pricePerPerson() * (int) $this->pax;
    }

    public function totalPaid(): int
    {
        if (array_key_exists('payments_sum_amount', $this->attributes)
            && $this->attributes['payments_sum_amount'] !== null) {
            return (int) $this->attributes['payments_sum_amount'];
        }
        if ($this->relationLoaded('payments')) {
            return (int) $this->payments->sum('amount');
        }

        return $this->exists ? (int) $this->payments()->sum('amount') : 0;
    }

    public function balance(): int
    {
        return $this->isRefunded() ? 0 : max(0, $this->totalDue() - $this->netPaid());
    }

    public function status(): string
    {
        if ($this->isRefunded()) {
            return 'Refund';
        }
        // Harga 0 (gratis/komplimen) = tidak ada tagihan = Lunas,
        // konsisten dengan dashboard invoice.
        if ($this->totalDue() <= 0) {
            return 'Lunas';
        }
        $paid = $this->netPaid();
        if ($paid <= 0) {
            return 'Belum DP';
        }

        return $paid >= $this->totalDue() ? 'Lunas' : 'Sudah DP';
    }

    /** Jatuh tempo pelunasan: custom peserta, selain itu H-5 keberangkatan. */
    public function invoiceDueDate(): ?Carbon
    {
        if (! empty($this->invoice_due_date)) {
            return Carbon::parse($this->invoice_due_date->toDateString());
        }
        $this->loadMissing('trip');
        if (! $this->trip?->departure_date) {
            return null;
        }

        return Carbon::parse(
            $this->trip->departure_date->toDateString())->subDays(5);
    }

    /**
     * Status untuk lembar invoice + WA peserta: sama dengan status()
     * manifest, ditambah Jatuh Tempo bila sisa > 0 dan jatuh tempo
     * (custom/H-5) sudah lewat — konsisten dashboard invoice.
     */
    public function invoiceStatus(): string
    {
        $status = $this->status();
        if ($status === 'Refund' || $status === 'Lunas') {
            return $status;
        }
        $due = $this->invoiceDueDate();

        return $due && now()->startOfDay()->gt($due) ? 'Jatuh Tempo' : $status;
    }

    public function whatsappLink(string $text): string
    {
        // 0062... mentah dari data lama -> 62..., 08... -> 628...
        $number = ManifestRules::whatsappInternational($this->whatsapp);

        return 'https://wa.me/'.$number.'?text='.urlencode($text);
    }

    private function tripLabel(): string
    {
        $this->loadMissing('trip');
        if (! $this->trip) {
            return '(trip sudah dihapus)';
        }

        return $this->trip->name.' ('.$this->trip->departure_date->translatedFormat('d F Y').')'
            .($this->trip->trashed() ? ' (trip di Sampah)' : '');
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
            .'Sudah dibayar: '.Rupiah::format($this->netPaid())."\n"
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
            return DB::transaction(function () use ($issuedBy) {
                $locked = static::whereKey($this->id)->lockForUpdate()->firstOrFail();
                $number = $locked->issueInvoiceLocked($issuedBy);
                $this->forceFill($locked->only([
                    'invoice_no', 'invoice_issued_at', 'invoice_issued_by',
                    'invoice_signer_id', 'invoice_signer_name',
                    'invoice_signature_path', 'invoice_price_per_person',
                ]));

                return $number;
            });
        }

        return $this->issueInvoiceLocked($issuedBy);
    }

    private function issueInvoiceLocked(?string $issuedBy = null): string
    {
        $changed = false;
        $newlyIssued = ! $this->invoice_no;
        if ($newlyIssued) {
            do {
                $candidate = str_pad((string) random_int(0, 99999999999), 11, '0', STR_PAD_LEFT);
            } while (static::withTrashed()->where('invoice_no', $candidate)->exists()
                || ManualInvoice::withTrashed()->where('invoice_no', $candidate)->exists());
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
            $this->invoice_signature_path = $default->signature_path;
            $changed = true;
        }
        if ($this->invoice_price_per_person === null) {
            // Snapshot harga saat invoice terbit. Trip terhapus/
            // hilang: jangan snapshot Rp0 diam-diam.
            $this->loadMissing('trip');
            if (! $this->trip || $this->trip->trashed()) {
                throw ValidationException::withMessages([
                    'invoice' => 'Trip peserta ini sudah dihapus; invoice tidak bisa diterbitkan. Pulihkan tripnya dulu.',
                ]);
            }
            $this->invoice_price_per_person = (int) $this->trip->price_per_person;
            $changed = true;
        }
        if ($changed && $this->exists) {
            // Tabrakan nomor acak dengan request bersamaan dicoba
            // ulang dengan nomor baru, bukan 500.
            $attempt = 0;
            while (true) {
                try {
                    $this->saveQuietly();
                    break;
                } catch (QueryException $e) {
                    if (! $newlyIssued || ++$attempt >= 5
                        || ! DocumentNumbers::isUniqueViolation($e, 'invoice_no')) {
                        throw $e;
                    }
                    do {
                        $candidate = str_pad((string) random_int(0, 99999999999), 11, '0', STR_PAD_LEFT);
                    } while (static::withTrashed()->where('invoice_no', $candidate)->exists()
                        || ManualInvoice::withTrashed()->where('invoice_no', $candidate)->exists());
                    $this->invoice_no = $candidate;
                }
            }
        }
        if ($newlyIssued && $this->exists) {
            AuditLog::record('invoice.issued',
                'Invoice No. '.$this->invoice_no.' diterbitkan untuk '.$this->name
                .($this->invoice_issued_by ? ' oleh '.$this->invoice_issued_by : '').'.',
                $this, strict: true);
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
        if ($this->invoice_signer_name) {
            return $this->invoice_signer_name;
        }
        if ($this->invoice_signer_id && $this->invoiceSignerProfile) {
            return $this->invoiceSignerProfile->name;
        }

        return InvoiceSigner::fallbackName();
    }

    /** URL gambar tanda tangan invoice ini, bila profilnya punya gambar. */
    public function invoiceSignatureUrl(): ?string
    {
        // Snapshot path saat invoice diterbitkan/dipilih: edit profil
        // sesudahnya tidak mengubah TTD invoice ini.
        if (! empty($this->invoice_signature_path)) {
            return InvoiceSigner::signatureUrlForPath($this->invoice_signature_path, $this->invoice_signer_id);
        }
        if ($this->invoice_signer_id && $this->invoiceSignerProfile) {
            return $this->invoiceSignerProfile->signatureUrl();
        }

        // Nama manual tanpa profil TIDAK meminjam TTD default orang
        // lain, walau namanya sama dengan pemilik TTD bawaan.
        return null;
    }

    /**
     * Pilih penanda tangan invoice ini: profil tersimpan (nama + gambar TTD)
     * atau nama manual. Nama manual yang beda dari profil melepas profilnya
     * supaya gambar TTD orang lain tidak ikut tercetak.
     */
    public function setInvoiceSigner(?int $signerId, ?string $manualName): void
    {
        $selection = InvoiceSigner::resolveSelection($signerId, $manualName);
        if ($selection !== null) {
            $this->update([
                'invoice_signer_id' => $selection['id'],
                'invoice_signer_name' => $selection['name'],
                'invoice_signature_path' => $selection['signature_path'],
            ]);
        }
    }

    public function invoiceDate(): string
    {
        return self::tanggalSingkat($this->invoice_issued_at ?? now());
    }

    public static function tanggalSingkat($date): string
    {
        $bulan = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];
        $d = Carbon::parse($date);

        return $d->format('d').'-'.$bulan[(int) $d->format('n')].'-'.$d->format('Y');
    }

    public function lastPaymentDate(): ?string
    {
        $last = $this->payments->sortBy('paid_at')->last();

        return $last ? self::tanggalSingkat($last->paid_at) : null;
    }

    public function invoiceText(): string
    {
        $status = $this->invoiceStatus();
        $lines = [
            "Halo Kak {$this->name}, terima kasih 🙏",
            '',
            '*INVOICE / BUKTI PEMBAYARAN*',
            'Barokah Tour Indonesia',
            'Invoice No: '.($this->invoice_no ?: '(belum diterbitkan)'),
            '',
            'Trip: '.($this->trip?->name ?? '(trip sudah dihapus)'),
            'Tanggal keberangkatan: '.($this->trip?->departure_date?->translatedFormat('l, d F Y') ?? '-'),
            "Jumlah peserta: {$this->pax} orang",
            ...(! $this->isRefunded() && $this->seatNumbers() !== '' ? ['Nomor kursi: '.$this->seatNumbers()] : []),
        ];
        if ($this->meeting_point) {
            $lines[] = 'Titik kumpul: '.$this->meeting_point;
        }
        if (! empty($this->invoice_custom_description)) {
            $lines[] = 'Deskripsi: '.$this->invoice_custom_description;
        }
        if ($due = $this->invoiceDueDate()) {
            $lines[] = 'Jatuh tempo pelunasan: '.$due->translatedFormat('d F Y');
        }
        $lines[] = '';
        $lines[] = 'Total tagihan: '.Rupiah::format($this->totalDue());
        if ((int) $this->refund_amount > 0) {
            $lines[] = 'Sudah direfund: '.Rupiah::format((int) $this->refund_amount);
            $lines[] = 'Sudah dibayar (bersih): '.Rupiah::format($this->netPaid());
        } else {
            $lines[] = 'Sudah dibayar: '.Rupiah::format($this->netPaid());
        }
        $lines[] = 'Sisa pelunasan: '.Rupiah::format($this->balance());
        $lines[] = 'Status: '.strtoupper($status);
        $lines[] = '';
        if (! $this->trip || $this->trip->trashed()) {
            $lines[] = 'ARSIP: trip ini di Sampah / sudah dihapus. Jangan lakukan pembayaran baru; hubungi admin untuk konfirmasi.';

            return implode("\n", $lines);
        }
        $lines[] = match ($status) {
            'Lunas' => 'Pembayaran Kakak sudah LUNAS ✅ Kursi sudah terkunci. Sampai jumpa di hari keberangkatan.',
            'Sudah DP' => 'DP Kakak sudah kami terima dan kursi sudah terkunci. Sisa pelunasan mohon dibayar sebelum jatuh tempo ya Kak.',
            'Jatuh Tempo' => 'Invoice ini sudah melewati jatuh tempo pelunasan. Mohon sisa pelunasannya segera dibayar ya Kak.',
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
        // Hanya terms khusus peserta yang masuk teks WA; terms umum tetap di invoice cetak.
        $terms = $this->invoice_custom_terms;
        if ($terms) {
            $lines[] = '';
            $lines[] = 'Ketentuan: '.$terms;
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
            .Rupiah::format($this->netPaid())." sudah kami terima dan statusnya LUNAS ✅\n\n"
            .'Sampai jumpa di hari keberangkatan. Terima kasih 🙏';

        return $this->whatsappLink($text);
    }
}
