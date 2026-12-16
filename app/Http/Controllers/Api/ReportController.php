<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Participant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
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
}
