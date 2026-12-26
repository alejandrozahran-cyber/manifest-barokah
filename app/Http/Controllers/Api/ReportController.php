<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Participant;
use App\Models\ParticipantHistory;
use App\Models\Trip;
use App\Support\TripReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
            'trip_id' => ['nullable', 'integer', Rule::exists('trips', 'id')->whereNull('deleted_at')],
        ]);

        // Agregat SQL per sumber lead (tanpa memuat semua pembayaran).
        // Peserta trip soft-deleted tidak dihitung (relasi trip
        // withTrashed, jadi deleted_at disaring eksplisit); subquery
        // pembayaran di bawah ikut tersaring lewat peserta ini.
        $aggregates = Participant::query()
            ->whereHas('trip', fn ($q) => $q->whereNull('trips.deleted_at'))
            ->when($data['trip_id'] ?? null, fn ($q, $tripId) => $q->where('trip_id', $tripId))
            ->groupBy('lead_source')
            ->selectRaw('lead_source, count(*) as participants_count')
            ->selectRaw("coalesce(sum(case when coalesce(booking_status,'') <> 'refund' then pax else 0 end),0) as pax")
            ->selectRaw('coalesce(sum((select coalesce(sum(amount),0) from payments where payments.participant_id = participants.id) - refund_amount),0) as money_in')
            ->get()->keyBy('lead_source');

        $rows = collect(Participant::LEAD_SOURCES)->map(function (string $source) use ($aggregates) {
            $row = $aggregates->get($source);

            return [
                'source' => $source,
                'participants_count' => (int) ($row->participants_count ?? 0),
                'pax' => (int) ($row->pax ?? 0),
                'money_in' => (int) ($row->money_in ?? 0),
            ];
        })->values();

        return response()->json([
            'trip_id' => $data['trip_id'] ?? null,
            'data' => $rows,
        ]);
    }

    /**
     * GET /api/reports/refund-reschedule?limit=
     * Riwayat refund & reschedule terbaru (dari participant_histories),
     * termasuk peserta yang kini di Sampah agar riwayat tidak hilang.
     */
    public function refundReschedule(Request $request): JsonResponse
    {
        $limit = min(200, max(1, $request->integer('limit', 50)));
        $rows = ParticipantHistory::query()
            ->with([
                'participant' => fn ($q) => $q->withTrashed(),
                'fromTrip' => fn ($q) => $q->withTrashed(),
                'toTrip' => fn ($q) => $q->withTrashed(),
            ])
            ->whereIn('type', ['refund', 'reschedule'])
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (ParticipantHistory $h) => [
                'id' => $h->id,
                'participant_id' => $h->participant_id,
                'participant_name' => $h->participant?->name,
                'type' => $h->type,
                'amount' => (int) $h->amount,
                'note' => $h->note,
                'from_trip_id' => $h->from_trip_id,
                'from_trip' => $h->fromTrip?->name,
                'to_trip_id' => $h->to_trip_id,
                'to_trip' => $h->toTrip?->name,
                'created_at' => $h->created_at?->toIso8601String(),
            ])->values()->all();

        return response()->json(['data' => $rows]);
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
        AuditLog::record('manifest.exported', 'Manifest trip "'.$trip->name.'" diexport CSV lewat API.', $trip);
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

    /**
     * GET /api/trips/{trip}/manifest.json
     * Alternatif JSON dari export CSV: isi sama dengan laporan lengkap.
     */
    public function manifestJson(Trip $trip): JsonResponse
    {
        AuditLog::record('manifest.exported', 'Manifest trip "'.$trip->name.'" diexport JSON lewat API.', $trip);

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
                'net_paid' => $p->netPaid(),
                'refund_amount' => (int) $p->refund_amount,
                'balance' => $p->balance(),
                'seat_numbers' => $p->seatNumbers(),
                'seat_number_list' => $p->seatNumberList(),
            ])->values()->all(),
            'report_text' => TripReport::text($trip),
        ];
    }
}
