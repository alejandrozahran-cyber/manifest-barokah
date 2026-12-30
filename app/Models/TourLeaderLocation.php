<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sharelock live ala WhatsApp live location: posisi
 * terakhir per orang, sesi berbagi berdurasi pilihan
 * 15 menit / 1 jam / 8 jam / Sampai saya matikan
 * (maksimal 3 hari), expiry server di sharing_until.
 * Semua akun yang login melihat peta 2D pin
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
    /** Maksimal sesi: Sampai saya matikan, pengaman 3 hari. */
    public const MAX_MINUTES = 4320;

    public const MAX_HOURS = 72;

    /** Pilihan durasi ala WhatsApp + Sampai saya matikan. */
    public const DURATION_OPTIONS = [15, 60, 480, 4320];

    /** Bawaan klien lama tanpa pilihan: 8 jam (satu trip). */
    public const DEFAULT_MINUTES = 480;

    public const DURATION_LABELS = [
        15 => '15 menit',
        60 => '1 jam',
        480 => '8 jam',
        4320 => 'Sampai saya matikan',
    ];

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
        'client_mode', 'report_id', 'sharing', 'sharing_started_at',
        'sharing_duration_minutes', 'sharing_until', 'recorded_at',
    ];

    protected $casts = [
        'accuracy' => 'float',
        'heading' => 'float',
        'speed' => 'float',
        'client_recorded_at' => 'datetime',
        'sharing' => 'boolean',
        'sharing_started_at' => 'datetime',
        'sharing_duration_minutes' => 'integer',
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

    /** Laporan trip yang dikaitkan ke sesi ini, bila ada. */
    public function report(): BelongsTo
    {
        return $this->belongsTo(TourLeaderReport::class);
    }

    public function mapsUrl(): string
    {
        return 'https://www.google.com/maps?q='.$this->latitude.','.$this->longitude;
    }

    /** Sesi masih berlaku: berbagi dan belum lewat expiry. */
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

    /** Sisa detik sesi, null bila tidak berbagi/tanpa expiry. */
    public function remainingSeconds(): ?int
    {
        if (! $this->isSharingActive() || ! $this->sharing_until) {
            return null;
        }

        return max(0, now()->diffInSeconds($this->sharing_until, false));
    }

    /** Label sisa waktu ala WhatsApp, cth. "sisa 7 jam 12 menit". */
    public function remainingLabel(): ?string
    {
        $seconds = $this->remainingSeconds();
        if ($seconds === null) {
            return null;
        }
        if ($seconds >= 86400) {
            $days = intdiv($seconds, 86400);
            $hours = intdiv($seconds % 86400, 3600);

            return 'sisa '.$days.' hari'.($hours ? ' '.$hours.' jam' : '');
        }
        if ($seconds >= 3600) {
            $hours = intdiv($seconds, 3600);
            $minutes = intdiv($seconds % 3600, 60);

            return 'sisa '.$hours.' jam'.($minutes ? ' '.$minutes.' menit' : '');
        }
        if ($seconds >= 60) {
            return 'sisa '.intdiv($seconds, 60).' menit';
        }

        return 'sisa '.$seconds.' detik';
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
