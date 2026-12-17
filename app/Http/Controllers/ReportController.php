<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Trip;
use App\Support\TripReport;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function show(Trip $trip): View
    {
        $trip->load('participants.payments');
        return view('trips.report', [
            'trip' => $trip,
            'reportText' => TripReport::text($trip),
        ]);
    }

    public function csv(Trip $trip): StreamedResponse
    {
        AuditLog::record('manifest.exported', 'Manifest trip "'.$trip->name.'" diexport CSV.', $trip);
        $trip->load('participants.payments');
        $filename = 'manifest-'.str($trip->name)->slug().'-'.$trip->departure_date->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($trip) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM supaya Excel membaca UTF-8
            \App\Support\Csv::put($out, ['Nama', 'WhatsApp', 'Jumlah Orang', 'Meeting Point', 'Sumber Lead', 'Total Tagihan', 'Terbayar', 'Refund', 'Sisa', 'Status']);
            foreach ($trip->participants as $p) {
                \App\Support\Csv::put($out, [
                    $p->name, $p->whatsapp, $p->pax, $p->meeting_point, $p->lead_source,
                    $p->totalDue(), $p->totalPaid(), $p->refund_amount, $p->balance(), $p->status(),
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
