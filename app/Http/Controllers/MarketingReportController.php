<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\MarketingMonthlyStat;
use App\Support\Csv;
use App\Support\MarketingReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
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
            'prevMonth' => Carbon::createFromFormat('!Y-m', $month)->subMonth()->format('Y-m'),
            'nextMonth' => Carbon::createFromFormat('!Y-m', $month)->addMonth()->format('Y-m'),
        ]);
    }

    /** Isi total follower baru / total follower akhir bulan secara manual. */
    public function updateStat(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'new_followers' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'total_followers' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'notes' => ['nullable', 'string', 'max:10000'],
        ]);

        $stat = MarketingMonthlyStat::firstOrNew(['month' => $data['month']]);
        foreach (['new_followers', 'total_followers', 'notes'] as $field) {
            if (array_key_exists($field, $data)) {
                $stat->{$field} = $data[$field];
            }
        }
        $stat->save();

        AuditLog::record('marketing.stat_updated', 'Statistik follower '.$data['month'].' diperbarui.', $stat, strict: true);

        return redirect()->route('marketing.report', ['month' => $data['month']])
            ->with('success', 'Angka follower bulan ini tersimpan, laporan diperbarui.');
    }

    public function csv(Request $request): StreamedResponse
    {
        $month = MarketingController::validMonth($request->query('month'));
        AuditLog::record('marketing.report_exported', 'Laporan marketing '.$month.' diexport CSV.');
        $r = MarketingReport::build($month);

        return response()->streamDownload(function () use ($r) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM supaya Excel membaca UTF-8
            Csv::put($out, ['Laporan Digital Marketing Barokah Tour Indonesia', $r['month_label']]);
            Csv::put($out, []);
            Csv::put($out, ['Ringkasan', 'Nilai']);
            Csv::put($out, ['Konten terposting', $r['contents_posted']]);
            Csv::put($out, ['Target KPI konten', $r['kpi']['target_min'].'-'.$r['kpi']['target_max']]);
            Csv::put($out, ['Total views', $r['views']]);
            Csv::put($out, ['Engagement (like+komentar+share+save)', $r['engagement']]);
            Csv::put($out, ['Like', $r['likes']]);
            Csv::put($out, ['Komentar', $r['comments']]);
            Csv::put($out, ['Share', $r['shares']]);
            Csv::put($out, ['Save', $r['saves']]);
            Csv::put($out, ['Follower baru', $r['new_followers']]);
            Csv::put($out, ['Total follower akhir bulan', $r['total_followers'] ?? '']);
            Csv::put($out, ['Peserta baru sumber digital (nama)', $r['digital_participants']]);
            Csv::put($out, ['Peserta baru sumber digital (orang)', $r['digital_pax']]);
            Csv::put($out, ['Uang masuk sumber digital', $r['digital_money_in']]);
            Csv::put($out, []);
            Csv::put($out, ['Per platform', 'Konten', 'Views', 'Engagement', 'Follower baru']);
            foreach ($r['per_platform'] as $row) {
                Csv::put($out, [$row['platform'], $row['contents'], $row['views'], $row['engagement'], $row['new_followers']]);
            }
            Csv::put($out, []);
            Csv::put($out, ['Per sumber digital', 'Peserta (nama)', 'Orang', 'Uang masuk']);
            foreach ($r['per_source'] as $row) {
                Csv::put($out, [$row['source'], $row['participants'], $row['pax'], $row['money_in']]);
            }
            Csv::put($out, []);
            Csv::put($out, ['Konten terposting', 'Platform', 'Format', 'Tanggal', 'Views', 'Like', 'Komentar', 'Share', 'Save', 'Follower baru', 'Link']);
            foreach ($r['contents'] as $c) {
                Csv::put($out, [
                    $c->title, $c->platform, $c->format,
                    $c->posted_at?->format('Y-m-d H:i'),
                    $c->views, $c->likes, $c->comments, $c->shares, $c->saves,
                    $c->new_followers, $c->post_url,
                ]);
            }
            fclose($out);
        }, 'laporan-marketing-'.$month.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
