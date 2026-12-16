<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Trip extends Model
{
    protected $fillable = [
        'name', 'departure_date', 'price_per_person',
        'seat_quota', 'meeting_points', 'notes',
    ];

    protected $casts = ['departure_date' => 'date'];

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
