<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\ContentIdeaController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\MarketingController as WebMarketingController;
use App\Models\AuditLog;
use App\Models\ContentIdea;
use App\Models\ContentItem;
use App\Models\MarketingFollowerSnapshot;
use App\Models\MarketingMonthlyStat;
use App\Support\ManifestRules;
use App\Support\MarketingReport;
use App\Support\WeeklyStrategy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * API digital marketing untuk Flutter: pusat konten, pengingat posting,
 * bank ide & hook, laporan bulanan. Role Admin (token Bearer).
 */
class MarketingController extends Controller
{
    /** GET /api/marketing/dashboard — KPI bulan ini + pengingat hari ini/terlewat. */
    public function dashboard(): JsonResponse
    {
        return response()->json([
            'kpi' => ContentItem::kpiProgress(),
            'due_today' => ContentItem::dueToday()->get()->map->toApiArray()->values(),
            'overdue' => ContentItem::overdue()->get()->map->toApiArray()->values(),
            'ideas_new' => ContentIdea::where('status', 'baru')->count(),
        ]);
    }

    /** GET /api/marketing/strategy — panel Strategi Mingguan. */
    public function strategy(): JsonResponse
    {
        return response()->json(WeeklyStrategy::build());
    }

    /**
     * GET /api/marketing/contents?month=YYYY-MM&platform=&status=
     * Untuk APK: selain konten bulan terpilih, ikut disertakan
     * draft tanpa jadwal, overdue sebelum awal bulan yang belum
     * terposting, dan terjadwal s.d. 7 hari setelah akhir bulan —
     * supaya draft/overdue tidak "hilang" dari HP. Satu query OR
     * terkurung, jadi tidak ada baris dobel; bentuk respons sama.
     * (Kalender web tetap murni sebulan, tidak diubah.)
     */
    public function contents(Request $request): JsonResponse
    {
        $month = WebMarketingController::validMonth($request->query('month'));
        [$year, $mon] = array_map('intval', explode('-', $month));
        $start = Carbon::create($year, $mon, 1)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $plusWeek = $end->copy()->addDays(7);
        $items = ContentItem::query()
            ->where(function ($q) use ($start, $end, $plusWeek) {
                // Bulan terpilih (semantik forMonth yang lama).
                $q->where(function ($bulan) use ($start, $end) {
                    $bulan->whereBetween('scheduled_at', [$start, $end])
                        ->orWhere(function ($tanpaJadwal) use ($start, $end) {
                            $tanpaJadwal->whereNull('scheduled_at')
                                ->whereBetween('posted_at', [$start, $end]);
                        });
                })
                    // Draft tanpa jadwal & belum terposting.
                    ->orWhere(function ($draft) {
                        $draft->where('status', 'draft')
                            ->whereNull('scheduled_at')
                            ->whereNull('posted_at');
                    })
                    // Overdue: terjadwal sebelum awal bulan, belum posted.
                    ->orWhere(function ($overdue) use ($start) {
                        $overdue->where('status', '!=', 'posted')
                            ->whereNull('posted_at')
                            ->whereNotNull('scheduled_at')
                            ->where('scheduled_at', '<', $start);
                    })
                    // Terjadwal s.d. 7 hari setelah akhir bulan.
                    ->orWhere(function ($depan) use ($end, $plusWeek) {
                        $depan->where('scheduled_at', '>', $end)
                            ->where('scheduled_at', '<=', $plusWeek);
                    });
            })
            ->when(in_array($request->query('platform'), ContentItem::PLATFORMS, true),
                fn ($q) => $q->where('platform', $request->query('platform')))
            ->when(array_key_exists((string) $request->query('status'), ContentItem::STATUSES),
                fn ($q) => $q->where('status', $request->query('status')))
            ->orderByRaw('COALESCE(scheduled_at, posted_at) IS NULL, COALESCE(scheduled_at, posted_at)')
            ->get();

        return response()->json([
            'month' => $month,
            'kpi' => ContentItem::kpiProgress($month),
            'data' => $items->map->toApiArray()->values(),
        ]);
    }

