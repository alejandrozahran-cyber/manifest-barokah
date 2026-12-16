<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use App\Models\Trip;
use App\Support\Rupiah;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function show(Trip $trip): View
    {
        $trip->load('participants.payments');
        return view('trips.report', [
            'trip' => $trip,
            'reportText' => $this->reportText($trip),
        ]);
    }

    public function csv(Trip $trip): StreamedResponse
    {
        $trip->load('participants.payments');
        $filename = 'manifest-'.str($trip->name)->slug().'-'.$trip->departure_date->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($trip) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM supaya Excel membaca UTF-8
            \App\Support\Csv::put($out, ['Nama', 'WhatsApp', 'Jumlah Orang', 'Meeting Point', 'Sumber Lead', 'Check-in', 'Total Tagihan', 'Terbayar', 'Refund', 'Sisa', 'Status']);
            foreach ($trip->participants as $p) {
                \App\Support\Csv::put($out, [
                    $p->name, $p->whatsapp, $p->pax, $p->meeting_point, $p->lead_source, $p->checked_in_at ? 'Sudah' : 'Belum',
                    $p->totalDue(), $p->totalPaid(), $p->refund_amount, $p->balance(), $p->status(),
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function reportText(Trip $trip): string
    {
        $lines = [
            'LAPORAN BAROKAH MANIFEST — BAROKAH TOUR INDONESIA',
            $trip->name.' • '.$trip->departure_date->translatedFormat('l, d F Y'),
            'Harga: '.Rupiah::format($trip->price_per_person).'/orang',
            '',
            'Peserta terdaftar: '.$trip->participants->count().' nama ('.$trip->seatsTaken().' orang)',
            'Kuota kursi: '.$trip->seat_quota.' • Sisa kursi: '.$trip->seatsLeft(),
            'Total tagihan: '.Rupiah::format($trip->totalBill()),
            'Uang masuk: '.Rupiah::format($trip->moneyIn()),
            'Belum lunas: '.Rupiah::format($trip->moneyOutstanding()),
            '',
            'Per sumber lead:',
        ];
        foreach (Participant::LEAD_SOURCES as $source) {
            $group = $trip->participants->where('lead_source', $source);
            if ($group->isEmpty()) continue;
            $lines[] = '- '.$source.': '.$group->count().' nama ('.$group->where('booking_status','!=','refund')->sum('pax').' org), uang masuk '.Rupiah::format($group->sum(fn ($p) => $p->netPaid()));
        }
        $lines = array_merge($lines, [
            '',
            'Check-in hari H: '.$trip->participants->whereNotNull('checked_in_at')->count().' sudah hadir, '.$trip->participants->whereNull('checked_in_at')->where('booking_status','!=','refund')->count().' belum datang',
            '',
            'Rincian peserta:',
        ]);

        foreach ($trip->participants as $i => $p) {
            $lines[] = ($i + 1).'. '.$p->name.' ('.$p->pax.' org) — '.$p->status()
                .($p->balance() > 0 ? ', sisa '.Rupiah::format($p->balance()) : '');
        }

        if ($trip->participants->isEmpty()) {
            $lines[] = '(belum ada peserta)';
        }

        return implode("\n", $lines);
    }
}
