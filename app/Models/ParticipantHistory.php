<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParticipantHistory extends Model
{
    protected $fillable = ['participant_id', 'type', 'from_trip_id', 'to_trip_id', 'amount', 'note'];

    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class);
    }

    public function fromTrip(): BelongsTo
    {
        return $this->belongsTo(Trip::class, 'from_trip_id');
    }

    public function toTrip(): BelongsTo
    {
        return $this->belongsTo(Trip::class, 'to_trip_id');
    }
}
