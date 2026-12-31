<?php

namespace App\Models;

use App\Support\SecureImageUpload;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\UploadedFile;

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

    /**
     * Simpan di luar public docroot. Prefix pada database tetap dipakai
     * sebagai identitas logis supaya laporan/backup lama dapat dimigrasikan.
     */
    public static function storeReceipt(UploadedFile $file): string
    {
        return 'images/struk-biaya/'.SecureImageUpload::store(
            $file, storage_path('app/private/receipts'), 'receipt');
    }

    public static function receiptFilename(?string $logicalPath): ?string
    {
        if (! is_string($logicalPath)
            || str_contains($logicalPath, '..')
            || ! preg_match('~\Aimages/struk-biaya/([a-zA-Z0-9][a-zA-Z0-9._-]{0,150}\.(?:jpg|jpeg|png|webp))\z~D', $logicalPath, $matches)) {
            return null;
        }

        return $matches[1];
    }

    /**
     * Baca file privat terlebih dahulu. Fallback lama hanya untuk
     * pembacaan terotorisasi sambil operator memindahkan file fisiknya.
     */
    public static function receiptFileFor(?string $logicalPath): ?string
    {
        $filename = self::receiptFilename($logicalPath);
        if ($filename === null) {
            return null;
        }
        foreach ([storage_path('app/private/receipts'), public_path('images/struk-biaya')] as $directory) {
            $path = $directory.DIRECTORY_SEPARATOR.$filename;
            $base = realpath($directory);
            $real = realpath($path);
            if ($base !== false && $real !== false && ! is_link($path)
                && str_starts_with($real, $base.DIRECTORY_SEPARATOR)
                && is_file($real)) {
                return $real;
            }
        }

        return null;
    }

    public function receiptUrl(): ?string
    {
        return $this->exists && self::receiptFileFor($this->receipt_path) !== null
            ? route('expenses.receipt', $this) : null;
    }

    public function receiptApiUrl(): ?string
    {
        return $this->exists && self::receiptFileFor($this->receipt_path) !== null
            ? route('api.expenses.receipt', $this) : null;
    }

    public function deleteReceiptFile(): void
    {
        $filename = self::receiptFilename($this->receipt_path);
        if ($filename === null) {
            return;
        }
        foreach ([storage_path('app/private/receipts'), public_path('images/struk-biaya')] as $directory) {
            $path = $directory.DIRECTORY_SEPARATOR.$filename;
            $base = realpath($directory);
            $real = realpath($path);
            if ($base !== false && $real !== false && ! is_link($path)
                && str_starts_with($real, $base.DIRECTORY_SEPARATOR)
                && is_file($real)) {
                @unlink($real);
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
