<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\DatabaseBackup;
use App\Support\Idempotency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BackupController extends Controller
{
    /**
     * POST /api/backup
     * Membuat backup database di server (sama seperti tombol Backup di
     * web). File-nya tetap di server; respons hanya berisi metadata.
     */
    public function store(Request $request): JsonResponse
    {
        return Idempotency::api($request, 'backup.store',
            function () {
                try {
                    $path = DatabaseBackup::create();
                } catch (\Throwable $e) {
                    Log::error('Backup API gagal: '.$e->getMessage());

                    return response()->json(['message' => 'Cadangan lengkap gagal dibuat. Hubungi pengelola untuk memeriksa media dan penyimpanan cadangan; data tidak dihapus.'], 500);
                }
                AuditLog::record('backup.created', 'Backup database dibuat lewat API: '.basename($path), strict: true);

                return response()->json([
                    'data' => [
                        'name' => basename($path),
                        'size' => is_file($path) ? filesize($path) : 0,
                        'sha256' => is_file($path) ? hash_file('sha256', $path) : null,
                        'created_at' => now()->toIso8601String(),
                    ],
                    'message' => 'Backup database dibuat: '.basename($path),
                ], 201);
            });
    }

    /**
     * GET /api/backups
     * Daftar backup di server (terbaru dulu), sama dengan halaman
     * Backup web + modified_at ISO dan download_url untuk APK.
     */
    public function index(): JsonResponse
    {
        $backups = collect(DatabaseBackup::list())->map(function (array $backup) {
            $path = DatabaseBackup::directory().'/'.$backup['name'];

            return $backup + [
                'modified_at' => is_file($path)
                    ? date(DATE_ATOM, filemtime($path))
                    : null,
                'download_url' => url('/api/backups/'.rawurlencode($backup['name']).'/download'),
            ];
        })->values();

        return response()->json([
            'data' => $backups,
            'message' => $backups->isEmpty()
                ? 'Belum ada backup di server.'
                : $backups->count().' backup tersimpan di server.',
        ]);
    }

    /**
     * GET /api/backups/{name}/download
     * Unduh file backup (auth token sama). Checksum diverifikasi dulu
     * seperti web: tidak cocok -> 422, file tidak dikirim. File
     * pendamping (.sha256/.meta.json) tidak bisa diunduh lewat API.
     * File backup terenkripsi AES-256-GCM (APP_KEY).
     */
    public function download(string $name): BinaryFileResponse|JsonResponse
    {
        $name = basename($name);
        $path = DatabaseBackup::directory().'/'.$name;
        if (str_ends_with($name, '.sha256') || str_ends_with($name, '.meta.json')
            || ! is_file($path)) {
            return response()->json(['message' => 'Backup tidak ditemukan.'], 404);
        }

        if (DatabaseBackup::verify($path) === false) {
            Log::error('Checksum backup tidak cocok saat download API: '.$name);

            return response()->json([
                'message' => 'Checksum backup '.$name.' TIDAK cocok — file mungkin rusak/diubah. Buat backup baru.',
            ], 422);
        }
        AuditLog::record('backup.downloaded', 'Backup database diunduh lewat API: '.$name);

        return response()->download($path);
    }
}
