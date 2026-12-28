<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ContentIdea;
use App\Models\ContentItem;
use App\Support\Idempotency;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Pusat konten digital marketing: kalender sebulan, progres KPI 20–25,
 * pengingat posting hari ini & yang terlewat.
 */
class MarketingController extends Controller
{
    public function index(Request $request): View
    {
        $month = $this->validMonth($request->query('month'));
        $platform = $request->query('platform');
        $status = $request->query('status');

        $contents = ContentItem::forMonth($month)
            ->when(in_array($platform, ContentItem::PLATFORMS, true), fn ($q) => $q->where('platform', $platform))
            ->when(array_key_exists((string) $status, ContentItem::STATUSES), fn ($q) => $q->where('status', $status))
            ->orderByRaw('COALESCE(scheduled_at, posted_at) IS NULL, COALESCE(scheduled_at, posted_at)')
            ->get();

        // Konten tanpa jadwal/tanggal tetap tampil di daftar bulan berjalan.
        $unscheduled = $month === now()->format('Y-m')
            ? ContentItem::whereNull('scheduled_at')->whereNull('posted_at')
                ->when(in_array($platform, ContentItem::PLATFORMS, true), fn ($q) => $q->where('platform', $platform))
                ->when(array_key_exists((string) $status, ContentItem::STATUSES), fn ($q) => $q->where('status', $status))
                ->latest()->get()
            : collect();

        [$year, $mon] = array_map('intval', explode('-', $month));
        $first = Carbon::create($year, $mon, 1);

        return view('marketing.index', [
            'month' => $month,
            'monthLabel' => $first->translatedFormat('F Y'),
            'prevMonth' => $first->copy()->subMonth()->format('Y-m'),
            'nextMonth' => $first->copy()->addMonth()->format('Y-m'),
            'daysInMonth' => $first->daysInMonth,
            'firstWeekday' => (int) $first->format('N'), // 1=Senin
            'contents' => $contents,
            'unscheduled' => $unscheduled,
            'byDay' => $contents->groupBy(fn (ContentItem $c) => (int) $c->calendarDate()?->format('j')),
            'kpi' => ContentItem::kpiProgress($month),
            'dueToday' => ContentItem::dueToday()->get(),
            'overdue' => ContentItem::overdue()->get(),
            'ideasCount' => ContentIdea::where('status', 'baru')->count(),
            'platform' => $platform,
            'status' => $status,
        ]);
    }

    /** Panel Strategi Mingguan: rekomendasi, jam terbaik, format, hook tren. */
    public function strategy(): View
    {
        return view('marketing.strategy', ['s' => \App\Support\WeeklyStrategy::build()]);
    }

    public function create(Request $request): View
    {
        $item = new ContentItem([
            'platform' => 'Instagram',
            'status' => 'draft',
            'scheduled_at' => is_string($request->query('date'))
                && preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->query('date')) === 1
                ? Carbon::parse($request->query('date'))->setTime(19, 0)
                : null,
        ]);

        return view('marketing.content-form', ['item' => $item]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->guarded($request, 'marketing.content.store',
            fn () => $this->storeOnce($request));
    }

    private function storeOnce(Request $request): RedirectResponse
    {
        $item = ContentItem::create($this->validated($request));
        AuditLog::record('marketing.content_created', 'Konten marketing "'.$item->title.'" ditambahkan.', $item, strict: true);

        return redirect()->route('marketing.index', ['month' => $this->monthOf($item)])
            ->with('success', 'Konten "'.$item->title.'" ditambahkan ke kalender.');
    }

    public function edit(ContentItem $content): View
    {
        return view('marketing.content-form', ['item' => $content]);
    }

    public function update(Request $request, ContentItem $content): RedirectResponse
    {
        $content->update($this->validated($request, $content));
        AuditLog::record('marketing.content_updated', 'Konten marketing "'.$content->title.'" diperbarui.', $content, strict: true);

        return redirect()->route('marketing.index', ['month' => $this->monthOf($content)])
            ->with('success', 'Konten diperbarui.');
    }