    public function storeContent(Request $request): JsonResponse
    {
        return DB::transaction(function () use ($request) {
            $item = ContentItem::create(WebMarketingController::normalizeContent(
                $request->validate(WebMarketingController::contentRules())
            ));
            AuditLog::record('marketing.content_created', 'Konten marketing "'.$item->title.'" ditambahkan lewat API.', $item, strict: true);

            return response()->json(['data' => $item->toApiArray()], 201);
        });
    }

    public function updateContent(Request $request, ContentItem $content): JsonResponse
    {
        return DB::transaction(function () use ($request, $content) {
            $content->update(WebMarketingController::normalizeContent(
                $request->validate(WebMarketingController::contentRules(updating: true)),
                creating: false
            ));
            AuditLog::record('marketing.content_updated', 'Konten marketing "'.$content->title.'" diperbarui lewat API.', $content, strict: true);

            return response()->json(['data' => $content->fresh()->toApiArray()]);
        });
    }

    public function destroyContent(ContentItem $content): JsonResponse
    {
        return DB::transaction(function () use ($content) {
            AuditLog::record('marketing.content_deleted', 'Konten marketing "'.$content->title.'" dihapus lewat API.', $content, strict: true);
            $content->delete();

            return response()->json(['ok' => true]);
        });
    }

    public function markPosted(Request $request, ContentItem $content): JsonResponse
    {
        return DB::transaction(function () use ($request, $content) {
            $data = $request->validate(['post_url' => ['nullable', 'url', 'max:500']]);
            $content->update([
                'status' => 'posted',
                'posted_at' => $content->posted_at ?? now(),
                'post_url' => $data['post_url'] ?? $content->post_url,
            ]);
            AuditLog::record('marketing.content_posted', 'Konten marketing "'.$content->title.'" ditandai terposting lewat API.', $content, strict: true);

            return response()->json(['data' => $content->fresh()->toApiArray()]);
        });
    }

    /** GET /api/marketing/ideas?type=&category=&status= */
    public function ideas(Request $request): JsonResponse
    {
        $ideas = ContentIdea::query()
            ->when(array_key_exists((string) $request->query('type'), ContentIdea::TYPES),
                fn ($q) => $q->where('type', $request->query('type')))
            ->when($request->query('category'), fn ($q) => $q->where('category', $request->query('category')))
            ->when(array_key_exists((string) $request->query('status'), ContentIdea::STATUSES),
                fn ($q) => $q->where('status', $request->query('status')))
            ->latest()->get();

        return response()->json(['data' => $ideas->map->toApiArray()->values()]);
    }

    public function storeIdea(Request $request): JsonResponse
    {
        return DB::transaction(function () use ($request) {
            $data = $request->validate(ContentIdeaController::ideaRules());
            $data['status'] ??= 'baru';
            $idea = ContentIdea::create($data);
            AuditLog::record('marketing.idea_created', 'Ide marketing "'.$idea->title.'" ditambahkan lewat API.', $idea, strict: true);

            return response()->json(['data' => $idea->toApiArray()], 201);
        });
    }

    public function updateIdea(Request $request, ContentIdea $idea): JsonResponse
    {
        return DB::transaction(function () use ($request, $idea) {
            $data = $request->validate(ContentIdeaController::ideaRules(updating: true));
            $idea->update($data);
            AuditLog::record('marketing.idea_updated', 'Ide marketing "'.$idea->title.'" diperbarui lewat API.', $idea, strict: true);

            return response()->json(['data' => $idea->fresh()->toApiArray()]);
        });
    }

    public function destroyIdea(ContentIdea $idea): JsonResponse
    {
        return DB::transaction(function () use ($idea) {
            AuditLog::record('marketing.idea_deleted', 'Ide marketing "'.$idea->title.'" dihapus lewat API.', $idea, strict: true);
            $idea->delete();

            return response()->json(['ok' => true]);
        });
    }

    /** POST /api/marketing/ideas/{idea}/convert — jadi item kalender konten. */
    public function convertIdea(Request $request, ContentIdea $idea): JsonResponse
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
            AuditLog::record('marketing.idea_converted', 'Ide marketing "'.$idea->title.'" dijadikan konten lewat API.', $item, strict: true);

