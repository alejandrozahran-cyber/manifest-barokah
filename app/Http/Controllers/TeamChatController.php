<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\FcmService;
use App\Support\SecureImageUpload;
use App\Support\TeamChatMedia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Internal group chat shared by session-auth Web and Bearer-auth Android. */
class TeamChatController extends Controller
{
    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user?->hasValidRole(), 403, 'Akses obrolan ditolak.');

        return $user;
    }

    private function member(int $group, int $user, bool $lock = false): object
    {
        $query = DB::table('team_chat_members')->where('group_id', $group)->where('user_id', $user);
        $member = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_unless($member, 404, 'Grup tidak tersedia.');

        return $member;
    }

    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, ['Cache-Control' => 'private, no-store']);
    }

    public function page(Request $request): Response
    {
        $user = $this->user($request);

        return response()->view('team-chat.index', ['chatUserId' => $user->id])->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $groups = DB::table('team_chat_members as m')->join('team_chat_groups as g', 'g.id', '=', 'm.group_id')
            ->where('m.user_id', $user->id)->select('g.id', 'g.name', 'g.creator_id', 'm.visible_after_id', 'm.last_read_id')->orderBy('g.name')->get();
        $rows = $groups->map(function ($group) use ($user) {
            $base = DB::table('team_chat_messages')->where('group_id', $group->id)->where('id', '>', $group->visible_after_id);

            $latest = (clone $base)->orderByDesc('id')->first(['kind', 'body', 'created_at']);

            return ['id' => $group->id, 'name' => $group->name, 'can_manage' => (int) $group->creator_id === $user->id,
                'preview' => $latest ? ($latest->kind === 'text' ? Str::limit($latest->body, 90) : ($latest->kind === 'once' ? 'Snap sekali lihat' : 'Snap 24 jam')) : 'Belum ada pesan',
                'last_message_at' => $latest ? Carbon::parse($latest->created_at)->toIso8601String() : null,
                'last_message_id' => (int) (clone $base)->max('id'),
                'unread' => (clone $base)->where('id', '>', $group->last_read_id)->where(fn ($q) => $q->whereNull('sender_id')->orWhere('sender_id', '!=', $user->id))->count()];
        });

        // Expiry always denies access immediately; this opportunistic cleanup
        // also helps installations where the scheduler occasionally fails.
        if (Cache::add('team-chat:prune-opportunistic', true, now()->addMinutes(5))) {
            app()->terminating(function () {
                try {
                    TeamChatMedia::prune();
                } catch (\Throwable) {
                }
            });
        }

        return $this->json(['data' => $rows, 'me' => $user->id]);
    }

    /** Staff directory only; never return contact, token/password or profile internals. */
    public function people(Request $request): JsonResponse
    {
        $this->user($request);

        return $this->json(['data' => User::query()->orderBy('name')->get(['id', 'name', 'role'])->filter(fn (User $u) => $u->hasValidRole())->values()->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])]);
    }

    public function storeGroup(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'client_id' => ['required', 'uuid'], 'members' => ['required', 'array', 'min:1', 'max:49'], 'members.*' => ['required', 'integer', 'distinct', 'exists:users,id']]);
        $ids = array_values(array_unique(array_merge([$user->id], array_map('intval', $data['members']))));
        abort_if(count($ids) < 2, 422, 'Pilih minimal satu anggota lain.');
        abort_unless(User::whereIn('id', $ids)->get()->every(fn (User $u) => $u->hasValidRole()), 422, 'Anggota tidak valid.');
        $id = DB::transaction(function () use ($user, $data, $ids) {
            // Serialize creation retries for the same actor.
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            $old = DB::table('team_chat_groups')->where('creator_id', $user->id)->where('client_id', $data['client_id'])->first();
            if ($old) {
                $this->member($old->id, $user->id);

                return $old->id;
            }
            $id = DB::table('team_chat_groups')->insertGetId(['name' => trim($data['name']), 'creator_id' => $user->id, 'client_id' => $data['client_id'], 'created_at' => now(), 'updated_at' => now()]);
            DB::table('team_chat_members')->insert(array_map(fn ($uid) => ['group_id' => $id, 'user_id' => $uid, 'created_at' => now(), 'updated_at' => now()], $ids));

            return $id;
        });

        return $this->json(['id' => $id], 201);
    }

    public function group(Request $request, int $group): JsonResponse
    {
        $user = $this->user($request);
        $this->member($group, $user->id);
        $g = DB::table('team_chat_groups')->where('id', $group)->first();
        $members = DB::table('team_chat_members as m')->join('users as u', 'u.id', '=', 'm.user_id')->where('m.group_id', $group)->orderBy('u.name')->get(['u.id', 'u.name']);

        return $this->json(['id' => $g->id, 'name' => $g->name, 'members' => $members, 'creator_id' => $g->creator_id, 'can_manage' => (int) $g->creator_id === $user->id]);
    }

    public function updateMembers(Request $request, int $group): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validate(['members' => ['required', 'array', 'min:1', 'max:49'], 'members.*' => ['required', 'integer', 'distinct', 'exists:users,id']]);
        $ids = array_values(array_unique(array_merge([$user->id], array_map('intval', $data['members']))));
        abort_unless(User::whereIn('id', $ids)->get()->every(fn (User $u) => $u->hasValidRole()), 422, 'Anggota tidak valid.');
        DB::transaction(function () use ($group, $user, $ids) {
            $g = DB::table('team_chat_groups')->where('id', $group)->lockForUpdate()->first();
            $this->member($group, $user->id, true);
            abort_unless((int) $g->creator_id === $user->id, 403, 'Hanya pembuat grup dapat mengelola anggota.');
            $existing = DB::table('team_chat_members')->where('group_id', $group)->pluck('user_id')->map(fn ($id) => (int) $id)->all();
            $last = (int) DB::table('team_chat_messages')->where('group_id', $group)->max('id');
            $removed = array_diff($existing, $ids);
            DB::table('team_chat_members')->where('group_id', $group)->whereIn('user_id', $removed)->delete();
            foreach (array_diff($ids, $existing) as $id) {
                // New/re-added members never gain access to older messages.
                DB::table('team_chat_members')->insert(['group_id' => $group, 'user_id' => $id, 'visible_after_id' => $last, 'last_read_id' => $last, 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        return $this->group($request, $group);
    }

    private function serialize(object $m, int $user, ?object $receipt): array
    {
        $expired = $m->expires_at !== null && $m->expires_at <= now()->toDateTimeString();
        $mine = (int) $m->sender_id === $user;
        $canOpen = ! $expired && $m->media_name !== null && ($m->kind === 'snap24' ? ($mine || $receipt !== null) : ($m->kind === 'once' && ! $mine && $receipt && ! $receipt->opened_at));

        return ['id' => $m->id, 'sender_id' => $m->sender_id, 'sender_name' => $m->sender_name ?? 'Akun lama', 'mine' => $mine,
            'kind' => $m->kind, 'body' => $m->kind === 'text' ? $m->body : null, 'created_at' => Carbon::parse($m->created_at)->toIso8601String(),
            'expires_at' => $m->expires_at ? Carbon::parse($m->expires_at)->toIso8601String() : null, 'expired' => $expired, 'can_open' => (bool) $canOpen,
            'opened' => $m->kind === 'once' && $receipt !== null && $receipt->opened_at !== null];
    }

    public function messages(Request $request, int $group): JsonResponse
    {
        $user = $this->user($request);
        $member = $this->member($group, $user->id);
        $cursor = $request->validate(['after' => ['nullable', 'integer', 'min:0'], 'before' => ['nullable', 'integer', 'min:1']]);
        $q = DB::table('team_chat_messages as m')->leftJoin('users as u', 'u.id', '=', 'm.sender_id')->select('m.*', 'u.name as sender_name')->where('m.group_id', $group)->where('m.id', '>', $member->visible_after_id);
        if (isset($cursor['after'])) {
            $q->where('m.id', '>', $cursor['after'])->orderBy('m.id');
        } else {
            if (isset($cursor['before'])) {
                $q->where('m.id', '<', $cursor['before']);
            }
            $q->orderByDesc('m.id');
        }
        $rows = $q->limit(51)->get();
        $more = $rows->count() > 50;
        $rows = $rows->take(50)->sortBy('id')->values();
        $receipts = DB::table('team_chat_snap_recipients')->where('user_id', $user->id)->whereIn('message_id', $rows->pluck('id'))->get()->keyBy('message_id');

        return $this->json(['data' => $rows->map(fn ($m) => $this->serialize($m, $user->id, $receipts->get($m->id))), 'more' => $more]);
    }

    public function storeMessage(Request $request, int $group): JsonResponse
    {
        $user = $this->user($request);
        $this->member($group, $user->id);
        $data = $request->validate(['client_id' => ['required', 'uuid'], 'kind' => ['required', Rule::in(['text', 'once', 'snap24'])],
            'body' => ['required_if:kind,text', 'nullable', 'string', 'max:4000'], 'photo' => ['required_unless:kind,text', 'nullable', 'file', 'max:6144']]);
        abort_if($data['kind'] === 'text' && $request->hasFile('photo'), 422, 'Pesan teks tidak boleh mengandung foto.');
        $file = null;
        $created = false;
        try {
            $id = DB::transaction(function () use ($user, $group, $data, $request, &$file, &$created) {
                DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
                DB::table('team_chat_groups')->where('id', $group)->lockForUpdate()->first();
                $this->member($group, $user->id, true);
                $old = DB::table('team_chat_messages')->where('sender_id', $user->id)->where('client_id', $data['client_id'])->first();
                if ($old) {
                    abort_unless((int) $old->group_id === $group && $old->kind === $data['kind']
                        && ($old->kind !== 'text' || $old->body === trim($data['body'])), 409, 'ID pesan sudah digunakan.');

                    return $old->id;
                }
                $snap = $data['kind'] !== 'text';
                if ($snap) {
                    $recent = DB::table('team_chat_messages')->where('sender_id', $user->id)->whereIn('kind', ['once', 'snap24'])->where('created_at', '>=', now()->subHour())->count();
                    abort_if($recent >= 30, 429, 'Batas Snap per jam tercapai. Coba lagi nanti.');
                    $size = @getimagesize($request->file('photo')->getRealPath());
                    abort_unless($size && $size[0] * $size[1] <= 12_000_000, 422, 'Foto terlalu besar atau tidak valid.');
                    $file = SecureImageUpload::store($request->file('photo'), TeamChatMedia::directory(), 'photo');
                }
                $id = DB::table('team_chat_messages')->insertGetId(['group_id' => $group, 'sender_id' => $user->id, 'client_id' => $data['client_id'], 'kind' => $data['kind'],
                    'body' => $snap ? null : trim($data['body']), 'media_name' => $file,
                    'media_mime' => $file ? array_search(pathinfo($file, PATHINFO_EXTENSION), SecureImageUpload::ALLOWED) : null,
                    'expires_at' => $snap ? now()->addHours(24) : null, 'created_at' => now(), 'updated_at' => now()]);
                if ($snap) {
                    $recipients = DB::table('team_chat_members')->where('group_id', $group)->where('user_id', '!=', $user->id)->pluck('user_id');
                    if ($recipients->isNotEmpty()) {
                        DB::table('team_chat_snap_recipients')->insert($recipients->map(fn ($uid) => ['message_id' => $id, 'user_id' => $uid])->all());
                    }
                }

                $created = true;

                return $id;
            });
        } catch (\Throwable $e) {
            if ($file && ($path = TeamChatMedia::path($file))) {
                @unlink($path);
            }
            throw $e;
        }

        if ($created) {
            // No message body, group name or Snap content goes to FCM.
            app()->terminating(fn () => app(FcmService::class)->sendTeamChat($group, $id, $user->id));
        }

        return $this->json(['id' => $id], 201);
    }

    public function read(Request $request, int $group): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validate(['last_id' => ['required', 'integer', 'min:0']]);
        DB::transaction(function () use ($group, $user, $data) {
            $member = $this->member($group, $user->id, true);
            $last = (int) DB::table('team_chat_messages')->where('group_id', $group)->where('id', '<=', $data['last_id'])->max('id');
            DB::table('team_chat_members')->where('group_id', $group)->where('user_id', $user->id)->update(['last_read_id' => max($member->last_read_id, $last)]);
        });

        return $this->json(['ok' => true]);
    }

    /** Intentionally POST: the first successful view-once request consumes it atomically. */
    public function openSnap(Request $request, int $group, int $message): Response
    {
        $user = $this->user($request);
        [$bytes, $mime] = DB::transaction(function () use ($user, $group, $message) {
            DB::table('team_chat_groups')->where('id', $group)->lockForUpdate()->first();
            $member = $this->member($group, $user->id, true);
            $m = DB::table('team_chat_messages')->where('group_id', $group)->where('id', $message)->where('id', '>', $member->visible_after_id)->lockForUpdate()->first();
            abort_unless($m && in_array($m->kind, ['once', 'snap24'], true), 404);
            $mine = (int) $m->sender_id === $user->id;
            $recipient = DB::table('team_chat_snap_recipients')->where('message_id', $message)->where('user_id', $user->id)->lockForUpdate()->first();
            abort_unless($recipient || ($mine && $m->kind === 'snap24'), 404);
            abort_if($m->expires_at <= now()->toDateTimeString() || ($m->kind === 'once' && $recipient?->opened_at), 410, 'Snap sudah dibuka atau kedaluwarsa.');
            $path = TeamChatMedia::path($m->media_name);
            abort_unless($path && isset(SecureImageUpload::ALLOWED[$m->media_mime]), 410, 'Snap tidak tersedia.');
            $bytes = file_get_contents($path);
            abort_if($bytes === false || strlen($bytes) > 8 * 1024 * 1024, 410, 'Snap tidak tersedia.');
            if ($m->kind === 'once') {
                DB::table('team_chat_snap_recipients')->where('message_id', $message)->where('user_id', $user->id)->update(['opened_at' => now()]);
            }

            return [$bytes, $m->media_mime];
        });

        return response($bytes, 200, ['Content-Type' => $mime, 'Cache-Control' => 'private, no-store, max-age=0', 'Pragma' => 'no-cache', 'Content-Disposition' => 'inline']);
    }
}
