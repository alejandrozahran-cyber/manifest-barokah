<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Participant;
use App\Models\Trip;
use App\Support\Idempotency;
use App\Support\ManifestRules;
use App\Support\ParticipantActions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
                "select coalesce(sum(coalesce(p.invoice_price_per_person, trips.price_per_person) * p.pax),0)"
                ." from participants p where p.trip_id = trips.id and p.deleted_at is null and coalesce(p.booking_status,'') <> 'refund'",
                'total_bill'
            )
            ->orderBy('departure_date')
            ->paginate($perPage);

        // Hanya sertakan trip lengkap yang muat dalam anggaran halaman.
        // Trip besar tetap menggunakan endpoint peserta berpaginasi.
        $rows = $trips->getCollection();
        $participants = collect();
        $included = [];
        if ($request->boolean('include_participants')) {
            $remaining = 200;
            foreach ($rows->sortBy('participants_count') as $trip) {
                if ($trip->participants_count <= $remaining) {
                    $included[$trip->id] = true;
                    $remaining -= $trip->participants_count;
                }
            }
            $participants = Participant::query()->whereIn('trip_id', array_keys($included))
                ->with('payments', 'notes', 'seatAssignments', 'invoiceSignerProfile')
                ->orderBy('id')->limit(201)->get()->groupBy('trip_id');
        }

        return response()->json([
            'data' => $rows->map(function (Trip $trip) use ($included, $participants) {
                $row = $this->tripArray($trip);
                $group = $participants->get($trip->id, collect());
                if (isset($included[$trip->id]) && $group->count() === (int) $trip->participants_count) {
                    $row['participants'] = $group->map(fn (Participant $p) =>
                        $this->participantArray($p->setRelation('trip', $trip)))->values()->all();
                }

                return $row;
            })->values()->all(),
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
                    'photo' => \App\Support\SecureImageUpload::rules(5120),
                ]);
                $data['seat_quota'] = $data['seat_quota'] ?? 0;
                if ($request->hasFile('photo')) {
                    $data['photo_path'] = Trip::storePhoto($request->file('photo'));
                }
                unset($data['photo']);

                $trip = Trip::create($data);
                AuditLog::record('trip.created', 'Trip "'.$trip->name.'" dibuat lewat API.', $trip, strict: true);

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
                    'photo' => \App\Support\SecureImageUpload::rules(5120),
                    'remove_photo' => ['nullable', 'boolean'],
                ]);
                if ($request->hasFile('photo')) {
                    $data['photo_path'] = Trip::storePhoto($request->file('photo'));
                } elseif ($request->boolean('remove_photo')) {
                    $data['photo_path'] = null;
                }
                unset($data['photo'], $data['remove_photo']);
                $oldPhoto = $trip->photo_path;
                $trip = ParticipantActions::updateTrip($trip, $data, ' lewat API');
                if (($data['photo_path'] ?? $oldPhoto) !== $oldPhoto && $oldPhoto
                    && str_starts_with($oldPhoto, 'images/trips/')) {
                    @unlink(public_path($oldPhoto));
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
                    'photo' => ['required', ...array_values(array_diff(\App\Support\SecureImageUpload::rules(5120), ['nullable']))],
                ]);
                $oldPhoto = $trip->photo_path;
                $trip->update(['photo_path' => Trip::storePhoto($request->file('photo'))]);
                $trip->deletePhotoFile($oldPhoto);
                AuditLog::record('trip.photo_updated', 'Foto trip "'.$trip->name.'" diperbarui lewat API.', $trip, strict: true);

                return response()->json(['data' => $this->tripArray($trip->fresh())]);
            });
    }

    /** DELETE /api/trips/{trip}/photo — hapus foto trip. */
    public function destroyPhoto(Request $request, int $trip): JsonResponse
    {
        return Idempotency::api($request, 'trip.photo.destroy.'.$trip,
            function () use ($trip) {
                $trip = Trip::findOrFail($trip);
                $trip->deletePhotoFile();
                $trip->update(['photo_path' => null]);
                AuditLog::record('trip.photo_deleted', 'Foto trip "'.$trip->name.'" dihapus lewat API.', $trip, strict: true);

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
