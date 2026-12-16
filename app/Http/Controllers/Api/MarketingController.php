<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ContentIdeaController;
use App\Http\Controllers\MarketingController as WebMarketingController;
use App\Models\ContentIdea;
use App\Models\ContentItem;
use App\Models\MarketingMonthlyStat;
use App\Support\MarketingReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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

    /** GET /api/marketing/contents?month=YYYY-MM&platform=&status= */
    public function contents(Request $request): JsonResponse
    {
        $month = WebMarketingController::validMonth($request->query('month'));
        $items = ContentItem::forMonth($month)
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
        $item = ContentItem::create(WebMarketingController::normalizeContent(
            $request->validate(WebMarketingController::contentRules())
        ));

        return response()->json(['data' => $item->toApiArray()], 201);
    }

    public function updateContent(Request $request, ContentItem $content): JsonResponse
    {
        $content->update(WebMarketingController::normalizeContent(
            $request->validate(WebMarketingController::contentRules())
        ));

        return response()->json(['data' => $content->fresh()->toApiArray()]);
    }

    public function destroyContent(ContentItem $content): JsonResponse
    {
        $content->delete();

        return response()->json(['ok' => true]);
    }

    public function markPosted(Request $request, ContentItem $content): JsonResponse
    {
        $data = $request->validate(['post_url' => ['nullable', 'url', 'max:500']]);
        $content->update([
            'status' => 'posted',
            'posted_at' => $content->posted_at ?? now(),
            'post_url' => $data['post_url'] ?? $content->post_url,
        ]);

        return response()->json(['data' => $content->fresh()->toApiArray()]);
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
        $data = $request->validate(ContentIdeaController::ideaRules());
        $data['status'] ??= 'baru';
        $idea = ContentIdea::create($data);

        return response()->json(['data' => $idea->toApiArray()], 201);
    }

    public function updateIdea(Request $request, ContentIdea $idea): JsonResponse
    {
        $data = $request->validate(ContentIdeaController::ideaRules(updating: true));
        $idea->update($data);

        return response()->json(['data' => $idea->fresh()->toApiArray()]);
    }

    public function destroyIdea(ContentIdea $idea): JsonResponse
    {
        $idea->delete();

        return response()->json(['ok' => true]);
    }

    /** POST /api/marketing/ideas/{idea}/convert — jadi item kalender konten. */
    public function convertIdea(Request $request, ContentIdea $idea): JsonResponse
    {
        $data = $request->validate([
            'platform' => ['nullable', Rule::in(ContentItem::PLATFORMS)],
            'scheduled_at' => ['nullable', 'date'],
        ]);
        $item = $idea->convertToContentItem(array_filter([
            'platform' => $data['platform'] ?? null,
            'scheduled_at' => $data['scheduled_at'] ?? null,
            'status' => ! empty($data['scheduled_at']) ? 'scheduled' : 'draft',
        ]));

        return response()->json(['data' => $item->toApiArray()], 201);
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
            'total_followers' => $r['total_followers'],
            'best_content' => $r['best_content']?->toApiArray(),
            'digital_participants' => $r['digital_participants'],
            'digital_pax' => $r['digital_pax'],
            'digital_money_in' => $r['digital_money_in'],
            'per_source' => $r['per_source'],
            'contents' => $r['contents']->map->toApiArray()->values(),
            'text' => MarketingReport::text($r),
        ]);
    }

    /** PUT /api/marketing/monthly-stat — follower bulanan manual. */
    public function updateMonthlyStat(Request $request): JsonResponse
    {
        $data = $request->validate([
            'month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'new_followers' => ['nullable', 'integer', 'min:0'],
            'total_followers' => ['nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string'],
        ]);
        $stat = MarketingMonthlyStat::updateOrCreate(
            ['month' => $data['month']],
            [
                'new_followers' => $data['new_followers'] ?? null,
                'total_followers' => $data['total_followers'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]
        );

        return response()->json(['data' => $stat]);
    }
}
