<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Catatan pengeluaran trip tour leader: kepala laporan
 * hanya tanggal + nama trip (bebas ketik, tanpa penugasan
 * admin, tanpa narasi kegiatan), lalu baris pengeluaran
 * (TripExpense: kategori, nominal, keterangan, foto bukti opsional). Total selalu dihitung server dari barisnya.
 */
class TourLeaderReport extends Model
{
    protected $fillable = [
        'user_id', 'trip_id', 'report_date', 'trip_name',
    ];

    protected $casts = ['report_date' => 'date'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Trip existing yang dipilih dari saran, bila ada. */
    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class)->withTrashed();
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(TripExpense::class, 'report_id')
            ->orderBy('expense_date')->orderBy('id');
    }

    /** Total laporan, dihitung server dari item biaya. */
    public function total(): int
    {
        return (int) $this->expenses()->sum('amount');
    }

    /**
     * Total per kategori (hanya yang ada isinya), urut terbesar.
     *
     * @return array<string, int>
     */
    public function totalsByCategory(): array
    {
        return TripExpense::totalsByCategoryForReport($this->id);
    }
}
