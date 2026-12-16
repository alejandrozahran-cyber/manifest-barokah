<?php

namespace App\Http\Controllers;

use App\Models\MarketingMonthlyStat;
use App\Support\MarketingReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Laporan bulanan digital marketing buat Pak Rizal (layar, cetak/PDF, CSV). */
class MarketingReportController extends Controller
{
    public function show(Request $request): View
    {
        $month = MarketingController::validMonth($request->query('month'));
        $report = MarketingReport::build($month);

        return view('marketing.report', [
            'report' => $report,
            'reportText' => MarketingReport::text($report),
            'stat' => MarketingMonthlyStat::forMonth($month),
            'prevMonth' => \Illuminate\Support\Carbon::createFromFormat('Y-m', $month)->subMonth()->format('Y-m'),
            'nextMonth' => \Illuminate\Support\Carbon::createFromFormat('Y-m', $month)->addMonth()->format('Y-m'),
        ]);
    }

    /** Isi total follower baru / total follower akhir bulan secara manual. */
    public function updateStat(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'new_followers' => ['nullable', 'integer', 'min:0'],
            'total_followers' => ['nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string'],
        ]);

        MarketingMonthlyStat::updateOrCreate(
            ['month' => $data['month']],
            [
                'new_followers' => $data['new_followers'] ?? null,
                'total_followers' => $data['total_followers'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]
        );

        return redirect()->route('marketing.report', ['month' => $data['month']])
            ->with('success', 'Angka follower bulan ini tersimpan, laporan diperbarui.');
    }

    public function csv(Request $request): StreamedResponse
    {
        $month = MarketingController::validMonth($request->query('month'));
        $r = MarketingReport::build($month);

        return response()->streamDownload(function () use ($r) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM supaya Excel membaca UTF-8
            fputcsv($out, ['Laporan Digital Marketing Barokah Tour Indonesia', $r['month_label']]);
            fputcsv($out, []);
            fputcsv($out, ['Ringkasan', 'Nilai']);
            fputcsv($out, ['Konten terposting', $r['contents_posted']]);
            fputcsv($out, ['Target KPI konten', $r['kpi']['target_min'].'-'.$r['kpi']['target_max']]);
            fputcsv($out, ['Total views', $r['views']]);
            fputcsv($out, ['Engagement (like+komentar+share+save)', $r['engagement']]);
            fputcsv($out, ['Like', $r['likes']]);
            fputcsv($out, ['Komentar', $r['comments']]);
            fputcsv($out, ['Share', $r['shares']]);
            fputcsv($out, ['Save', $r['saves']]);
            fputcsv($out, ['Follower baru', $r['new_followers']]);
            fputcsv($out, ['Total follower akhir bulan', $r['total_followers'] ?? '']);
            fputcsv($out, ['Peserta baru sumber digital (nama)', $r['digital_participants']]);
            fputcsv($out, ['Peserta baru sumber digital (orang)', $r['digital_pax']]);
            fputcsv($out, ['Uang masuk sumber digital', $r['digital_money_in']]);
            fputcsv($out, []);
            fputcsv($out, ['Per platform', 'Konten', 'Views', 'Engagement', 'Follower baru']);
            foreach ($r['per_platform'] as $row) {
                fputcsv($out, [$row['platform'], $row['contents'], $row['views'], $row['engagement'], $row['new_followers']]);
            }
            fputcsv($out, []);
            fputcsv($out, ['Per sumber digital', 'Peserta (nama)', 'Orang', 'Uang masuk']);
            foreach ($r['per_source'] as $row) {
                fputcsv($out, [$row['source'], $row['participants'], $row['pax'], $row['money_in']]);
            }
            fputcsv($out, []);
            fputcsv($out, ['Konten terposting', 'Platform', 'Format', 'Tanggal', 'Views', 'Like', 'Komentar', 'Share', 'Save', 'Follower baru', 'Link']);
            foreach ($r['contents'] as $c) {
                fputcsv($out, [
                    $c->title, $c->platform, $c->format,
                    $c->posted_at?->format('Y-m-d H:i'),
                    $c->views, $c->likes, $c->comments, $c->shares, $c->saves,
                    $c->new_followers, $c->post_url,
                ]);
            }
            fclose($out);
        }, 'laporan-marketing-'.$month.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
