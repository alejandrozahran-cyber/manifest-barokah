<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    use PresentsManifest;

    /** GET /api/notifications */
    public function index(Request $request): JsonResponse
    {
        AdminNotification::syncReminders();
        $perPage = min(100, max(1, $request->integer('per_page', 50)));
        $notifications = AdminNotification::with('trip', 'participant')
            ->forUser($request->user()?->id)
            ->latest()->paginate($perPage);

        return response()->json([
            'unread_count' => AdminNotification::unreadCount($request->user()?->id),
            'data' => $notifications->getCollection()
                ->map(fn (AdminNotification $n) => $this->notificationArray($n))->values()->all(),
            'meta' => [
                'current_page' => $notifications->currentPage(),
                'per_page' => $notifications->perPage(),
                'total' => $notifications->total(),
                'last_page' => $notifications->lastPage(),
            ],
        ]);
    }

    /** POST /api/notifications/{notification}/read */
    public function markRead(Request $request, AdminNotification $notification): JsonResponse
    {
        // Mirror the web's single-notification rule: marketing is limited
        // to its own SOS; owner/admin may see legacy unassigned notices.
        abort_unless($request->user()?->isMarketing()
            ? ($notification->user_id === $request->user()?->id && $notification->type === 'sos')
            : ($notification->user_id === null || $notification->user_id === $request->user()?->id), 404);
        $notification->markRead();

        return response()->json([
            'unread_count' => AdminNotification::unreadCount($request->user()?->id),
            'data' => $this->notificationArray($notification->fresh()),
        ]);
    }

    /** POST /api/notifications/read-all */
    public function markAllRead(Request $request): JsonResponse
    {
        AdminNotification::unread()->forUser($request->user()?->id)
            ->update(['read_at' => now()]);

        return response()->json([
            'unread_count' => AdminNotification::unreadCount($request->user()?->id),
            'message' => 'Semua notifikasi ditandai sudah dibaca.',
        ]);
    }
}
