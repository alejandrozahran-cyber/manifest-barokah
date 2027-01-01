<?php

namespace App\Models;

use App\Support\DocumentNumbers;
use App\Support\LikePattern;
use App\Support\Rupiah;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Notifikasi admin di dalam aplikasi (lonceng + halaman notifikasi),
 * per-admin: tiap admin punya kotak & status baca sendiri
 * (baris lama tanpa user_id dianggap milik bersama/legacy).
 * Jenis: peserta_baru, pembayaran, reminder_h5.
 *
 * Reminder H-5 dibuat terjadwal (scheduler harian, perintah
 * reminders:sync) dan dibersihkan begitu peserta lunas/refund/
 * dihapus/reschedule. Batas jujur: push ke HP saat aplikasi tertutup
 * butuh server online + FCM/APNs, belum termasuk di sini.
 */
class AdminNotification extends Model
{
    protected $fillable = [
        'user_id', 'type', 'title', 'body', 'url', 'trip_id', 'participant_id', 'dedupe_key', 'read_at',
    ];

    protected $casts = ['read_at' => 'datetime'];

    public const TYPES = ['peserta_baru', 'pembayaran', 'reminder_h5', 'sos', 'sharelock_started', 'backup_attention'];

    /** Matikan sementara saat import massal (cukup audit log import). */
    public static bool $suppress = false;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function trip(): BelongsTo
    {
        // Trip terhapus tetap terbaca supaya notifikasi bisa
        // ditandai "trip dihapus", bukan link 404 polos.
        return $this->belongsTo(Trip::class)->withTrashed();
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class)->withTrashed();
    }

    public function tripIsDeleted(): bool
    {
        if (! $this->trip_id) {
            return false;
        }
        $this->loadMissing('trip');

        return $this->trip === null || $this->trip->trashed();
    }

    public function participantIsDeleted(): bool
    {
        if (! $this->participant_id) {
            return false;
        }
        $this->loadMissing('participant');

        return $this->participant === null || $this->participant->trashed();
    }

    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('read_at');
    }

    /**
     * Hanya notifikasi milik admin operasional ini (+ baris legacy
     * tanpa pemilik). Akun marketing / role tidak valid tidak
     * pernah melihat notifikasi operasional, termasuk baris legacy
     * user_id null, walau kelak ada route yang lupa middleware role.
     */
    public function scopeForUser(Builder $query, ?int $userId): Builder
    {
        if (! Schema::hasColumn('admin_notifications', 'user_id')) {
            return $query;
        }
        if ($userId !== null && Schema::hasColumn('users', 'role')) {
            $penerima = User::query()->find($userId);
            if ($penerima !== null && ! $penerima->canMonitor()) {
                return $query->whereRaw('1 = 0');
            }
            // Marketing (Zahran) ikut memantau lapangan, tapi
            // hanya notifikasi SOS/Sharelock miliknya sendiri; notifikasi
            // operasional (peserta/pembayaran/reminder, termasuk
            // baris legacy tanpa pemilik) tetap tertutup.
            if ($penerima !== null && $penerima->isMarketing()) {
                return $query->where('user_id', $userId)
                    ->whereIn('type', ['sos', 'sharelock_started']);
            }
        }

        return $query->where(fn ($q) => $q->where('user_id', $userId)->orWhereNull('user_id'));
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

    public static function unreadCount(?int $userId = null): int
    {
        if (! static::ready()) {
            return 0;
        }
        $userId ??= auth()->id();

        return static::unread()->forUser($userId)->count();
    }

    /**
     * Buat satu notifikasi untuk tiap admin OPERASIONAL saja:
     * peserta baru/pembayaran/reminder H-5 adalah data operasional,
     * akun marketing (dan role tidak valid) tidak boleh menerima
     * salinannya. Instalasi lama tanpa kolom role: semua user
     * dianggap operasional seperti perilaku sebelum ada role.
     * Tanpa penerima operasional, tidak dibuat baris legacy
     * user_id null yang kelak bisa terbaca akun lain.
     */
    private static function fanOut(array $attributes, array $roles = ['operasional', 'owner'], ?int $excludeUserId = null): void
    {
        if (! static::ready() || static::$suppress) {
            return;
        }
        $hasUserColumn = Schema::hasColumn('admin_notifications', 'user_id');
        if (! $hasUserColumn) {
            static::create($attributes);

            return;
        }
        $userIds = User::query()
            ->when(Schema::hasColumn('users', 'role'),
                fn ($q) => $q->whereRaw(
                    'LOWER(TRIM(role)) in ('.implode(',', array_fill(0, count($roles), '?')).')',
                    $roles))
            ->when($excludeUserId !== null,
                fn ($q) => $q->where('id', '!=', $excludeUserId))
            ->pluck('id')->all();
        if ($userIds === []) {
            return;
        }
        foreach ($userIds as $userId) {
            $row = $attributes;
            $row['user_id'] = $userId;
            if (! empty($row['dedupe_key'])) {
                $row['dedupe_key'] = $row['dedupe_key'].':u'.$userId;
            }
            if (! empty($row['dedupe_key'])) {
                try {
                    static::firstOrCreate(['dedupe_key' => $row['dedupe_key']], $row);
                } catch (QueryException $e) {
                    // Balapan sync reminder bersamaan: unique
                    // dedupe_key yang menang, bukan 500.
                    if (! DocumentNumbers::isUniqueViolation($e, 'dedupe_key')
                        && ! str_contains($e->getMessage(), 'dedupe_key')) {
                        throw $e;
                    }
                }
            } else {
                static::create($row);
            }
        }
    }

    public static function backupNeedsAttention(): void
    {
        static::fanOut([
            'type' => 'backup_attention',
            'title' => 'Cadangan data perlu diperiksa',
            'body' => 'Cadangan harian lengkap belum terverifikasi. Hubungi pengelola aplikasi, jangan hapus bukti atau referensi data.',
            'url' => route('notifications.index', [], false),
            'dedupe_key' => 'backup:attention:'.now()->format('Ymd'),
        ], ['operasional', 'owner']);
    }

    public static function participantCreated(Participant $participant): void
    {
        if (! static::ready() || static::$suppress) {
            return;
        }
        $participant->loadMissing('trip');
        if (! $participant->trip || $participant->trip->trashed()) {
            return;
        }
        static::fanOut([
            'type' => 'peserta_baru',
            'title' => 'Peserta baru: '.$participant->name,
            'body' => $participant->pax.' orang • '.$participant->trip->name
                .' ('.$participant->trip->departure_date->translatedFormat('d F Y').')'
                .' • Sumber: '.($participant->lead_source ?: 'Lainnya'),
            'url' => route('trips.show', $participant->trip_id),
            'trip_id' => $participant->trip_id,
            'participant_id' => $participant->id,
            'dedupe_key' => 'peserta_baru:'.$participant->id,
        ]);
    }

    /** SOS: masuk kotak Pak Rizal (owner), Teh Syifa (Admin), Zahran. */
    public static function sosCreated(SosAlert $sos): void
    {
        if (! static::ready() || static::$suppress) {
            return;
        }
        $sos->loadMissing('user', 'trip');
        static::fanOut([
            'type' => 'sos',
            'title' => 'SOS: '.($sos->user->name ?? 'Tour Leader'),
            'body' => trim(($sos->trip->name ?? 'Tanpa trip')
                .($sos->message ? ' • '.$sos->message : '')),
            'url' => route('pantau.index'),
            'trip_id' => $sos->trip_id,
            'participant_id' => null,
            // Per kejadian: SOS yang diaktifkan lagi sesudah
            // ditangani harus menotifikasi ulang, bukan kena
            // dedupe kejadian pertama.
            'dedupe_key' => 'sos:'.$sos->id.':'.now()->format('YmdHisu'),
            // SOS sampai ke tiga pemantau: Pak Rizal (owner),
            // Teh Syifa (Admin), Zahran (marketing). Tour
            // leader lain melihat banner darurat via polling
            // status sharelock/API SOS aktif.
        ], ['operasional', 'owner', 'marketing']);
    }

    /**
     * Mulai berbagi lokasi langsung: sekali per sesi mulai
     * (dedupe per user + waktu mulai sesi), untuk pemantau
     * selain pengirim. Bukan alarm; SOS tetap terpisah.
     */
    public static function sharelockStarted(TourLeaderLocation $location): void
    {
        if (! static::ready() || static::$suppress) {
            return;
        }
        $location->loadMissing('user', 'trip', 'report');
        $tripLabel = $location->report?->trip_name
            ?? $location->trip?->name;
        static::fanOut([
            'type' => 'sharelock_started',
            'title' => ($location->user->name ?? 'Tim Barokah')
                .' mulai berbagi lokasi langsung',
            'body' => trim(($tripLabel ?: 'Sharelock Lapangan')
                .($location->remainingLabel()
                    ? ' • '.$location->remainingLabel() : '')),
            'url' => route('sharelock.index'),
            'trip_id' => $location->trip_id,
            'participant_id' => null,
            'dedupe_key' => 'sharelock_started:'.$location->user_id.':'
                .($location->sharing_started_at?->format('YmdHis')
                    ?? now()->format('YmdHis')),
        ], ['operasional', 'owner', 'marketing'], $location->user_id);
    }

    public static function paymentCreated(Payment $payment): void
    {
        if (! static::ready() || static::$suppress) {
            return;
        }
        $payment->loadMissing('participant.trip', 'participant.payments');
        $participant = $payment->participant;
        if (! $participant || ! $participant->trip || $participant->trip->trashed()) {
            return;
        }
        static::fanOut([
            'type' => 'pembayaran',
            'title' => 'Pembayaran masuk: '.$participant->name,
            'body' => Rupiah::format($payment->amount).' • '.$participant->trip->name
                .' • Status: '.$participant->status()
                .($participant->balance() > 0 ? ' • Sisa '.Rupiah::format($participant->balance()) : ''),
            'url' => route('trips.show', $participant->trip_id),
            'trip_id' => $participant->trip_id,
            'participant_id' => $participant->id,
            'dedupe_key' => 'pembayaran:'.$payment->id,
        ]);
        // Sudah lunas: reminder H-5 peserta ini tidak relevan lagi.
        if ($participant->balance() <= 0) {
            static::clearRemindersForParticipant($participant->id);
        } else {
            // Bayar sebagian: sisa di reminder aktif ikut diperbarui,
            // jangan menampilkan sisa lama sampai sync berikutnya.
            static::refreshReminderForParticipant($participant);
        }
    }

    /**
     * Perbarui judul/isi reminder H-5 aktif peserta ini (semua
     * salinan per-admin) dengan sisa & hitungan hari terbaru.
     * Hanya memperbarui yang sudah ada; membuat reminder baru
     * tetap tugas syncReminders(). Status baca tidak direset.
     */
    public static function refreshReminderForParticipant(Participant $participant): void
    {
        if (! static::ready()) {
            return;
        }
        $participant->loadMissing('trip');
        // Paksa muat ulang: relasi payments bisa basi bila dimuat
        // sebelum pembayaran terbaru dibuat di request yang sama.
        $participant->load('payments');
        $trip = $participant->trip;
        if (! $trip || $trip->trashed() || $participant->isRefunded()
            || $participant->balance() <= 0) {
            static::clearRemindersForParticipant($participant->id);

            return;
        }
        $days = (int) (($trip->departure_date->copy()->startOfDay()->timestamp
            - now()->startOfDay()->timestamp) / 86400);
        if ($days < 0 || $days > 5) {
            static::clearRemindersForParticipant($participant->id);

            return;
        }
        static::where('type', 'reminder_h5')
            ->where('participant_id', $participant->id)
            ->update([
                'title' => 'Belum lunas H-'.$days.': '.$participant->name,
                'body' => $trip->name.' berangkat '.$trip->departure_date->translatedFormat('d F Y')
                    .' • Sisa '.Rupiah::format($participant->balance()),
                'trip_id' => $trip->id,
            ]);
    }

    /** Hapus reminder H-5 peserta (lunas/refund/hapus/reschedule). */
    public static function clearRemindersForParticipant(int $participantId): void
    {
        if (static::ready()) {
            static::where('type', 'reminder_h5')
                ->where('participant_id', $participantId)
                ->delete();
        }
    }

    public static function clearRemindersForTrip(int $tripId): void
    {
        if (static::ready()) {
            static::where('type', 'reminder_h5')->where('trip_id', $tripId)->delete();
        }
    }

    /**
     * Buat notifikasi reminder H-5 per-admin untuk peserta belum lunas
     * yang berangkat 5 hari ke depan — satu reminder AKTIF per
     * peserta per admin: reminder tanggal sebelumnya dihapus dan
     * reminder hari ini diperbarui isinya (sisa/H- terbaru), bukan
     * menumpuk basi tiap hari. Reminder basi lain dibersihkan
     * (peserta lunas/refund/terhapus, trip lewat/terhapus/bergeser
     * ke luar jendela H-5). Dipanggil terjadwal harian (reminders:sync)
     * dan sebagai jaring pengaman saat badge/halaman dibuka
     * (di-throttle cache 15 menit).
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

        // Bersihkan reminder yang sudah tidak berlaku.
        static::where('type', 'reminder_h5')
            ->where(function ($q) use ($today) {
                $q->whereNotExists(fn ($sub) => $sub->selectRaw('1')
                    ->from('participants')
                    ->whereColumn('participants.id', 'admin_notifications.participant_id')
                    ->whereNull('participants.deleted_at')
                    ->where(fn ($w) => $w->whereNull('participants.booking_status')
                        ->orWhere('participants.booking_status', '!=', 'refund')))
                    ->orWhereNotExists(fn ($sub) => $sub->selectRaw('1')
                        ->from('trips')
                        ->whereColumn('trips.id', 'admin_notifications.trip_id')
                        ->whereNull('trips.deleted_at')
                        ->whereDate('trips.departure_date', '>=', $today))
                    // Trip bergeser ke luar jendela H-5 (reschedule
                    // tanggal): reminder belum waktunya, hapus.
                    ->orWhereExists(fn ($sub) => $sub->selectRaw('1')
                        ->from('trips')
                        ->whereColumn('trips.id', 'admin_notifications.trip_id')
                        ->whereDate('trips.departure_date', '>', $today->copy()->addDays(5)));
            })
            ->delete();

        $trips = Trip::with('participants.payments', 'participants.trip')
            ->whereDate('departure_date', '>=', $today)
            ->whereDate('departure_date', '<=', $today->copy()->addDays(5))
            ->orderBy('departure_date')->get();

        $created = 0;
        foreach ($trips as $trip) {
            $days = (int) $today->diffInDays($trip->departure_date->startOfDay());
            foreach ($trip->participants as $participant) {
                if ($participant->isRefunded() || $participant->balance() <= 0) {
                    static::clearRemindersForParticipant($participant->id);

                    continue;
                }
                $dedupePrefix = LikePattern::escape(
                    'reminder_h5:'.$participant->id.':'.$today->toDateString()).'%';
                // Satu reminder aktif per peserta: hapus reminder
                // tanggal sebelumnya (dan baris legacy tanpa
                // dedupe_key) sebelum membuat/memperbarui hari ini.
                static::where('type', 'reminder_h5')
                    ->where('participant_id', $participant->id)
                    ->where(fn ($q) => $q->whereNull('dedupe_key')
                        ->orWhereRaw('dedupe_key not like ? escape ?', [$dedupePrefix, '\\']))
                    ->delete();
                $title = 'Belum lunas H-'.$days.': '.$participant->name;
                $body = $trip->name.' berangkat '.$trip->departure_date->translatedFormat('d F Y')
                    .' • Sisa '.Rupiah::format($participant->balance());
                $before = LikePattern::whereLike(
                    static::query(), 'dedupe_key', $dedupePrefix)->count();
                static::fanOut([
                    'type' => 'reminder_h5',
                    'title' => $title,
                    'body' => $body,
                    'url' => route('reminders.index'),
                    'trip_id' => $trip->id,
                    'participant_id' => $participant->id,
                    'dedupe_key' => 'reminder_h5:'.$participant->id.':'.$today->toDateString(),
                ]);
                // Reminder hari ini yang sudah ada (mis. sisa berubah
                // karena pembayaran parsial) diperbarui isinya.
                LikePattern::whereLike(static::query(), 'dedupe_key', $dedupePrefix)
                    ->where('type', 'reminder_h5')
                    ->where('participant_id', $participant->id)
                    ->update(['title' => $title, 'body' => $body, 'trip_id' => $trip->id]);
                $after = LikePattern::whereLike(
                    static::query(), 'dedupe_key', $dedupePrefix)->count();
                $created += max(0, $after - $before);
            }
        }

        return $created;
    }

    /** Pruning notifikasi lama yang sudah dibaca (>90 hari). */
    public static function prune(int $days = 90): int
    {
        if (! static::ready()) {
            return 0;
        }

        return static::whereNotNull('read_at')
            ->where('read_at', '<', now()->subDays($days))
            ->delete();
    }
}