            return response()->json(['data' => $item->toApiArray()], 201);
        });
    }

    /** GET /api/marketing/report?month=YYYY-MM */
    public function report(Request $request): JsonResponse
    {
        $month = WebMarketingController::validMonth($request->query('month'));
        $r = MarketingReport::build($month);

        return response()->json([
            'month' => $r['month'],
            'month_label' => $r['month_label'],
            'kpi' => $r['kpi'],
            'contents_posted' => $r['contents_posted'],
            'per_platform' => $r['per_platform'],
            'views' => $r['views'],
            'likes' => $r['likes'],
            'comments' => $r['comments'],
            'shares' => $r['shares'],
            'saves' => $r['saves'],
            'engagement' => $r['engagement'],
            'new_followers' => $r['new_followers'],
            'new_followers_manual' => $r['new_followers_manual'],
            'new_followers_from_contents' => $r['new_followers_from_contents'],
            'monthly_notes' => $r['monthly_notes'],
            'total_followers' => $r['total_followers'],
            'followers_by_platform' => MarketingFollowerSnapshot::latestPerPlatform(
                Carbon::createFromFormat('!Y-m', $month)->endOfMonth()->toDateString()),
            'best_content' => $r['best_content']?->toApiArray(),
            'digital_participants' => $r['digital_participants'],
            'digital_pax' => $r['digital_pax'],
            'digital_money_in' => $r['digital_money_in'],
            'per_source' => $r['per_source'],
            'contents' => $r['contents']->map->toApiArray()->values(),
            'text' => MarketingReport::text($r),
        ]);
    }

    /**
     * POST /api/marketing/followers {platform, followers, recorded_at}
     * Catat total follower satu platform pada satu tanggal (snapshot;
     * kiriman ulang platform+tanggal yang sama memperbarui angka).
     * Angka per platform tidak menimpa total follower bulanan manual
     * di monthly-stat — keduanya ditampilkan terpisah di laporan.
     */
    public function storeFollowers(Request $request): JsonResponse
    {
        return DB::transaction(function () use ($request) {
            $data = $request->validate([
                'platform' => ['required', Rule::in(ContentItem::PLATFORMS)],
                'followers' => ['required', 'integer', 'min:0', 'max:1000000000'],
                'recorded_at' => ['nullable', 'date_format:Y-m-d', ManifestRules::strictDate(), 'before_or_equal:today'],
            ], [
                'recorded_at.before_or_equal' => 'Tanggal pencatatan follower tidak boleh di masa depan.',
            ]);
            $day = $data['recorded_at'] ?? now()->toDateString();
            // Existing SQLite snapshots may store midnight timestamps. Find
            // by calendar date first; new snapshots use a canonical DATE.
            $snapshot = MarketingFollowerSnapshot::where('platform', $data['platform'])
                ->whereDate('recorded_at', $day)->orderByDesc('id')->first();
            if ($snapshot !== null) {
                $snapshot->update(['followers' => $data['followers']]);
            } else {
                $snapshot = MarketingFollowerSnapshot::updateOrCreate(
                    ['platform' => $data['platform'], 'recorded_at' => $day],
                    ['followers' => $data['followers']]
                );
            }
            AuditLog::record('marketing.followers_recorded',
                'Total follower '.$snapshot->platform.' dicatat '.number_format($snapshot->followers, 0, ',', '.')
                .' per '.$snapshot->recorded_at->toDateString().' lewat API.', $snapshot, strict: true);

            return response()->json(['data' => $snapshot->toApiArray()], 201);
        });
    }

    /** PUT /api/marketing/monthly-stat — follower bulanan manual. */
    public function updateMonthlyStat(Request $request): JsonResponse
    {
        return DB::transaction(function () use ($request) {
            $data = $request->validate([
                'month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
                'new_followers' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
                'total_followers' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
                'notes' => ['nullable', 'string', 'max:10000'],
            ]);
            // Partial update: field absen dipertahankan.
            $stat = MarketingMonthlyStat::firstOrNew(['month' => $data['month']]);
            foreach (['new_followers', 'total_followers', 'notes'] as $field) {
                if (array_key_exists($field, $data)) {
                    $stat->{$field} = $data[$field];
                }
            }
            $stat->save();
            AuditLog::record('marketing.stat_updated', 'Statistik follower '.$data['month'].' diperbarui lewat API.', $stat, strict: true);

            return response()->json(['data' => $stat]);
        });
    }
}
