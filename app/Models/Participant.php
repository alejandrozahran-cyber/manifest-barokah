<?php

namespace App\Models;

use App\Support\Rupiah;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Participant extends Model
{
    protected $fillable = [
        'trip_id', 'name', 'whatsapp', 'pax', 'meeting_point', 'lead_source', 'checked_in_at', 'booking_status', 'refund_amount', 'refunded_at', 'refund_note',
    ];

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    protected $casts = ['checked_in_at' => 'datetime', 'refunded_at' => 'datetime'];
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

    public function billingLink(): string
    {
        $text = "Halo Kak {$this->name}, kami dari Barokah Tour Indonesia.\n\n"
            ."Mengingatkan pembayaran untuk {$this->tripLabel()} sebanyak {$this->pax} orang:\n"
            .'Total tagihan: '.Rupiah::format($this->totalDue())."\n"
            .'Sudah dibayar: '.Rupiah::format($this->totalPaid())."\n"
            .'Sisa pembayaran: '.Rupiah::format($this->balance())."\n\n"
            .'Mohon konfirmasi setelah transfer ya Kak. Terima kasih 🙏';
        return $this->whatsappLink($text);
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
