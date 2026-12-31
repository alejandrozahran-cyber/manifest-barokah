<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ContentIdea;
use App\Models\ContentItem;
use App\Support\Idempotency;
use App\Support\ManifestRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Bank ide & hook: ide konten, hook yang pernah jalan, audio trending. */
class ContentIdeaController extends Controller
{
    public function index(Request $request): View
    {
        $type = $request->query('type');
        $category = $request->query('category');
        $status = $request->query('status', 'baru');

        $ideas = ContentIdea::query()
            ->when(array_key_exists((string) $type, ContentIdea::TYPES), fn ($q) => $q->where('type', $type))
            ->when($category, fn ($q) => $q->where('category', $category))
            ->when($status !== 'semua' && array_key_exists((string) $status, ContentIdea::STATUSES), fn ($q) => $q->where('status', $status))
            ->latest()
            ->get();

        return view('marketing.ideas', [
            'ideas' => $ideas,
            'type' => $type,
            'category' => $category,
            'status' => $status,
            'counts' => [
                'ide' => ContentIdea::where('type', 'ide')->where('status', 'baru')->count(),
                'hook' => ContentIdea::where('type', 'hook')->where('status', 'baru')->count(),
                'audio' => ContentIdea::where('type', 'audio')->where('status', 'baru')->count(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->guarded($request, 'marketing.idea.store',
            fn () => $this->storeOnce($request));
    }

    private function storeOnce(Request $request): RedirectResponse
    {
        return DB::transaction(function () use ($request) {
            $idea = ContentIdea::create($this->validated($request));
            AuditLog::record('marketing.idea_created', 'Ide marketing "'.$idea->title.'" ditambahkan.', $idea, strict: true);

            return redirect()->route('marketing.ideas.index', ['type' => $idea->type])
                ->with('success', $idea->typeLabel().' "'.$idea->title.'" masuk bank ide.');
        });
    }

    public function update(Request $request, ContentIdea $idea): RedirectResponse
    {
        return DB::transaction(function () use ($request, $idea) {
            $idea->update($this->validated($request, updating: true));
            AuditLog::record('marketing.idea_updated', 'Ide marketing "'.$idea->title.'" diperbarui.', $idea, strict: true);

            return back()->with('success', 'Bank ide diperbarui.');
        });
    }

    public function destroy(ContentIdea $idea): RedirectResponse
    {
        return DB::transaction(function () use ($idea) {
            AuditLog::record('marketing.idea_deleted', 'Ide marketing "'.$idea->title.'" dihapus.', $idea, strict: true);
            $idea->delete();

            return back()->with('success', 'Dihapus dari bank ide.');
        });
    }

    /** Jadikan item kalender konten (draft), lalu buka form editnya. */
    public function convert(Request $request, ContentIdea $idea): RedirectResponse
    {
        return $this->guarded($request, 'marketing.idea.convert.'.$idea->id,
            fn () => $this->convertOnce($request, $idea));
    }

    private function convertOnce(Request $request, ContentIdea $idea): RedirectResponse
    {
        return DB::transaction(function () use ($request, $idea) {
            $data = $request->validate([
                'platform' => ['nullable', Rule::in(ContentItem::PLATFORMS)],
                'scheduled_at' => ['nullable', 'date', ManifestRules::strictDate()],
            ]);
            $item = $idea->convertToContentItem(array_filter([
                'platform' => $data['platform'] ?? null,
                'scheduled_at' => $data['scheduled_at'] ?? null,
                'status' => ! empty($data['scheduled_at']) ? 'scheduled' : 'draft',
            ]));
            AuditLog::record('marketing.idea_converted', 'Ide marketing "'.$idea->title.'" dijadikan konten.', $item, strict: true);

            return redirect()->route('marketing.contents.edit', $item)
                ->with('success', '"'.$idea->title.'" jadi konten draft di kalender. Lengkapi script & caption-nya di sini.');
        });
    }

    public static function ideaRules(bool $updating = false): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'type' => ['required', Rule::in(array_keys(ContentIdea::TYPES))],
            'category' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:10000'],
            'audio_name' => ['nullable', 'string', 'max:200'],
            'source_url' => ['nullable', 'url', 'max:500'],
            'status' => [$updating ? 'sometimes' : 'nullable', Rule::in(array_keys(ContentIdea::STATUSES))],
        ];
    }

    private function validated(Request $request, bool $updating = false): array
    {
        $data = $request->validate(self::ideaRules($updating));
        $data['status'] ??= 'baru';

        return $data;
    }

    /**
     * Submit dobel form web (klik dua kali/refresh POST) diabaikan
     * lewat token _idem; token kosong tidak memblokir (form lama).
     * Mutasi/validasi gagal melepas token supaya form bisa
     * diperbaiki dan dikirim ulang. Pola ManualInvoiceController.
     */
    private function guarded(Request $request, string $scope, callable $action): RedirectResponse
    {
        return Idempotency::webGuard($request, $scope, $action);
    }
}
