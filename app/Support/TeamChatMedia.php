<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Snap media is never served from public storage or included in app backups. */
class TeamChatMedia
{
    public static function directory(): string
    {
        return storage_path('app/private/team-chat-snaps');
    }

    public static function path(?string $name): ?string
    {
        if (! preg_match('/\A[0-9a-f-]{36}\.(jpg|png|webp)\z/i', (string) $name)) {
            return null;
        }
        $directory = realpath(self::directory());
        $path = realpath(self::directory().DIRECTORY_SEPARATOR.$name);

        return $directory !== false && $path !== false && dirname($path) === $directory && is_file($path) && ! is_link(self::directory().DIRECTORY_SEPARATOR.$name) ? $path : null;
    }

    /** Expiry is enforced on read even if the scheduler is not running. */
    public static function prune(): int
    {
        $deleted = 0;
        DB::table('team_chat_messages')->whereNotNull('media_name')->where(function ($q) {
            $q->where('expires_at', '<=', now())->orWhere(function ($q) {
                $q->where('kind', 'once')->whereNotExists(function ($pending) {
                    $pending->selectRaw('1')->from('team_chat_snap_recipients')->whereColumn('message_id', 'team_chat_messages.id')->whereNull('opened_at');
                });
            });
        })->select('id')->orderBy('id')->chunkById(100, function ($rows) use (&$deleted) {
            foreach ($rows as $row) {
                DB::transaction(function () use ($row, &$deleted) {
                    $item = DB::table('team_chat_messages')->where('id', $row->id)->lockForUpdate()->first();
                    if (! $item || ! $item->media_name) {
                        return;
                    }
                    $expired = $item->expires_at <= now()->toDateTimeString();
                    $allOpened = $item->kind === 'once' && ! DB::table('team_chat_snap_recipients')->where('message_id', $item->id)->whereNull('opened_at')->exists();
                    if (! $expired && ! $allOpened) {
                        return;
                    }
                    $path = self::path($item->media_name);
                    if ($path !== null && ! @unlink($path)) {
                        return;
                    }
                    DB::table('team_chat_messages')->where('id', $item->id)->update(['media_name' => null, 'media_mime' => null]);
                    $deleted++;
                });
            }
        });

        // Restoring encrypted text/group metadata never restores Snap bytes.
        // Reap orphan files after 24 hours; never touch a recent/in-flight upload.
        foreach (glob(self::directory().'/*') ?: [] as $file) {
            $name = basename($file);
            $safe = self::path($name);
            if ($safe !== null && filemtime($safe) < time() - 86400
                && ! DB::table('team_chat_messages')->where('media_name', $name)->exists()) {
                @unlink($safe);
            }
        }

        return $deleted;
    }
}
