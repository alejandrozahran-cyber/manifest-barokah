<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Participant;
use App\Models\Trip;
use App\Support\TripReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    use PresentsManifest;

    /**
     * GET /api/reports/lead-sources[?trip_id=...]
     * Semua sumber lead selalu tampil (termasuk yang masih 0) supaya
     * tampilan Flutter stabil.
     */
    public function leadSources(Request $request): JsonResponse
    {
        $data = $request->validate([
            'trip_id' => ['nullable', 'integer', 'exists:trips,id'],
        ]);

        $participants = Participant::with('payments')
            ->when($data['trip_id'] ?? null, fn ($q, $tripId) => $q->where('trip_id', $tripId))
            ->get();

        $rows = collect(Participant::LEAD_SOURCES)->map(function (string $source) use ($participants) {
            $group = $participants->where('lead_source', $source);

            return [
                'source' => $source,
                'participants_count' => $group->count(),
                'pax' => (int) $group->where('booking_status', '!=', 'refund')->sum('pax'),
                'money_in' => (int) $group->sum(fn (Participant $p) => $p->netPaid()),
            ];
        })->values();

        return response()->json([
            'trip_id' => $data['trip_id'] ?? null,
            'data' => $rows,
        ]);
    }

    /**
     * GET /api/trips/{trip}/report
     * Laporan lengkap satu trip, setara halaman Laporan web:
     * ringkasan peserta/pax/uang, hitungan per status, per sumber lead,
     * rincian peserta, dan report_text siap salin/kirim WA (teks yang
     * sama persis dengan web, dari App\Support\TripReport).
     * Membuka laporan TIDAK menerbitkan invoice peserta.
     */
    public function show(Trip $trip): JsonResponse
    {
        return response()->json([
            'data' => $this->reportData($trip),
            'message' => 'Laporan trip '.$trip->name.'.',
        ]);
    }

    /**
     * GET /api/trips/{trip}/manifest.csv
     * Export CSV manifest, kolom & nama file sama persis export web
     * (termasuk BOM UTF-8 dan proteksi formula-injection App\Support\Csv).
     */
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

    /**
     * GET /api/trips/{trip}/manifest.json
     * Alternatif JSON dari export CSV: isi sama dengan laporan lengkap.
     */
    public function manifestJson(Trip $trip): JsonResponse
    {
        return response()->json([
            'data' => $this->reportData($trip),
            'message' => 'Export manifest trip '.$trip->name.'.',
        ]);
    }

    private function reportData(Trip $trip): array
    {
        $trip->load('participants.payments', 'participants.seatAssignments');
        $participants = $trip->participants;
        $active = $participants->where('booking_status', '!=', 'refund');

        $statusCounts = collect(['Belum DP', 'Sudah DP', 'Lunas', 'Refund'])
            ->mapWithKeys(fn (string $status) => [
                $status => $participants->filter(fn (Participant $p) => $p->status() === $status)->count(),
            ])->all();

        return [
            'trip' => $this->tripArray($trip),
            'summary' => [
                'participants_count' => $participants->count(),
                'active_participants_count' => $active->count(),
                'refund_participants_count' => $participants->count() - $active->count(),
                'pax' => $trip->seatsTaken(),
                'pax_total' => (int) $participants->sum('pax'),
                'seat_quota' => (int) $trip->seat_quota,
                'seats_taken' => $trip->seatsTaken(),
                'seats_left' => $trip->seatsLeft(),
                'total_bill' => $trip->totalBill(),
                'gross_paid' => (int) $participants->sum(fn (Participant $p) => $p->totalPaid()),
                'refund_total' => (int) $participants->sum('refund_amount'),
                'money_in' => $trip->moneyIn(),
                'money_outstanding' => $trip->moneyOutstanding(),
                'checked_in_count' => $participants->whereNotNull('checked_in_at')->count(),
                'not_checked_in_count' => $active->whereNull('checked_in_at')->count(),
            ],
            'status_counts' => $statusCounts,
            'lead_sources' => collect(Participant::LEAD_SOURCES)->map(function (string $source) use ($participants) {
                $group = $participants->where('lead_source', $source);

                return [
                    'source' => $source,
                    'participants_count' => $group->count(),
                    'pax' => (int) $group->where('booking_status', '!=', 'refund')->sum('pax'),
                    'money_in' => (int) $group->sum(fn (Participant $p) => $p->netPaid()),
                ];
            })->values()->all(),
            'participants' => $participants->map(fn (Participant $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'whatsapp' => $p->whatsapp,
                'pax' => (int) $p->pax,
                'meeting_point' => $p->meeting_point,
                'lead_source' => $p->lead_source,
                'booking_status' => $p->booking_status,
                'status' => $p->status(),
                'total_due' => $p->totalDue(),
                'total_paid' => $p->totalPaid(),
                'refund_amount' => (int) $p->refund_amount,
                'balance' => $p->balance(),
                'checked_in_at' => $p->checked_in_at?->toIso8601String(),
                'seat_numbers' => $p->seatNumbers(),
            ])->values()->all(),
            'report_text' => TripReport::text($trip),
        ];
    }
}
