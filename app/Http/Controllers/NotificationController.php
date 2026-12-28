<?php

namespace App\Http\Controllers;

use App\Models\AdminNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        AdminNotification::syncReminders();

        return view('notifications.index', [
            'notifications' => AdminNotification::with('trip', 'participant')
                ->forUser($request->user()?->id)
                ->latest()->paginate(50),
            'unreadCount' => AdminNotification::unreadCount($request->user()?->id),
        ]);
    }

    /** Klik notifikasi: tandai sudah dibaca lalu buka tujuannya. */
    public function open(Request $request, AdminNotification $notification): RedirectResponse
    {
        // Marketing hanya membuka SOS miliknya sendiri; baris
        // legacy tanpa pemilik tetap khusus operasional/owner.
        abort_unless($request->user()?->isMarketing()
            ? ($notification->user_id === $request->user()?->id
                && $notification->type === 'sos')
            : ($notification->user_id === null
                || $notification->user_id === $request->user()?->id), 404);
        $notification->markRead();
        if ($notification->tripIsDeleted()) {
            return redirect()->route('notifications.index')
                ->with('error', 'Trip pada notifikasi ini sudah dihapus (ada di Sampah).');
        }

        return redirect($notification->url ?: route('notifications.index'));
    }

    public function markRead(Request $request, AdminNotification $notification): RedirectResponse
    {
        abort_unless($request->user()?->isMarketing()
            ? ($notification->user_id === $request->user()?->id
                && $notification->type === 'sos')
            : ($notification->user_id === null
                || $notification->user_id === $request->user()?->id), 404);
        $notification->markRead();

        return back()->with('success', 'Notifikasi ditandai sudah dibaca.');
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        AdminNotification::unread()->forUser($request->user()?->id)
            ->update(['read_at' => now()]);

        return back()->with('success', 'Semua notifikasi ditandai sudah dibaca.');
    }

    /** Dipolling layout untuk badge lonceng + notifikasi browser. */
    public function unread(Request $request): JsonResponse
    {
        AdminNotification::syncReminders();
        $latest = AdminNotification::unread()->forUser($request->user()?->id)->latest()->first();

        return response()->json([
            'unread_count' => AdminNotification::unreadCount($request->user()?->id),
            'latest' => $latest ? [
                'id' => $latest->id,
                'type' => $latest->type,
                'title' => $latest->title,
                'body' => $latest->body,
                'url' => $latest->tripIsDeleted() ? null : $latest->url,
                'trip_deleted' => $latest->tripIsDeleted(),
                'trip_id' => $latest->trip_id,
            ] : null,
        ]);
    }
}
