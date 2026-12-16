<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Penempatan satu kursi pada denah duduk trip. */
class SeatAssignment extends Model
{
    protected $fillable = [
        'seat_map_id', 'seat_number', 'label',
        'participant_id', 'occupant_name', 'color',
    ];

    public function seatMap(): BelongsTo
    {
        return $this->belongsTo(SeatMap::class);
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class);
    }

    /** Nomor yang tampil di kursi/tabel (custom bila diisi admin). */
    public function displayLabel(): string
    {
        return $this->label !== null && trim($this->label) !== ''
            ? trim($this->label)
            : (string) $this->seat_number;
    }

    /** Nama penghuni kursi: nama manual menang, lalu nama peserta manifest. */
    public function displayName(): ?string
    {
        if ($this->occupant_name !== null && trim($this->occupant_name) !== '') {
            return trim($this->occupant_name);
        }

        return $this->participant?->name;
    }

    public function isOccupied(): bool
    {
        return $this->participant_id !== null || $this->displayName() !== null;
    }
}
