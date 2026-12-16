<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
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
            'photo' => \App\Support\SecureImageUpload::rules(5120),
        ]);
        $data['seat_quota'] = $data['seat_quota'] ?? 0;
        if ($request->hasFile('photo')) {
            $data['photo_path'] = Trip::storePhoto($request->file('photo'));
        }
        unset($data['photo']);

        $trip = Trip::create($data);

        return response()->json(['data' => $this->tripArray($trip)], 201);
    }

    /** PUT /api/trips/{trip} — edit trip + ganti/hapus foto event. */
    public function update(Request $request, Trip $trip): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'departure_date' => ['sometimes', 'date'],
            'price_per_person' => ['sometimes', 'integer', 'min:0'],
            'seat_quota' => ['sometimes', 'integer', 'min:0'],
            'meeting_points' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'photo' => \App\Support\SecureImageUpload::rules(5120),
            'remove_photo' => ['nullable', 'boolean'],
        ]);
        if ($request->hasFile('photo')) {
            $trip->deletePhotoFile();
            $data['photo_path'] = Trip::storePhoto($request->file('photo'));
        } elseif ($request->boolean('remove_photo')) {
            $trip->deletePhotoFile();
            $data['photo_path'] = null;
        }
        unset($data['photo'], $data['remove_photo']);
        $trip->update($data);

        return response()->json(['data' => $this->tripArray($trip->fresh())]);
    }

    /**
     * DELETE /api/trips/{trip}
     * Sama seperti web: trip beserta manifestnya (peserta, pembayaran,
     * denah duduk — cascade FK) dan file foto event dihapus permanen.
     */
    public function destroy(Trip $trip): JsonResponse
    {
        $deleted = [
            'id' => $trip->id,
            'name' => $trip->name,
            'departure_date' => $trip->departure_date->toDateString(),
            'participants_count' => $trip->participants()->count(),
        ];
        AuditLog::record('trip.deleted',
            'Trip "'.$trip->name.'" ('.$deleted['participants_count'].' peserta) beserta manifestnya dihapus lewat API.',
            $trip);
        $trip->deletePhotoFile();
        $trip->delete();

        return response()->json([
            'data' => $deleted,
            'message' => 'Trip beserta manifestnya dihapus.',
        ]);
    }

    /** GET /api/trips/{trip}/participants */
    public function participants(Trip $trip): JsonResponse
    {
        $trip->load('participants.payments', 'participants.trip', 'participants.notes');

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
