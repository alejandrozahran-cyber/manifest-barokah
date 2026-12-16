<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Support\DatabaseBackup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BackupController extends Controller
{
    public function index(): View
    {
        return view('backups.index', ['backups' => DatabaseBackup::list()]);
    }

    public function store(): RedirectResponse
    {
        try {
            $path = DatabaseBackup::create();
        } catch (\Throwable $e) {
            Log::error('Backup manual gagal: '.$e->getMessage());

            return back()->withErrors(['backup' => 'Backup GAGAL dibuat: '.$e->getMessage()]);
        }
        AuditLog::record('backup.created', 'Backup database dibuat: '.basename($path));

        return back()->with('success', 'Backup database dibuat: '.basename($path).' (checksum SHA-256 tersimpan di file pendamping).');
    }

    public function download(string $name): BinaryFileResponse|RedirectResponse
    {
        $name = basename($name);
        $path = DatabaseBackup::directory().'/'.$name;
        abort_unless(is_file($path), 404);

        if (DatabaseBackup::verify($path) === false) {
            Log::error('Checksum backup tidak cocok saat download: '.$name);

            return back()->withErrors(['backup' => 'Checksum backup '.$name.' TIDAK cocok — file mungkin rusak/diubah. Buat backup baru.']);
        }
        AuditLog::record('backup.downloaded', 'Backup database diunduh: '.$name);

        return response()->download($path);
    }
}
