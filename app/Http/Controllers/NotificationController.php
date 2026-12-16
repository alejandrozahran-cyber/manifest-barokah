<?php

namespace App\Http\Controllers;

use App\Models\AdminNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(): View
    {
        AdminNotification::syncReminders();

        return view('notifications.index', [
            'notifications' => AdminNotification::with('trip', 'participant')->latest()->limit(100)->get(),
            'unreadCount' => AdminNotification::unreadCount(),
        ]);
    }

    /** Klik notifikasi: tandai sudah dibaca lalu buka tujuannya. */
    public function open(AdminNotification $notification): RedirectResponse
    {
        $notification->markRead();

        return redirect($notification->url ?: route('notifications.index'));
    }

    public function markRead(AdminNotification $notification): RedirectResponse
    {
        $notification->markRead();

        return back()->with('success', 'Notifikasi ditandai sudah dibaca.');
    }

    public function markAllRead(): RedirectResponse
    {
        AdminNotification::unread()->update(['read_at' => now()]);

        return back()->with('success', 'Semua notifikasi ditandai sudah dibaca.');
    }

    /** Dipolling layout untuk badge lonceng + notifikasi browser. */
    public function unread(): JsonResponse
    {
        AdminNotification::syncReminders();
        $latest = AdminNotification::unread()->latest()->first();

        return response()->json([
            'unread_count' => AdminNotification::unreadCount(),
            'latest' => $latest ? [
                'id' => $latest->id,
                'type' => $latest->type,
                'title' => $latest->title,
                'body' => $latest->body,
                'url' => $latest->url,
            ] : null,
        ]);
    }
}
