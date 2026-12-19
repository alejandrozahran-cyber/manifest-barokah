<?php

namespace App\Support;

use App\Models\ContentItem;
use App\Models\MarketingMonthlyStat;
use App\Models\Participant;
use App\Models\Payment;
use Illuminate\Support\Carbon;

/**
 * Laporan bulanan digital marketing Barokah Tour Indonesia.
 *
 * Sumber angka:
 * - Konten/views/engagement/follower: pusat konten (diisi manual dari insight).
 * - Peserta & uang masuk sumber digital: manifest peserta yang lead_source-nya
 *   Instagram/TikTok/Facebook. Peserta dihitung dari tanggal masuk manifest,
 *   uang masuk dari tanggal pembayaran (dikurangi refund peserta tersebut).
 * Tanpa log lead manual — inquiry yang belum jadi peserta tidak dihitung.
 */
class MarketingReport
{
    public const DIGITAL_SOURCES = ['Instagram', 'TikTok', 'Facebook'];

    public static function build(string $month): array
    {
        [$year, $mon] = array_map('intval', explode('-', $month));
        $start = Carbon::create($year, $mon, 1)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $posted = ContentItem::postedInMonth($month)->orderBy('posted_at')->get();
        $stat = MarketingMonthlyStat::forMonth($month);

        $perPlatform = collect(ContentItem::PLATFORMS)->map(function (string $platform) use ($posted) {
            $group = $posted->where('platform', $platform);

            return [
                'platform' => $platform,
                'contents' => $group->count(),
                'views' => (int) $group->sum('views'),
                'engagement' => (int) $group->sum(fn (ContentItem $c) => $c->engagement()),
                'new_followers' => (int) $group->sum('new_followers'),
            ];
        })->values();

        $followersFromContents = (int) $posted->sum('new_followers');
        // Total bulanan manual (bila diisi) menang atas jumlah per konten.
        $newFollowers = $stat?->new_followers ?? $followersFromContents;

        // Trip soft-deleted tidak ikut laporan: peserta/pembayaran/
        // refund dari trip di Sampah bukan hasil marketing bulan ini.
        // Relasi Participant::trip() memakai withTrashed, jadi
        // deleted_at trip harus disaring eksplisit di sini.
        $tripAktif = fn ($q) => $q->whereNull('trips.deleted_at');

        // Peserta baru dari sumber digital yang masuk manifest bulan ini.
        $participants = Participant::with('payments')
            ->whereIn('lead_source', self::DIGITAL_SOURCES)
            ->whereHas('trip', $tripAktif)
            ->whereBetween('created_at', [$start, $end])
            ->get();

        // Uang masuk bulan ini dari peserta sumber digital (kapan pun daftarnya).
        $payments = Payment::with('participant')
            ->whereBetween('paid_at', [$start->toDateString(), $end->toDateString()])
            ->whereHas('participant', fn ($q) => $q
                ->whereIn('lead_source', self::DIGITAL_SOURCES)
                ->whereHas('trip', $tripAktif))
            ->get();
        $moneyIn = (int) $payments->sum('amount');
        // Refund peserta digital yang terjadi bulan ini mengurangi uang masuk.
        $refunds = (int) Participant::whereIn('lead_source', self::DIGITAL_SOURCES)
            ->whereHas('trip', $tripAktif)
            ->whereBetween('refunded_at', [$start, $end])
            ->sum('refund_amount');
        $moneyInNet = $moneyIn - $refunds;

        $refundsBySource = Participant::whereIn('lead_source', self::DIGITAL_SOURCES)
            ->whereHas('trip', $tripAktif)
            ->whereBetween('refunded_at', [$start, $end])
            ->selectRaw('lead_source, coalesce(sum(refund_amount),0) as total')
            ->groupBy('lead_source')->pluck('total', 'lead_source');
        $perSource = collect(self::DIGITAL_SOURCES)->map(
            function (string $source) use ($participants, $payments, $refundsBySource) {
                $group = $participants->where('lead_source', $source);
                $gross = (int) $payments
                    ->filter(fn (Payment $p) => $p->participant?->lead_source === $source)
                    ->sum('amount');
                $sourceRefunds = (int) ($refundsBySource[$source] ?? 0);

                return [
                    'source' => $source,
                    'participants' => $group->count(),
                    'pax' => (int) $group->where('booking_status', '!=', 'refund')->sum('pax'),
                    // Net: konsisten dengan total digital_money_in.
                    'money_in' => $gross - $sourceRefunds,
                    'money_in_gross' => $gross,
                    'refunds' => $sourceRefunds,
                ];
            })->values();

        $best = $posted->sortByDesc('views')->first();

        return [
            'month' => $month,
            'month_label' => $start->translatedFormat('F Y'),
            'kpi' => ContentItem::kpiProgress($month),
            'contents_posted' => $posted->count(),
            'contents' => $posted,
            'per_platform' => $perPlatform,
            'views' => (int) $posted->sum('views'),
            'likes' => (int) $posted->sum('likes'),
            'comments' => (int) $posted->sum('comments'),
            'shares' => (int) $posted->sum('shares'),
            'saves' => (int) $posted->sum('saves'),
            'engagement' => (int) $posted->sum(fn (ContentItem $c) => $c->engagement()),
            'new_followers' => $newFollowers,
            'new_followers_from_contents' => $followersFromContents,
            'new_followers_manual' => $stat?->new_followers,
            'total_followers' => $stat?->total_followers,
            'monthly_notes' => $stat?->notes,
            'best_content' => $best,
            'digital_participants' => $participants->count(),
            'digital_pax' => (int) $participants->where('booking_status', '!=', 'refund')->sum('pax'),
            'digital_money_in' => $moneyInNet,
            'digital_refunds' => $refunds,
            'per_source' => $perSource,
        ];
    }

