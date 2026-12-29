<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sharelock live: posisi terakhir per orang per trip (atau
 * global tanpa trip). Satu tombol Nyalakan/Matikan, tanpa
 * pilihan durasi; pengaman server maksimum 3 hari sejak
 * kiriman terakhir. Semua akun yang login melihat peta pin
 * yang nyala/basi + daftar yang mati di Status Sharelock;
 * yang mati tanpa koordinat, tamu tidak bisa.
 *
 * Batas jujur browser HP: GPS hanya terkirim selama halaman
 * sharelock terbuka (tab ditutup / layar mati lama = kiriman
 * berhenti, posisi terakhir tampil sebagai "basi"). Membuka
 * lagi halaman yang sama otomatis melanjutkan selama belum
 * kedaluwarsa. Latar belakang sejati butuh aplikasi native.
 */
class TourLeaderLocation extends Model
{
    /** Pengaman server: sharelock kedaluwarsa 3 hari sejak kiriman terakhir. */
    public const MAX_HOURS = 72;

    /** @deprecated Klien lama; durasi tidak lagi dipilih pengguna. */
    public const DURATION_OPTIONS = [72];

    /**
     * Akurasi GPS lebih buruk dari ini (meter) dianggap tidak
     * akurat: pin kuning + label "GPS tidak akurat", state
     * basi walau kiriman segar. Posisi tetap disimpan supaya
     * SOS/pemantau tahu perkiraan kasarnya.
     */
    public const INACCURATE_METERS = 500;

    /**
     * Ambang basi: >5 menit tanpa kabar. Heartbeat hemat
     * baterai saat diam 90 detik, jauh di bawah ambang ini,
     * jadi mode hemat tetap tampil nyala; basi hanya bila
     * halaman ditutup/HP mati/sinyal hilang >5 menit.
     */
    public const STALE_MINUTES = 5;

    protected $fillable = [
        'user_id', 'trip_id', 'latitude', 'longitude',
        'accuracy', 'heading', 'speed', 'client_recorded_at',
        'client_mode', 'sharing', 'sharing_until', 'recorded_at',
    ];

    protected $casts = [
        'accuracy' => 'float',
        'heading' => 'float',
        'speed' => 'float',
        'client_recorded_at' => 'datetime',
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
     * lewat pengaman 3 hari sejak kiriman terakhir.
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

    /** GPS terlalu kasar untuk ditampilkan seolah persis. */
    public function isInaccurate(): bool
    {
        return $this->accuracy !== null
            && $this->accuracy > self::INACCURATE_METERS;
    }

    /** Posisi basi bila tidak ada kabar > STALE_MINUTES. */
    public function isStale(): bool
    {
        return ! $this->recorded_at
            || $this->recorded_at->lt(now()->subMinutes(self::STALE_MINUTES));
    }
}
