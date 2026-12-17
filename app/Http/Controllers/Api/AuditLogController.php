<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/audit-log — catatan audit admin, setara halaman Audit Log web
 * (terbaru dulu, 50 per halaman). Query opsional: ?page=, ?per_page=
 * (1-100), ?action= untuk menyaring satu jenis aksi.
 */
class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'action' => ['nullable', 'string', 'max:60'],
        ]);

        $logs = AuditLog::with('user')
            ->when($data['action'] ?? null, fn ($q, $action) => $q->where('action', $action))
            ->latest('id')
            ->paginate($data['per_page'] ?? 50);

        return response()->json([
            'data' => $logs->getCollection()->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'user_id' => $log->user_id,
                'user_name' => $log->user_name ?? $log->user?->name,
                'action' => $log->action,
                'subject_type' => $log->subject_type,
                'subject_id' => $log->subject_id,
                'summary' => $log->summary,
                'details' => $log->details,
                'ip_address' => $log->ip_address,
                'created_at' => $log->created_at?->toIso8601String(),
            ])->values()->all(),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'per_page' => $logs->perPage(),
                'total' => $logs->total(),
                'last_page' => $logs->lastPage(),
            ],
            'message' => 'Audit log admin.',
        ]);
    }
}
