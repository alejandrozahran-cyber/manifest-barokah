<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\TourLeaderController as WebTourLeaderController;
use App\Models\SosAlert;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Pantau Lapangan untuk aplikasi Flutter.
 *
 * Baca (data): role monitor — owner + Admin (operasional) +
 * marketing. Kelola (SOS ack/resolve, penugasan, buat akun,
 * profil tour leader): owner + Admin saja; marketing
 * read-only dan tour leader ditolak (middleware role:monitor
 * + canManageField di inti web yang sama).
 *
 * GET    /api/pantau/data
 * POST   /api/pantau/sos/{id}/ack
 * POST   /api/pantau/sos/{id}/resolve
 * POST   /api/pantau/assign            {trip_id, user_id}
 * DELETE /api/pantau/assign/{trip}/{user}
 * POST   /api/pantau/accounts          password awal WAJIB diketik
 *                                      admin (min 8, konfirmasi,
 *                                      bukan username/pola tebakan);
 *                                      akun wajib ganti password
 *                                      pada login pertama
 * POST   /api/pantau/profile/{user}    profil tour leader (multipart
 *                                      bila ada foto)
 */
class PantauController extends WebTourLeaderController
{
    public function data(Request $request): JsonResponse
    {
        abort_unless($request->user()->canMonitor(), 403);
        $data = $this->pantauData($request);

        return response()->json([
            'data' => [
                'me' => $this->userPayload($request->user()),
                'can_manage' => $request->user()->canManageField(),
                'locations' => $data['locations']
                    ->map(fn ($l) => $this->locationPayload($l))->values()->all(),
                'statuses' => $data['statuses']
                    ->map(fn ($row) => $this->statusPayload($row, $request->user()->id))->values()->all(),
                'sos' => $data['activeSos']
                    ->map(fn ($sos) => $this->sosPayload($sos))->values()->all(),
                'recent_sos' => $data['recentSos']
                    ->map(fn ($sos) => $this->sosPayload($sos) + [
                        'acknowledged_by_name' => $sos->acknowledgedBy?->name,
                        'resolved_at' => $sos->resolved_at?->toIso8601String(),
                    ])->values()->all(),
                'tour_leaders' => $data['tourLeaders']
                    ->map(fn (User $leader) => $this->userPayload($leader))
                    ->values()->all(),
                'trips' => $data['trips']
                    ->map(fn (Trip $trip) => $this->tripPayload($trip))
                    ->values()->all(),
                'all_trips' => $data['allTrips']
                    ->map(fn (Trip $trip) => [
                        'id' => $trip->id,
                        'name' => $trip->name,
                        'departure_date' => $trip->departure_date?->format('Y-m-d'),
                    ])->values()->all(),
                'recent_reports' => $data['recentReports']
                    ->map(fn ($report) => [
                        'id' => $report->id,
                        'user_id' => $report->user_id,
                        'user_name' => $report->user?->name,
                        'report_date' => $report->report_date?->format('Y-m-d'),
                        'trip_name' => $report->trip_name,
                        'expenses_count' => (int) ($report->expenses_count ?? 0),
                        'total' => (int) ($report->total ?? 0),
                    ])->values()->all(),
                'permanent_accounts' => $data['permanentAccounts']
                    ->map(fn ($account) => [
                        'username' => $account['username'],
                        'name' => $account['name'],
                        'role' => $account['role'],
                        'legacy_username' => $account['legacy_username'],
                        'exists' => $account['user'] !== null,
                        'user_id' => $account['user']?->id,
                        'current_username' => $account['user']?->username,
                        'needs_rename' => $account['needs_rename'],
                    ])->values()->all(),
            ],
        ]);
    }

    public function sosAck(Request $request, SosAlert $sos): JsonResponse
    {
        $this->acknowledgeSosCore($request, $sos);

        return response()->json([
            'ok' => true,
            'data' => $this->sosPayload($sos->loadMissing('user', 'trip')),
            'message' => 'SOS ditandai sedang ditangani.',
        ]);
    }

    public function sosResolve(Request $request, SosAlert $sos): JsonResponse
    {
        $this->resolveSosCore($request, $sos);

        return response()->json([
            'ok' => true,
            'data' => $this->sosPayload($sos->loadMissing('user', 'trip')),
            'message' => 'SOS selesai.',
        ]);
    }