    /** Teks laporan siap salin/kirim ke Pak Rizal. */
    public static function text(array $r): string
    {
        $lines = [
            'LAPORAN DIGITAL MARKETING — BAROKAH TOUR INDONESIA',
            'Periode: '.$r['month_label'],
            '',
            'KONTEN',
            '- Konten terposting: '.$r['contents_posted'].' dari target '.$r['kpi']['target_min'].'–'.$r['kpi']['target_max'].' konten/bulan',
        ];
        foreach ($r['per_platform'] as $row) {
            if ($row['contents'] > 0) {
                $lines[] = '- '.$row['platform'].': '.$row['contents'].' konten, '.number_format($row['views'], 0, ',', '.').' views';
            }
        }
        $lines = array_merge($lines, [
            '',
            'PERFORMA (dari insight, diisi manual)',
            '- Total views: '.number_format($r['views'], 0, ',', '.'),
            '- Engagement: '.number_format($r['engagement'], 0, ',', '.')
                .' (like '.number_format($r['likes'], 0, ',', '.')
                .', komentar '.number_format($r['comments'], 0, ',', '.')
                .', share '.number_format($r['shares'], 0, ',', '.')
                .', save '.number_format($r['saves'], 0, ',', '.').')',
            '- Follower baru: '.number_format($r['new_followers'], 0, ',', '.'),
        ]);
        if ($r['total_followers']) {
            $lines[] = '- Total follower akhir bulan: '.number_format($r['total_followers'], 0, ',', '.');
        }
        if ($r['best_content']) {
            $lines[] = '- Konten terbaik: "'.$r['best_content']->title.'" ('.$r['best_content']->platform.', '
                .number_format($r['best_content']->views, 0, ',', '.').' views)';
        }
        $lines = array_merge($lines, [
            '',
            'HASIL DARI SUMBER DIGITAL (Instagram/TikTok/Facebook, dari manifest)',
            '- Peserta baru: '.$r['digital_participants'].' nama ('.$r['digital_pax'].' orang)',
            '- Uang masuk: '.Rupiah::format($r['digital_money_in']),
        ]);
        foreach ($r['per_source'] as $row) {
            if ($row['participants'] > 0 || $row['money_in'] > 0) {
                $lines[] = '- '.$row['source'].': '.$row['participants'].' nama ('.$row['pax'].' org), uang masuk '.Rupiah::format($row['money_in']);
            }
        }
        if ($r['monthly_notes']) {
            $lines[] = '';
            $lines[] = 'Catatan: '.$r['monthly_notes'];
        }

        return implode("\n", $lines);
    }
}
