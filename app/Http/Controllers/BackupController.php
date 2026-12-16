<?php
namespace App\Http\Controllers;
use App\Support\DatabaseBackup;
use Illuminate\View\View;
class BackupController extends Controller {
    public function index(): View { return view('backups.index',['backups'=>DatabaseBackup::list()]); }
    public function store() { $path=DatabaseBackup::create(); return back()->with('success','Backup database dibuat: '.basename($path)); }
    public function download(string $name) {
        $name=basename($name); $path=DatabaseBackup::directory().'/'.$name;
        abort_unless(is_file($path),404);
        return response()->download($path);
    }
}
