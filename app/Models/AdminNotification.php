<?php

namespace App\Models;

use App\Support\Rupiah;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Notifikasi admin di dalam aplikasi (lonceng + halaman notifikasi).
 * Jenis: peserta_baru, pembayaran, reminder_h5.
 *
 * Batas jujur: ini notifikasi in-app (+ notifikasi browser saat tab
 * aplikasi terbuka dan izin diberikan). Push ke HP saat aplikasi tertutup
 * butuh server online + FCM/APNs, belum termasuk di sini.
 */
class AdminNotification extends Model
{
    protected $fillable = [
        'type', 'title', 'body', 'url', 'trip_id', 'participant_id', 'dedupe_key', 'read_at',
    ];

    protected $casts = ['read_at' => 'datetime'];

    public const TYPES = ['peserta_baru', 'pembayaran', 'reminder_h5'];

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class);
    }

    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('read_at');
    }

    public function isUnread(): bool
    {
        return $this->read_at === null;
    }

    public function markRead(): void
    {
        if ($this->isUnread()) {
            $this->update(['read_at' => now()]);
        }
    }

    /** Tabelnya mungkin belum termigrasi di instalasi lama; jangan bikin error. */
    public static function ready(): bool
    {
        return Schema::hasTable('admin_notifications');
    }

    public static function unreadCount(): int
    {
        return static::ready() ? static::unread()->count() : 0;
    }

    public static function participantCreated(Participant $participant): void
    {
        if (! static::ready()) {
            return;
        }
        $participant->loadMissing('trip');
        static::create([
            'type' => 'peserta_baru',
            'title' => 'Peserta baru: '.$participant->name,
            'body' => $participant->pax.' orang • '.$participant->trip->name
                .' ('.$participant->trip->departure_date->translatedFormat('d F Y').')'
                .' • Sumber: '.($participant->lead_source ?: 'Lainnya'),
            'url' => route('trips.show', $participant->trip_id),
            'trip_id' => $participant->trip_id,
            'participant_id' => $participant->id,
        ]);
    }

    public static function paymentCreated(Payment $payment): void
    {
        if (! static::ready()) {
            return;
        }
        $payment->loadMissing('participant.trip', 'participant.payments');
        $participant = $payment->participant;
        static::create([
            'type' => 'pembayaran',
            'title' => 'Pembayaran masuk: '.$participant->name,
            'body' => Rupiah::format($payment->amount).' • '.$participant->trip->name
                .' • Status: '.$participant->status()
                .($participant->balance() > 0 ? ' • Sisa '.Rupiah::format($participant->balance()) : ''),
            'url' => route('trips.show', $participant->trip_id),
            'trip_id' => $participant->trip_id,
            'participant_id' => $participant->id,
        ]);
    }

    /**
     * Buat notifikasi reminder H-5 untuk peserta belum lunas yang
     * berangkat 5 hari ke depan. Satu notifikasi per peserta per hari
     * (dedupe_key), jadi hitung mundurnya H-5, H-4, ... H-0.
     * Dipanggil saat halaman/badge notifikasi dibuka.
     */
    /**
     * Di-throttle lewat cache: maksimal sekali per 15 menit, supaya
     * polling badge / buka halaman tidak memindai trip tiap kali.
     * $force untuk pemanggilan eksplisit (mis. tes / perintah manual).
     */
    public static function syncReminders(bool $force = false): int
    {
        if (! static::ready()) {
            return 0;
        }
        if (! $force && ! Cache::add('admin_notifications:sync_reminders', now()->toIso8601String(), now()->addMinutes(15))) {
            return 0;
        }
        $today = now()->startOfDay();
        $trips = Trip::with('participants.payments', 'participants.trip')
            ->whereDate('departure_date', '>=', $today)
            ->whereDate('departure_date', '<=', $today->copy()->addDays(5))
            ->orderBy('departure_date')->get();

        $created = 0;
        foreach ($trips as $trip) {
            $days = (int) $today->diffInDays($trip->departure_date->startOfDay());
            foreach ($trip->participants as $participant) {
                if ($participant->isRefunded() || $participant->balance() <= 0) {
                    continue;
                }
                $notification = static::firstOrCreate(
                    ['dedupe_key' => 'reminder_h5:'.$participant->id.':'.$today->toDateString()],
                    [
                        'type' => 'reminder_h5',
                        'title' => 'Belum lunas H-'.$days.': '.$participant->name,
                        'body' => $trip->name.' berangkat '.$trip->departure_date->translatedFormat('d F Y')
                            .' • Sisa '.Rupiah::format($participant->balance()),
                        'url' => route('reminders.index'),
                        'trip_id' => $trip->id,
                        'participant_id' => $participant->id,
                    ]
                );
                if ($notification->wasRecentlyCreated) {
                    $created++;
                }
            }
        }

        return $created;
    }
}
