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

    public function seatsTaken(): int
    {
        return (int) $this->participants()->sum('pax');
    }

    public function seatsLeft(): int
    {
        return $this->seat_quota - $this->seatsTaken();
    }

    public function moneyIn(): int
    {
        return (int) Payment::whereHas(
            'participant', fn ($q) => $q->where('trip_id', $this->id)
        )->sum('amount');
    }
}
