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
 */
class AuditLog extends Model
{
    protected $fillable = [
        'user_id', 'user_name', 'action', 'subject_type', 'subject_id', 'summary', 'ip_address',
    ];

    public const UPDATED_AT = null;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function record(string $action, string $summary, ?Model $subject = null): void
    {
        try {
            if (! Schema::hasTable('audit_logs')) {
                return; // instalasi lama belum migrasi: jangan pecahkan aksi utama
            }
            $user = auth()->user();
            static::create([
                'user_id' => $user?->id,
                'user_name' => $user?->name,
                'action' => $action,
                'subject_type' => $subject ? class_basename($subject) : null,
                'subject_id' => $subject?->getKey(),
                'summary' => mb_substr($summary, 0, 500),
                'ip_address' => request()?->ip(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Audit log gagal dicatat: '.$e->getMessage(), ['action' => $action]);
        }
    }
}
