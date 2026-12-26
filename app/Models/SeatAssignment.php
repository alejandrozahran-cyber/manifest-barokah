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

    /**
     * Nama penghuni kursi. Anggota rombongan tampil sebagai
     * "Putri (Zahran)": nama manual + nama peserta manifest yang
     * mendaftarkan/deposit, supaya ketahuan temannya siapa.
     * Nama otomatis "Zahran (2)" dan nama yang sama dengan peserta
     * tidak ditambah kurung lagi.
     */
    public function displayName(): ?string
    {
        $manual = $this->occupant_name !== null ? trim($this->occupant_name) : '';
        $leader = $this->participant?->name;

        if ($manual !== '') {
            if ($leader === null || strcasecmp($manual, $leader) === 0
                || preg_match('/^'.preg_quote($leader, '/').' \(\d+\)$/i', $manual)) {
                return $manual;
            }

            return $manual.' ('.$leader.')';
        }

        return $leader;
    }

    public function isOccupied(): bool
    {
        return $this->participant_id !== null || $this->displayName() !== null;
    }
}
