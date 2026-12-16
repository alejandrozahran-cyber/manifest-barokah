<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\DatabaseBackup;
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
        $path = DatabaseBackup::create();

        return response()->json([
            'data' => [
                'name' => basename($path),
                'size' => is_file($path) ? filesize($path) : 0,
                'created_at' => now()->toIso8601String(),
            ],
            'message' => 'Backup database dibuat: '.basename($path),
        ], 201);
    }
}
