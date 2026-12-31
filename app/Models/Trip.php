<?php

namespace App\Models;

use App\Support\ManifestRules;
use App\Support\SecureImageUpload;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class Trip extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name', 'destination', 'departure_date', 'price_per_person',
        'seat_quota', 'meeting_points', 'notes', 'photo_path',
    ];

    protected $casts = ['departure_date' => 'date'];

    public function photoUrl(): ?string
    {
        // File bisa hilang dari disk (deploy/backup parsial) padahal
        // photo_path masih tercatat — jangan kasih URL gambar rusak.
        if (! $this->photo_path || str_contains($this->photo_path, '..')) {
            return null;
        }

        return is_file(public_path($this->photo_path)) ? asset($this->photo_path) : null;
    }

    /**
     * Simpan foto event/trip ke public/images/trips/. Ekstensi akhir
     * dari MIME server (isi file), bukan nama file klien; nama acak.
     * File lama tetap tampil karena photo_path lama tidak diubah.
     */
    public static function storePhoto(UploadedFile $file): string
    {
        return 'images/trips/'.SecureImageUpload::store($file, public_path('images/trips'), 'photo');
    }

    public function deletePhotoFile(?string $path = null): void
    {
        $path ??= $this->photo_path;
        // Subfolder dipertahankan: basename saja bisa menghapus
        // file se-nama lain di folder atas dan meninggalkan file
        // yang sebenarnya dirujuk.
        if ($path && str_starts_with($path, 'images/trips/')
            && ! str_contains($path, '..') && ! str_contains($path, '\\')) {
            $full = public_path($path);
            if (is_file($full)) {
                @unlink($full);
            }
        }
    }

    public function participants(): HasMany
    {
        return $this->hasMany(Participant::class);
    }

    /** Tour leader yang ditugaskan ke trip ini. */
    public function tourLeaders(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'trip_tour_leaders')
            ->withPivot('assigned_by')->withTimestamps();
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(TripExpense::class)->latest('expense_date')->latest('id');
    }

    public function sosAlerts(): HasMany
    {
        return $this->hasMany(SosAlert::class)->latest();
    }

    public function expensesTotal(): int
    {
        return (int) $this->expenses()->sum('amount');
    }

    public function seatMap(): HasOne
    {
        return $this->hasOne(SeatMap::class);
    }

    public function seatsTaken(): int
    {
        if (array_key_exists('seats_taken', $this->attributes) && $this->attributes['seats_taken'] !== null) {
            return (int) $this->attributes['seats_taken'];
        }
        if ($this->relationLoaded('participants')) {
            return (int) $this->participants->where('booking_status', '!=', 'refund')->sum('pax');
        }

        return ManifestRules::seatsTaken($this->id);
    }

    public function seatsLeft(): int
    {
        // Kuota 0 = belum diatur: sisa tidak negatif menyesatkan.
        return max(0, (int) $this->seat_quota - $this->seatsTaken());
    }

    /** Uang masuk bersih: semua pembayaran peserta trip ini dikurangi refund. */
    public function moneyIn(): int
    {
        if (array_key_exists('money_in', $this->attributes) && $this->attributes['money_in'] !== null) {
            return (int) $this->attributes['money_in'];
        }
        if ($this->relationLoaded('participants')) {
            return (int) $this->participants->sum(fn (Participant $p) => $p->netPaid());
        }
        $paid = (int) DB::table('payments')
            ->join('participants', 'participants.id', '=', 'payments.participant_id')
            ->where('participants.trip_id', $this->id)
            ->whereNull('participants.deleted_at')
            ->sum('payments.amount');
        $refunded = (int) $this->participants()->sum('refund_amount');

        return $paid - $refunded;
    }

    public function moneyOutstanding(): int
    {
        if (array_key_exists('money_outstanding', $this->attributes) && $this->attributes['money_outstanding'] !== null) {
            return (int) $this->attributes['money_outstanding'];
        }
        if ($this->relationLoaded('participants')) {
            return (int) $this->participants->sum(fn (Participant $p) => $p->balance());
        }

        return (int) $this->participants()
            ->where(fn ($q) => $q->whereNull('booking_status')->orWhere('booking_status', '!=', 'refund'))
            ->withSum('payments', 'amount')
            ->get()
            ->sum(fn (Participant $p) => $p->balance());
    }

    public function totalBill(): int
    {
        if (array_key_exists('total_bill', $this->attributes) && $this->attributes['total_bill'] !== null) {
            return (int) $this->attributes['total_bill'];
        }
        $participants = $this->relationLoaded('participants')
            ? $this->participants
            : $this->participants()->get();

        return (int) $participants->where('booking_status', '!=', 'refund')
            ->sum(fn (Participant $p) => $p->setRelation('trip', $this)->totalDue());
    }
}
