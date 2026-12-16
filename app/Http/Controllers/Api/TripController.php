<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Participant;
use App\Models\Trip;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TripController extends Controller
{
    use PresentsManifest;

    /** GET /api/trips */
    public function index(): JsonResponse
    {
        $trips = Trip::with('participants.payments')
            ->orderBy('departure_date')
            ->get();

        return response()->json([
            'data' => $trips->map(fn (Trip $trip) => $this->tripArray($trip))->values(),
        ]);
    }

    /** POST /api/trips */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'departure_date' => ['required', 'date'],
            'price_per_person' => ['required', 'integer', 'min:0'],
            'seat_quota' => ['nullable', 'integer', 'min:0'],
            'meeting_points' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ]);
        $data['seat_quota'] = $data['seat_quota'] ?? 0;

        $trip = Trip::create($data);

        return response()->json(['data' => $this->tripArray($trip)], 201);
    }

    /** GET /api/trips/{trip}/participants */
    public function participants(Trip $trip): JsonResponse
    {
        $trip->load('participants.payments', 'participants.trip');

        return response()->json([
            'trip' => $this->tripArray($trip),
            'data' => $trip->participants
                ->map(fn (Participant $p) => $this->participantArray($p))
                ->values(),
        ]);
    }

    /** POST /api/trips/{trip}/participants */
    public function storeParticipant(Request $request, Trip $trip): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'whatsapp' => ['required', 'string', 'max:30'],
            'pax' => ['required', 'integer', 'min:1'],
            'meeting_point' => ['nullable', 'string', 'max:255'],
            'lead_source' => ['nullable', Rule::in(Participant::LEAD_SOURCES)],
        ]);
        $data['lead_source'] = $data['lead_source'] ?? 'Lainnya';

        $participant = $trip->participants()->create($data);

        return response()->json(['data' => $this->participantArray($participant)], 201);
    }
}
