<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Audit log sederhana admin: pembayaran, refund, reschedule,
 * perubahan pengaturan invoice/rekening, backup, ganti password.
 * Ringkasan tidak boleh berisi password/token/nomor rekening penuh.
 *
 * record(..., strict: true) dipakai di dalam transaksi mutasi
 * keuangan/stok: kegagalan mencatat audit menggagalkan mutasinya
 * juga (atomik), bukan meninggalkan perubahan tanpa catatan.
 */
class AuditLog extends Model
{
    protected $fillable = [
        'user_id', 'user_name', 'action', 'subject_type', 'subject_id',
        'summary', 'details', 'ip_address',
    ];

    protected $casts = ['details' => 'array'];

    public const UPDATED_AT = null;

    private static ?bool $hasDetailsColumn = null;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Retensi audit log: catatan lebih tua dari ini dipruning terjadwal. */
    public const RETENTION_DAYS = 365;

    public static function record(
        string $action,
        string $summary,
        ?Model $subject = null,
        ?User $actor = null,
        ?string $actorName = null,
        ?array $details = null,
        bool $strict = false,
    ): void {
        try {
            if (! Schema::hasTable('audit_logs')) {
                if ($strict) {
                    throw new \RuntimeException('Tabel audit_logs belum tersedia.');
                }

                return; // instalasi lama belum migrasi: jangan pecahkan aksi utama
            }
            $user = $actor ?? auth()->user();
            $attributes = [
                'user_id' => $user?->id,
                'user_name' => $actorName ?? $user?->name,
                'action' => $action,
                'subject_type' => $subject ? class_basename($subject) : null,
                'subject_id' => $subject?->getKey(),
                'summary' => mb_substr($summary, 0, 500),
                'ip_address' => request()?->ip(),
            ];
            self::$hasDetailsColumn ??= Schema::hasColumn('audit_logs', 'details');
            if (self::$hasDetailsColumn) {
                $attributes['details'] = $details;
            }
            static::create($attributes);
        } catch (\Throwable $e) {
            if ($strict) {
                throw $e;
            }
            Log::warning('Audit log gagal dicatat: '.$e->getMessage(), ['action' => $action]);
        }
    }

    /** Hapus audit log lebih tua dari retensi. Mengembalikan jumlah terhapus. */
    public static function prune(int $days = self::RETENTION_DAYS): int
    {
        if (! Schema::hasTable('audit_logs')) {
            return 0;
        }

        return static::where('created_at', '<', now()->subDays($days))->delete();
    }
}
