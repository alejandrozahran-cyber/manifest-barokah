<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Participant extends Model
{
    protected $fillable = [
        'trip_id', 'name', 'whatsapp', 'pax', 'meeting_point',
    ];

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function totalDue(): int
    {
        return $this->trip->price_per_person * $this->pax;
    }

    public function totalPaid(): int
    {
        return (int) $this->payments()->sum('amount');
    }

    public function balance(): int
    {
        return max(0, $this->totalDue() - $this->totalPaid());
    }

    public function status(): string
    {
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
            $number = '62' . substr($number, 1);
        }
        return 'https://wa.me/' . $number . '?text=' . urlencode($text);
    }
}
