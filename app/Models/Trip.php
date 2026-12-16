<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\UploadedFile;
use App\Support\SecureImageUpload;

class Trip extends Model
{
    protected $fillable = [
        'name', 'departure_date', 'price_per_person',
        'seat_quota', 'meeting_points', 'notes', 'photo_path',
    ];

    protected $casts = ['departure_date' => 'date'];

    public function photoUrl(): ?string
    {
        return $this->photo_path ? asset($this->photo_path) : null;
    }

    /**
     * Simpan foto event/trip ke public/images/trips/. Ekstensi akhir
     * dari MIME server (isi file), bukan nama file klien; nama acak.
     * File lama tetap tampil karena photo_path lama tidak diubah.
     */
    public static function storePhoto(UploadedFile $file): string
    {
        return 'images/trips/'.SecureImageUpload::store($file, public_path('images/trips'), 'photo');
    }

    public function deletePhotoFile(): void
    {
        if ($this->photo_path && str_starts_with($this->photo_path, 'images/trips/')) {
            $full = public_path($this->photo_path);
            if (is_file($full)) {
                unlink($full);
            }
        }
    }

    public function participants(): HasMany
    {
        return $this->hasMany(Participant::class);
    }

    public function seatMap(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(SeatMap::class);
    }

    public function seatsTaken(): int
    {
        if (array_key_exists('seats_taken', $this->attributes)) {
            return (int) $this->attributes['seats_taken'];
        }
        return (int) $this->participants->where('booking_status','!=','refund')->sum('pax');
    }

    public function seatsLeft(): int
    {
        return $this->seat_quota - $this->seatsTaken();
    }

    public function moneyIn(): int
    {
        if (array_key_exists('money_in', $this->attributes)) {
            return (int) $this->attributes['money_in'];
        }
        return (int) $this->participants->sum(fn (Participant $p) => $p->netPaid());
    }

    public function moneyOutstanding(): int
    {
        if (array_key_exists('money_outstanding', $this->attributes)) {
            return (int) $this->attributes['money_outstanding'];
        }
        return (int) $this->participants->sum(fn (Participant $p) => $p->balance());
    }

    public function totalBill(): int
    {
        if (array_key_exists('total_bill', $this->attributes)) {
            return (int) $this->attributes['total_bill'];
        }
        return (int) $this->participants->where('booking_status','!=','refund')->sum(fn (Participant $p) => $p->totalDue());
    }
}
