<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(): View
    {
        return view('audit-log.index', [
            'logs' => AuditLog::with('user')->latest('id')->paginate(50),
        ]);
    }
}
