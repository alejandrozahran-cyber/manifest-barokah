<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sharelock live tour leader: posisi terakhir per tour leader
 * per trip. Hanya tampil di peta pantau (Pak Rizal, Teh Syifa,
 * Zahran) selama sharing aktif DAN belum lewat sharing_until
 * (pilihan durasi 1 jam s.d. 3 hari, kedaluwarsa di server).
 *
 * Batas jujur browser HP: GPS hanya terkirim selama halaman
 * sharelock terbuka (tab ditutup / layar mati lama = kiriman
 * berhenti, posisi terakhir tampil sebagai "basi" sampai
 * durasinya habis). Membuka lagi halaman yang sama otomatis
 * melanjutkan selama belum kedaluwarsa. Sharelock latar
 * belakang sejati butuh aplikasi native, bukan browser.
 */
class TourLeaderLocation extends Model
{
    /** Pilihan durasi sharelock (jam), maksimal 3 hari. */
    public const DURATION_OPTIONS = [1, 3, 6, 12, 24, 48, 72];

    protected $fillable = [
        'user_id', 'trip_id', 'latitude', 'longitude',
        'accuracy', 'sharing', 'sharing_until', 'recorded_at',
    ];

    protected $casts = [
        'sharing' => 'boolean',
        'sharing_until' => 'datetime',
        'recorded_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class)->withTrashed();
    }

    public function mapsUrl(): string
    {
        return 'https://www.google.com/maps?q='.$this->latitude.','.$this->longitude;
    }

    /**
     * Sesi sharelock masih berlaku: sharing aktif dan belum
     * kedaluwarsa. Baris lama tanpa sharing_until dianggap
     * berlaku sampai berhenti (kiriman berikutnya diberi batas
     * 3 hari oleh controller).
     */
    public function isSharingActive(): bool
    {
        return $this->sharing
            && ($this->sharing_until === null || $this->sharing_until->isFuture());
    }

    /** Label sisa durasi, cth. "sampai 31 Des 2026 21.00". */
    public function sharingUntilLabel(): ?string
    {
        return $this->sharing_until
            ? 'sampai '.$this->sharing_until->translatedFormat('d M Y H.i')
            : null;
    }

    /** Posisi dianggap basi bila tidak ada kabar > 10 menit. */
    public function isStale(): bool
    {
        return ! $this->recorded_at
            || $this->recorded_at->lt(now()->subMinutes(10));
    }
}
