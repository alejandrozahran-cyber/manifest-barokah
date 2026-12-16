<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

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

    /** Simpan foto event/trip upload-an admin ke public/images/trips/. */
    public static function storePhoto(UploadedFile $file): string
    {
        $dir = public_path('images/trips');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $name = Str::uuid().'.'.strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $file->move($dir, $name);
        return 'images/trips/'.$name;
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
        return (int) $this->participants->where('booking_status','!=','refund')->sum('pax');
    }

    public function seatsLeft(): int
    {
        return $this->seat_quota - $this->seatsTaken();
    }

    public function moneyIn(): int
    {
        return (int) $this->participants->sum(fn (Participant $p) => $p->netPaid());
    }

    public function moneyOutstanding(): int
    {
        return (int) $this->participants->sum(fn (Participant $p) => $p->balance());
    }

    public function totalBill(): int
    {
        return (int) $this->participants->where('booking_status','!=','refund')->sum(fn (Participant $p) => $p->totalDue());
    }
}
