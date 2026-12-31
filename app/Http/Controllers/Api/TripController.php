<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Participant;
use App\Models\Trip;
use App\Support\Idempotency;
use App\Support\ManifestRules;
use App\Support\ParticipantActions;
use App\Support\SecureImageUpload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TripController extends Controller
{
    use PresentsManifest;

    /**
     * GET /api/trips?page=&per_page=
     * Paginasi + agregat SQL (tanpa memuat semua peserta/pembayaran).
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = min(100, max(1, $request->integer('per_page', 50)));
        $trips = Trip::query()
            ->withCount('participants')
            ->addSelect(['trips.*'])
            ->selectSub(
                "select coalesce(sum(pax),0) from participants where trip_id = trips.id and deleted_at is null and coalesce(booking_status,'') <> 'refund'",
                'seats_taken'
            )
            ->selectSub(
                'select coalesce((select sum(payments.amount) from payments join participants on participants.id = payments.participant_id where participants.trip_id = trips.id and participants.deleted_at is null),0)'
                .' - coalesce((select sum(refund_amount) from participants where trip_id = trips.id and deleted_at is null),0)',
                'money_in'
            )
            ->selectSub(
                "select coalesce(sum(case when coalesce(p.booking_status,'') <> 'refund'"
                .' and coalesce(p.invoice_price_per_person, trips.price_per_person) * p.pax > (coalesce((select sum(amount) from payments where participant_id = p.id),0) - coalesce(p.refund_amount,0))'
                .' then coalesce(p.invoice_price_per_person, trips.price_per_person) * p.pax - (coalesce((select sum(amount) from payments where participant_id = p.id),0) - coalesce(p.refund_amount,0))'
                .' else 0 end),0) from participants p where p.trip_id = trips.id and p.deleted_at is null',
                'money_outstanding'
            )
            ->selectSub(
                'select coalesce(sum(coalesce(p.invoice_price_per_person, trips.price_per_person) * p.pax),0)'
                ." from participants p where p.trip_id = trips.id and p.deleted_at is null and coalesce(p.booking_status,'') <> 'refund'",
                'total_bill'
            )
            ->orderBy('departure_date')
            ->paginate($perPage);

        return response()->json([
            'data' => $trips->getCollection()->map(fn (Trip $trip) => $this->tripArray($trip))->values()->all(),
            'meta' => [
                'current_page' => $trips->currentPage(),
                'per_page' => $trips->perPage(),
                'total' => $trips->total(),
                'last_page' => $trips->lastPage(),
            ],
        ]);
    }

    /** POST /api/trips */
    public function store(Request $request): JsonResponse
    {
        return Idempotency::api($request, 'trip.store',
            function () use ($request) {
                $data = $request->validate([
                    'name' => ['required', 'string', 'max:255'],
                    'destination' => ['nullable', 'string', 'max:255'],
                    'departure_date' => ['required', 'date_format:Y-m-d', ManifestRules::strictDate()],
                    'price_per_person' => ['required', 'integer', 'min:0', 'max:100000000'],
                    'seat_quota' => ['nullable', 'integer', 'min:0', 'max:1000'],
                    'meeting_points' => ['nullable', 'string'],
                    'notes' => ['nullable', 'string'],
                    'photo' => SecureImageUpload::rules(5120),
                ]);
                $data['seat_quota'] = $data['seat_quota'] ?? 0;
                if ($request->hasFile('photo')) {
                    $data['photo_path'] = Trip::storePhoto($request->file('photo'));
                }
                unset($data['photo']);

                $trip = ParticipantActions::createTrip($data, ' lewat API');

                return response()->json(['data' => $this->tripArray($trip)], 201);
            });
    }

    /** PUT /api/trips/{trip} */
    public function update(Request $request, int $trip): JsonResponse
    {
        return Idempotency::api($request, 'trip.update.'.$trip,
            function () use ($request, $trip) {
                $trip = Trip::findOrFail($trip);
                $data = $request->validate([
                    'name' => ['sometimes', 'string', 'max:255'],
                    'destination' => ['sometimes', 'nullable', 'string', 'max:255'],
                    'departure_date' => ['sometimes', 'date_format:Y-m-d', ManifestRules::strictDate()],
                    'price_per_person' => ['sometimes', 'integer', 'min:0', 'max:100000000'],
                    'seat_quota' => ['sometimes', 'integer', 'min:0', 'max:1000'],
                    'meeting_points' => ['nullable', 'string'],
                    'notes' => ['nullable', 'string'],
                    'photo' => SecureImageUpload::rules(5120),
                    'remove_photo' => ['nullable', 'boolean'],
                ]);
                if ($request->hasFile('photo')) {
                    $data['photo_path'] = Trip::storePhoto($request->file('photo'));
                } elseif ($request->boolean('remove_photo')) {
                    $data['photo_path'] = null;
                }
                unset($data['photo'], $data['remove_photo']);
                $oldPhoto = $trip->photo_path;
                try {
                    $trip = ParticipantActions::updateTrip($trip, $data, ' lewat API');
                } catch (\Throwable $e) {
                    ParticipantActions::discardTripPhotoIfUnreferenced($data['photo_path'] ?? null);
                    throw $e;
                }
                if ($oldPhoto && array_key_exists('photo_path', $data) && $data['photo_path'] !== $oldPhoto) {
                    ParticipantActions::discardTripPhotoIfUnreferenced($oldPhoto);
                }

                return response()->json(['data' => $this->tripArray($trip->fresh())]);
            });
    }

    /** POST /api/trips/{trip}/photo — upload/ganti foto trip (multipart, field photo). */
    public function storePhoto(Request $request, int $trip): JsonResponse
    {
        return Idempotency::api($request, 'trip.photo.store.'.$trip,
            function () use ($request, $trip) {
                $trip = Trip::findOrFail($trip);
                $request->validate([
                    'photo' => ['required', ...array_values(array_diff(SecureImageUpload::rules(5120), ['nullable']))],
                ]);
                $replacement = Trip::storePhoto($request->file('photo'));
                try {
                    $trip = DB::transaction(function () use ($trip, $replacement) {
                        $locked = Trip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
                        $old = $locked->photo_path;
                        $locked->update(['photo_path' => $replacement]);
                        AuditLog::record('trip.photo_updated', 'Foto trip "'.$locked->name.'" diperbarui lewat API.', $locked, strict: true);
                        DB::afterCommit(fn () => ParticipantActions::discardTripPhotoIfUnreferenced($old));

                        return $locked;
                    });
                } catch (\Throwable $e) {
                    ParticipantActions::discardTripPhotoIfUnreferenced($replacement);
                    throw $e;
                }

                return response()->json(['data' => $this->tripArray($trip->fresh())]);
            });
    }

    /** DELETE /api/trips/{trip}/photo — hapus foto trip. */
    public function destroyPhoto(Request $request, int $trip): JsonResponse
    {
        return Idempotency::api($request, 'trip.photo.destroy.'.$trip,
            function () use ($trip) {
                $trip = Trip::findOrFail($trip);
                $trip = DB::transaction(function () use ($trip) {
                    $locked = Trip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
                    $old = $locked->photo_path;
                    $locked->update(['photo_path' => null]);
                    AuditLog::record('trip.photo_deleted', 'Foto trip "'.$locked->name.'" dihapus lewat API.', $locked, strict: true);
                    DB::afterCommit(fn () => ParticipantActions::discardTripPhotoIfUnreferenced($old));

                    return $locked;
                });

                return response()->json(['data' => $this->tripArray($trip->fresh())]);
            });
    }

    /** DELETE /api/trips/{trip} — soft-delete ke Sampah. */
    public function destroy(Request $request, int $trip): JsonResponse
    {
        return Idempotency::api($request, 'trip.destroy.'.$trip,
            function () use ($trip) {
                $trip = Trip::findOrFail($trip);
                $deleted = [
                    'id' => $trip->id,
                    'name' => $trip->name,
                    'departure_date' => $trip->departure_date->toDateString(),
                    'participants_count' => $trip->participants()->count(),
                ];
                ParticipantActions::deleteTrip($trip, ' lewat API');

                return response()->json([
                    'data' => $deleted,
                    'message' => 'Trip dihapus (masuk Sampah, bisa dipulihkan).',
                ]);
            });
    }

    /**
     * GET /api/trips/{trip}/participants?page=&per_page=
     * Paginasi; GET ini TIDAK menerbitkan invoice peserta.
     */
    public function participants(Request $request, Trip $trip): JsonResponse
    {
        $perPage = min(500, max(1, $request->integer('per_page', 100)));
        $participants = $trip->participants()
            ->with('payments', 'notes', 'seatAssignments', 'invoiceSignerProfile')
            ->orderBy('id')
            ->paginate($perPage);
        $participants->getCollection()->each(fn (Participant $p) => $p->setRelation('trip', $trip));

        return response()->json([
            'trip' => $this->tripArray($trip),
            'data' => $participants->getCollection()
                ->map(fn (Participant $p) => $this->participantArray($p))
                ->values()->all(),
            'meta' => [
                'current_page' => $participants->currentPage(),
                'per_page' => $participants->perPage(),
                'total' => $participants->total(),
                'last_page' => $participants->lastPage(),
            ],
        ]);
    }

    /** POST /api/trips/{trip}/participants */
    public function storeParticipant(Request $request, int $trip): JsonResponse
    {
        return Idempotency::api($request, 'participant.store.'.$trip,
            function () use ($request, $trip) {
                $trip = Trip::findOrFail($trip);
                $data = $request->validate(ManifestRules::participantRules());
                $participant = ParticipantActions::createParticipant($trip, $data, ' lewat API');
                $participant->load('trip', 'payments');

                return response()->json(['data' => $this->participantArray($participant)], 201);
            });
    }
}