    public function destroy(ContentItem $content): RedirectResponse
    {
        $month = $this->monthOf($content);
        AuditLog::record('marketing.content_deleted', 'Konten marketing "'.$content->title.'" dihapus.', $content, strict: true);
        $content->delete();

        return redirect()->route('marketing.index', ['month' => $month])
            ->with('success', 'Konten dihapus dari kalender.');
    }

    /** Tandai terposting sekarang (dari pengingat / daftar konten). */
    public function markPosted(Request $request, ContentItem $content): RedirectResponse
    {
        $data = $request->validate(['post_url' => ['nullable', 'url', 'max:500']]);
        $content->update([
            'status' => 'posted',
            'posted_at' => $content->posted_at ?? now(),
            'post_url' => $data['post_url'] ?? $content->post_url,
        ]);
        AuditLog::record('marketing.content_posted', 'Konten marketing "'.$content->title.'" ditandai terposting.', $content, strict: true);

        return back()->with('success', '"'.$content->title.'" ditandai terposting. Isi views/engagement-nya di Edit Konten setelah insight keluar.');
    }

    public static function validMonth(mixed $month): string
    {
        return is_string($month) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)
            ? $month
            : now()->format('Y-m');
    }

    private function monthOf(ContentItem $item): string
    {
        return ($item->calendarDate() ?? now())->format('Y-m');
    }

    public static function contentRules(bool $updating = false): array
    {
        $required = $updating ? ['sometimes', 'required'] : ['required'];

        return [
            'title' => [...$required, 'string', 'max:200'],
            'platform' => [...$required, Rule::in(ContentItem::PLATFORMS)],
            'format' => ['nullable', Rule::in(ContentItem::FORMATS)],
            // Kolom text MySQL maks 65.535 byte; batasi jauh di bawahnya.
            'idea' => ['nullable', 'string', 'max:10000'],
            'script' => ['nullable', 'string', 'max:10000'],
            'caption' => ['nullable', 'string', 'max:10000'],
            'status' => [...$required, Rule::in(array_keys(ContentItem::STATUSES))],
            'scheduled_at' => ['nullable', 'date', \App\Support\ManifestRules::strictDate()],
            'posted_at' => ['nullable', 'date', \App\Support\ManifestRules::strictDate()],
            'post_url' => ['nullable', 'url', 'max:500'],
            'views' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'likes' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'comments' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'shares' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'saves' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'new_followers' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'notes' => ['nullable', 'string', 'max:10000'],
        ];
    }

    public static function normalizeContent(array $data, bool $creating = true, ?ContentItem $current = null): array
    {
        foreach (['views', 'likes', 'comments', 'shares', 'saves', 'new_followers'] as $field) {
            // Partial update: metrik absen dipertahankan, bukan
            // dikosongkan jadi 0. Buat baru: absen = 0.
            if ($creating || array_key_exists($field, $data)) {
                $data[$field] = (int) ($data[$field] ?? 0);
            }
        }
        $status = $data['status'] ?? $current?->status;
        $scheduled = array_key_exists('scheduled_at', $data) ? $data['scheduled_at'] : $current?->scheduled_at;
        if ($status === 'scheduled' && ! $scheduled) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'scheduled_at' => 'Atur tanggal dan jam tayang atau simpan sebagai draf.',
            ]);
        }
        if ($status === 'posted' && empty($data['posted_at'])) {
            $data['posted_at'] = $current?->posted_at ?? now();
        }

        return $data;
    }

    private function validated(Request $request, ?ContentItem $current = null): array
    {
        return self::normalizeContent(
            $request->validate(self::contentRules($current !== null)), $current === null, $current);
    }

    /**
     * Submit dobel form web (klik dua kali/refresh POST) diabaikan
     * lewat token _idem; token kosong tidak memblokir (form lama).
     * Mutasi/validasi gagal melepas token supaya form bisa
     * diperbaiki dan dikirim ulang. Pola ManualInvoiceController.
     */
    private function guarded(Request $request, string $scope, callable $action): RedirectResponse
    {
        if (Idempotency::webDuplicate($request, $scope)) {
            return back()->with('success', 'Kiriman dobel diabaikan; data sudah tercatat.');
        }
        try {
            return $action();
        } catch (\Throwable $e) {
            Idempotency::webRelease($request, $scope);
            throw $e;
        }
    }
}
