<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\UploadedFile;
use App\Support\SecureImageUpload;

/**
 * Item biaya tour leader: biaya keluar apa saja, per
 * kategori, dengan bukti foto struk (opsional tapi
 * dianjurkan). Nominal integer rupiah. Item baru menempel
 * ke laporan mandiri (report_id); item lama menempel ke
 * trip penugasan (trip_id, report_id null) dan tetap
 * terbaca sebagai data lama.
 */
class TripExpense extends Model
{
    public const CATEGORIES = [
        'Transport / Bus', 'BBM', 'Tol & Parkir', 'Hotel / Penginapan',
        'Tiket Wisata', 'Makan & Minum', 'Crew', 'Dokumentasi',
        'Kesehatan / P3K', 'Lainnya',
    ];

    protected $fillable = [
        'trip_id', 'report_id', 'user_id', 'category', 'description',
        'amount', 'expense_date', 'receipt_path',
    ];

    protected $casts = ['expense_date' => 'date', 'amount' => 'integer'];

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class)->withTrashed();
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(TourLeaderReport::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Foto struk disimpan aman (EXIF/GPS dibersihkan, nama acak). */
    public static function storeReceipt(UploadedFile $file): string
    {
        return 'images/struk-biaya/'.SecureImageUpload::store(
            $file, public_path('images/struk-biaya'), 'receipt');
    }

    public function receiptUrl(): ?string
    {
        if (! $this->receipt_path || str_contains($this->receipt_path, '..')) {
            return null;
        }

        return is_file(public_path($this->receipt_path))
            ? asset($this->receipt_path) : null;
    }

    public function deleteReceiptFile(): void
    {
        if ($this->receipt_path
            && str_starts_with($this->receipt_path, 'images/struk-biaya/')
            && ! str_contains($this->receipt_path, '..')) {
            $full = public_path($this->receipt_path);
            if (is_file($full)) {
                @unlink($full);
            }
        }
    }

    /**
     * Total biaya per kategori untuk satu trip (hanya kategori
     * yang ada isinya), urut terbesar.
     *
     * @return array<string, int>
     */
    public static function totalsByCategory(int $tripId): array
    {
        return static::query()
            ->where('trip_id', $tripId)
            ->whereNull('report_id')
            ->selectRaw('category, SUM(amount) as total')
            ->groupBy('category')
            ->orderByDesc('total')
            ->pluck('total', 'category')
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    /**
     * Total biaya per kategori untuk satu laporan mandiri.
     *
     * @return array<string, int>
     */
    public static function totalsByCategoryForReport(int $reportId): array
    {
        return static::query()
            ->where('report_id', $reportId)
            ->selectRaw('category, SUM(amount) as total')
            ->groupBy('category')
            ->orderByDesc('total')
            ->pluck('total', 'category')
            ->map(fn ($v) => (int) $v)
            ->all();
    }
}
