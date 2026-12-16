<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\DatabaseBackup;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\JsonResponse;

class BackupController extends Controller
{
    /**
     * POST /api/backup
     * Membuat backup database di server (sama seperti tombol Backup di
     * web). File-nya tetap di server; respons hanya berisi metadata.
     */
    public function store(): JsonResponse
    {
        try {
            $path = DatabaseBackup::create();
        } catch (\Throwable $e) {
            Log::error('Backup API gagal: '.$e->getMessage());

            return response()->json(['message' => 'Backup GAGAL dibuat: '.$e->getMessage()], 500);
        }
        AuditLog::record('backup.created', 'Backup database dibuat lewat API: '.basename($path));

        return response()->json([
            'data' => [
                'name' => basename($path),
                'size' => is_file($path) ? filesize($path) : 0,
                'sha256' => is_file($path) ? hash_file('sha256', $path) : null,
                'created_at' => now()->toIso8601String(),
            ],
            'message' => 'Backup database dibuat: '.basename($path),
        ], 201);
    }
}