    public function assignLeader(Request $request): JsonResponse
    {
        [$trip, $leader] = $this->assignCore($request);

        return response()->json([
            'data' => [
                'trip_id' => $trip->id,
                'trip' => $trip->name,
                'user_id' => $leader->id,
                'name' => $leader->name,
            ],
            'message' => $leader->name.' ditugaskan ke trip itu.',
        ]);
    }

    public function unassignLeader(Request $request, Trip $trip, User $user): JsonResponse
    {
        $this->unassignCore($request, $trip, $user);

        return response()->json([
            'data' => ['trip_id' => $trip->id, 'user_id' => $user->id],
            'message' => 'Penugasan dilepas.',
        ]);
    }

    /**
     * Buat akun permanen dari aplikasi. Berbeda dari form web:
     * TIDAK ada password awal bawaan/pola turunan username —
     * admin wajib mengetik password awal sendiri di request.
     */
    public function createAccount(Request $request): JsonResponse
    {
        abort_unless($request->user()->canManageField(), 403);
        if ($request->boolean('use_initial_password')) {
            throw ValidationException::withMessages([
                'use_initial_password' => 'Password awal bawaan tidak tersedia di aplikasi. Ketik password awal sendiri minimal 8 karakter.',
            ]);
        }
        $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        [$user, $errors] = $this->createPermanentAccount(
            $request, allowInitialPassword: false);
        if ($user === null) {
            throw ValidationException::withMessages($errors);
        }

        return response()->json([
            'data' => $this->userPayload($user) + [
                'must_change_password' => true,
            ],
            'message' => 'Akun permanen '.$user->username.' ('.$user->name.') dibuat. Password awalnya wajib diganti pemiliknya pada login pertama; sampaikan langsung ke orangnya, jangan lewat grup.',
        ], 201);
    }

    public function updateLeaderProfileApi(Request $request, User $user): JsonResponse
    {
        $this->updateLeaderProfileCore($request, $user);

        return response()->json([
            'data' => $this->userPayload($user->fresh()),
            'message' => 'Profil '.$user->name.' tersimpan.',
        ]);
    }

    public function resetAccountPasswordApi(Request $request, User $user): JsonResponse
    {
        return response()->json([
            'message' => $this->resetAccountPasswordCore($request, $user),
        ]);
    }

    public function renamePermanentAccountApi(Request $request, User $user): JsonResponse
    {
        return response()->json([
            'message' => $this->renamePermanentAccountCore($request, $user),
        ]);
    }

    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'role' => $user->normalizedRole(),
            'role_label' => $user->roleLabel(),
            'whatsapp' => $user->whatsapp,
            'whatsapp_url' => $user->whatsappUrl(),
            'experience' => $user->experience,
            'photo' => $user->profilePhotoUrl(),
        ];
    }

    private function locationPayload($location): array
    {
        return [
            'user_id' => $location->user_id,
            'name' => $location->user->name,
            'role' => $location->user->roleLabel(),
            'is_monitor' => $location->user->canMonitor(),
            'is_tour_leader' => $location->user->isTourLeader(),
            'photo' => $location->user->profilePhotoUrl(),
            'trip' => $location->report?->trip_name ?? $location->trip?->name,
            'lat' => (float) $location->latitude,
            'lng' => (float) $location->longitude,
            'accuracy' => $location->accuracy,
            'heading' => $location->heading,
            'speed' => $location->speed,
            'inaccurate' => $location->isInaccurate(),
            'client_mode' => $location->client_mode,
            'maps' => $location->mapsUrl(),
            'stale' => $location->isStale() || $location->isInaccurate(),
            'ago' => $location->locationRecordedAt()?->diffForHumans(),
            'sharing_until' => $location->sharing_until?->toIso8601String(),
            'expires_at' => $location->sharing_until?->toIso8601String(),
            'remaining_seconds' => $location->remainingSeconds(),
            'remaining_label' => $location->remainingLabel(),
            'sharing_until_label' => $location->sharingUntilLabel(),
        ] + $location->locationMetadata();
    }

    private function tripPayload(Trip $trip): array
    {
        return [
            'id' => $trip->id,
            'name' => $trip->name,
            'destination' => $trip->destination,
            'departure_date' => $trip->departure_date?->format('Y-m-d'),
            'tour_leader_ids' => $trip->tourLeaders->pluck('id')->values()->all(),
            'tour_leaders' => $trip->tourLeaders
                ->map(fn (User $leader) => [
                    'id' => $leader->id,
                    'name' => $leader->name,
                    'username' => $leader->username,
                ])->values()->all(),
        ];
    }
}
