<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use Illuminate\Http\JsonResponse;

class NotificationController extends Controller
{
    use PresentsManifest;

    /** GET /api/notifications */
    public function index(): JsonResponse
    {
        AdminNotification::syncReminders();

        return response()->json([
            'unread_count' => AdminNotification::unreadCount(),
            'data' => AdminNotification::latest()->limit(100)->get()
                ->map(fn (AdminNotification $n) => $this->notificationArray($n))->values()->all(),
        ]);
    }

    /** POST /api/notifications/{notification}/read */
    public function markRead(AdminNotification $notification): JsonResponse
    {
        $notification->markRead();

        return response()->json([
            'unread_count' => AdminNotification::unreadCount(),
            'data' => $this->notificationArray($notification->fresh()),
        ]);
    }

    /** POST /api/notifications/read-all */
    public function markAllRead(): JsonResponse
    {
        AdminNotification::unread()->update(['read_at' => now()]);

        return response()->json([
            'unread_count' => 0,
            'message' => 'Semua notifikasi ditandai sudah dibaca.',
        ]);
    }
}
