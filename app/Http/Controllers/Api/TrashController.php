<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Participant;
use App\Models\Trip;
use App\Support\ParticipantActions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** API Sampah untuk Flutter: daftar, pulihkan, hapus permanen. */
class TrashController extends Controller
{
    use PresentsManifest;

    /** GET /api/trash */
    public function index(Request $request): JsonResponse
    {
        $perPage = min(100, max(1, $request->integer('per_page', 50)));
        $trips = Trip::onlyTrashed()->latest('deleted_at')->paginate($perPage);
        $participants = Participant::onlyTrashed()
            ->with(['trip' => fn ($q) => $q->withTrashed()])
            ->latest('deleted_at')->paginate($perPage);

        return response()->json([
            'data' => [
                'trips' => $trips->getCollection()->map(fn (Trip $t) => [
                    'id' => $t->id, 'name' => $t->name,
                    'departure_date' => $t->departure_date->toDateString(),
                    'deleted_at' => $t->deleted_at?->toIso8601String(),
                ])->values()->all(),
                'participants' => $participants->getCollection()->map(fn (Participant $p) => [
                    'id' => $p->id, 'trip_id' => $p->trip_id,
                    'trip_name' => $p->trip?->name, 'name' => $p->name,
                    'pax' => (int) $p->pax,
                    'deleted_at' => $p->deleted_at?->toIso8601String(),
                ])->values()->all(),
            ],
            'meta' => [
                'trips_total' => $trips->total(),
                'participants_total' => $participants->total(),
                'per_page' => $perPage,
            ],
            'message' => 'Isi Sampah (soft-delete).',
        ]);
    }

    public function restoreTrip(int $trip): JsonResponse
    {
        $restored = ParticipantActions::restoreTrip($trip, ' lewat API');

        return response()->json([
            'data' => $this->tripArray($restored),
            'message' => 'Trip "'.$restored->name.'" dipulihkan dari Sampah.',
        ]);
    }

    public function forceDeleteTrip(int $trip): JsonResponse
    {
        ParticipantActions::forceDeleteTrip($trip, ' lewat API');

        return response()->json(['message' => 'Trip beserta manifestnya dihapus permanen.']);
    }

    public function restoreParticipant(int $participant): JsonResponse
    {
        $restored = ParticipantActions::restoreParticipant($participant, ' lewat API');
        $restored->load('trip', 'payments');

        return response()->json([
            'data' => $this->participantArray($restored),
            'message' => 'Peserta '.$restored->name.' dipulihkan dari Sampah.',
        ]);
    }

    public function forceDeleteParticipant(int $participant): JsonResponse
    {
        ParticipantActions::forceDeleteParticipant($participant, ' lewat API');

        return response()->json(['message' => 'Peserta dihapus permanen.']);
    }
}
