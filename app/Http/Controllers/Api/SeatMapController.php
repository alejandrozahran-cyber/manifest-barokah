<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Participant;
use App\Models\SeatMap;
use App\Models\Trip;
use App\Support\Idempotency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * API denah duduk untuk Flutter: ambil denah trip, simpan layout/preset,
 * atur/kosongkan/tukar kursi, isi otomatis dari manifest.
 */
class SeatMapController extends Controller
{
    use PresentsManifest;

    /** GET /api/trips/{trip}/seat-map */
    public function show(Request $request, Trip $trip): JsonResponse
    {
        $owner = $request->user()->isOwner();
        $seatMap = $owner ? SeatMap::where('trip_id', $trip->id)->first() : SeatMap::forTrip($trip);
        if ($seatMap === null) {
            // Viewing an unconfigured trip must never create a layout/token.
            return response()->json(['data' => null, 'configured' => false],
                headers: ['Cache-Control' => 'private, no-store']);
        }
        // GET tidak merotasi/memperpanjang token; kedaluwarsa
        // dilaporkan lewat share_expired + share_url null.
        $seatMap->load('assignments.participant', 'trip');

        $data = $this->seatMapArray($seatMap);
        if ($owner) {
            unset($data['share_url'], $data['share_text'], $data['share_wa_link']);
        }

        return response()->json(['data' => $data, 'configured' => true],
            headers: ['Cache-Control' => 'private, no-store']);
    }

    /**
     * GET /api/trips/{trip}/seat-map/share-link
     * Link publik denah (token acak, kedaluwarsa SeatMap::SHARE_DAYS hari;
     * diperpanjang bila sudah lewat, sama seperti membuka denah).
     */
    public function shareLink(Request $request, Trip $trip): JsonResponse
    {
        // Owner may inspect an existing link as on web, but must not
        // initialise or extend the link while using a read-only account.
        $seatMap = $request->user()->isOwner() ? SeatMap::where('trip_id', $trip->id)->first() : SeatMap::forTrip($trip);
        if ($seatMap === null) {
            return response()->json(['data' => ['share_expired' => true, 'url' => null,
                'share_url' => null, 'share_expires_at' => null, 'share_text' => null, 'share_wa_link' => null]]);
        }

        return response()->json(['data' => [
            'share_expired' => $seatMap->shareExpired(),
            'url' => $seatMap->shareUrl(),
            'share_url' => $seatMap->shareUrl(),
            'share_expires_at' => $seatMap->share_expires_at?->toIso8601String(),
            'share_text' => $seatMap->shareText(),
            'share_wa_link' => $seatMap->shareWaLink(),
        ]]);
    }

    /** PUT /api/trips/{trip}/seat-map — layout, preset, tata letak, fasilitas. */
    public function update(Request $request, int $trip): JsonResponse
    {
        return Idempotency::api($request, 'seat_map.update.'.$trip,
            function () use ($request, $trip) {
                $trip = Trip::findOrFail($trip);
                $seatMap = SeatMap::forTrip($trip);
                $data = $request->validate([
                    'preset' => ['nullable', Rule::in(array_keys(SeatMap::presets()))],
                    'total_seats' => ['nullable', 'integer', 'min:'.SeatMap::MIN_SEATS, 'max:'.SeatMap::MAX_SEATS],
                    'seats_left' => ['nullable', 'integer', 'min:0', 'max:6'],
                    'seats_right' => ['nullable', 'integer', 'min:0', 'max:6'],
                    'back_row_seats' => ['nullable', 'integer', 'min:0', 'max:12'],
                    'custom_title' => ['nullable', 'string', 'max:60'],
                    'custom_trip_title' => ['nullable', 'string', 'max:80'],
                    'custom_trip_subtitle' => ['nullable', 'string', 'max:80'],
                    'custom_date_text' => ['nullable', 'string', 'max:80'],
                    'table_position' => ['nullable', Rule::in(['right', 'below'])],
                    'show_facilities' => ['nullable', 'boolean'],
                    'facilities' => ['nullable', 'max:1000'],
                    'facilities.*' => ['nullable', 'string', 'max:100'],
                    'dashboard_label' => ['nullable', 'string', 'max:30'],
                    'co_driver_label' => ['nullable', 'string', 'max:30'],
                    'tl_label' => ['nullable', 'string', 'max:30'],
                    'driver_label' => ['nullable', 'string', 'max:30'],
                    'confirm_shrink' => ['nullable', 'boolean'],
                ]);

                // Sama seperti web: preset non-custom menentukan
                // susunan; custom memakai nilai kiriman/denah lama.
                if (! empty($data['preset']) && $data['preset'] !== 'custom') {
                    $preset = SeatMap::presets()[$data['preset']];
                    $data = array_merge($data, [
                        'total_seats' => $preset['total_seats'],
                        'seats_left' => $preset['seats_left'],
                        'seats_right' => $preset['seats_right'],
                        'back_row_seats' => $preset['back_row_seats'],
                    ]);
                }
                $effectiveTotal = (int) ($data['total_seats'] ?? $seatMap->total_seats);
                $effectiveLeft = (int) ($data['seats_left'] ?? $seatMap->seats_left);
                $effectiveRight = (int) ($data['seats_right'] ?? $seatMap->seats_right);
                if ($effectiveLeft + $effectiveRight < 1) {
                    throw ValidationException::withMessages([
                        'seats_left' => 'Kursi kiri + kanan lorong minimal 1.',
                    ]);
                }
                if (array_key_exists('back_row_seats', $data) && $data['back_row_seats'] !== null) {
                    $data['back_row_seats'] = min((int) $data['back_row_seats'], $effectiveTotal);
                } elseif (array_key_exists('total_seats', $data)) {
                    $data['back_row_seats'] = min((int) $seatMap->back_row_seats, $effectiveTotal);
                }
                foreach (['dashboard_label' => 'DASHBOARD', 'co_driver_label' => 'CO DRIVER',
                    'tl_label' => 'TL', 'driver_label' => 'DRIVER'] as $label => $default) {
                    if (array_key_exists($label, $data)) {
                        $data[$label] = trim((string) ($data[$label] ?? ''))
                            ?: ($seatMap->{$label} ?: $default);
                    }
                }
                // Fasilitas bebas: string satu-per-baris atau array baris.
                if (array_key_exists('facilities', $data) && $data['facilities'] !== null) {
                    $lines = is_array($data['facilities'])
                        ? $data['facilities']
                        : explode("\n", (string) $data['facilities']);
                    $data['facilities'] = implode("\n", array_values(array_filter(array_map(
                        fn ($line) => trim((string) $line), $lines
                    )))) ?: null;
                }
                // Field custom yang dikirim kosong = dikosongkan (balik ke default trip),
                // field yang tidak dikirim tidak diubah.
                foreach (['custom_title', 'custom_trip_title', 'custom_trip_subtitle', 'custom_date_text'] as $field) {
                    if ($request->has($field)) {
                        $data[$field] = trim((string) ($data[$field] ?? '')) ?: null;
                    }
                }
                if ($request->has('facilities')) {
                    $data['facilities'] = $data['facilities'] ?? null;
                }
                $data = array_filter($data, fn ($v, $k) => $v !== null
                    || in_array($k, ['custom_title', 'custom_trip_title', 'custom_trip_subtitle', 'custom_date_text', 'facilities'], true),
                    ARRAY_FILTER_USE_BOTH);
                if (isset($data['back_row_seats'], $data['total_seats'])) {
                    $data['back_row_seats'] = min($data['back_row_seats'], $data['total_seats']);
                }
                $confirmShrink = ! empty($data['confirm_shrink']);
                unset($data['confirm_shrink']);
                $seatMap = $seatMap->updateLayout($data, $confirmShrink);
                AuditLog::record('seat_map.updated',
                    'Layout denah trip "'.$trip->name.'" disimpan lewat API ('.$seatMap->total_seats.' kursi).', $seatMap, strict: true);
                $seatMap->load('assignments.participant', 'trip');

                return response()->json(['data' => $this->seatMapArray($seatMap)]);
            });
    }

    /** PUT /api/trips/{trip}/seat-map/seats/{seat} — atur penghuni kursi. */
    public function assign(Request $request, Trip $trip, int $seat): JsonResponse
    {
        $seatMap = SeatMap::forTrip($trip);
        abort_if($seat < 1 || $seat > $seatMap->total_seats, 404);
        $data = $request->validate([
            'participant_id' => ['nullable', 'integer'],
            'occupant_name' => ['nullable', 'string', 'max:100'],
            'label' => ['nullable', 'string', 'max:20'],
            'color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'apply_color_to_group' => ['nullable', 'boolean'],
            'confirm_overwrite' => ['nullable', 'boolean'],
        ]);
        if (! empty($data['participant_id'])) {
            abort_unless(
                Participant::where('id', $data['participant_id'])->where('trip_id', $trip->id)->exists(),
                422,
                'Peserta bukan dari trip ini.'
            );
        }
        $assignment = $seatMap->assignSeat($seat, $data);
        AuditLog::record('seat_map.assign',
            'Kursi '.$seat.' denah trip "'.$trip->name.'" diatur untuk '
            .($assignment->displayName() ?? 'kosong').' lewat API.', $seatMap, strict: true);
        $seatMap->load('assignments.participant', 'trip');

        return response()->json(['data' => $this->seatMapArray($seatMap)]);
    }

    /** DELETE /api/trips/{trip}/seat-map/seats/{seat} */
    public function clear(Trip $trip, int $seat): JsonResponse
    {
        $seatMap = SeatMap::forTrip($trip);
        $seatMap->clearSeat($seat);
        AuditLog::record('seat_map.clear',
            'Kursi '.$seat.' denah trip "'.$trip->name.'" dikosongkan lewat API.', $seatMap, strict: true);
        $seatMap->load('assignments.participant', 'trip');

        return response()->json(['data' => $this->seatMapArray($seatMap)]);
    }

    /** POST /api/trips/{trip}/seat-map/swap {seat_a, seat_b} */
    public function swap(Request $request, Trip $trip): JsonResponse
    {
        $seatMap = SeatMap::forTrip($trip);
        $data = $request->validate([
            'seat_a' => ['required', 'integer', 'min:1', 'max:'.$seatMap->total_seats],
            'seat_b' => ['required', 'integer', 'min:1', 'max:'.$seatMap->total_seats],
        ]);
        $seatMap->swapSeats($data['seat_a'], $data['seat_b']);
        AuditLog::record('seat_map.swap',
            'Kursi '.$data['seat_a'].' dan '.$data['seat_b'].' denah trip "'.$trip->name.'" ditukar lewat API.', $seatMap, strict: true);
        $seatMap->load('assignments.participant', 'trip');

        return response()->json(['data' => $this->seatMapArray($seatMap)]);
    }

    /**
     * POST /api/participants/{participant}/seats {seat_numbers:[5,6]}
     * Pilih kursi peserta setelah deposit; kursi peserta lain ditolak 422,
     * peserta belum DP tetap bisa tapi respons membawa warning.
     */
    public function pickForParticipant(Request $request, Participant $participant): JsonResponse
    {
        $data = $request->validate([
            'seat_numbers' => ['nullable', 'array'],
            'seat_numbers.*' => ['integer', 'min:1', 'max:'.SeatMap::MAX_SEATS],
        ]);
        // Sama seperti web (storePick): trip di Sampah = 404,
        // kursi peserta trip terhapus tidak bisa dipilih/diubah.
        abort_if($participant->tripIsTrashed(), 404);
        $participant->load('trip', 'payments');
        SeatMap::forTrip($participant->trip)
            ->pickSeatsForParticipant($participant, $data['seat_numbers'] ?? []);
        AuditLog::record('seat_map.pick',
            'Kursi '.$participant->name.' dipilih lewat API: '
            .($participant->fresh()->seatNumbers() ?: 'dilepas semua').'.', $participant, strict: true);
        $participant->load('seatAssignments');

        return response()->json([
            'data' => $this->participantArray($participant),
            'seat_numbers' => $participant->seatNumbers(),
            'seat_number_list' => $participant->seatNumberList(),
            'warning' => $participant->status() === 'Belum DP'
                ? $participant->name.' belum DP — alurnya deposit dulu baru kunci kursi.'
                : null,
        ]);
    }

    /** POST /api/trips/{trip}/seat-map/auto-fill */
    public function autoFill(Trip $trip): JsonResponse
    {
        $seatMap = SeatMap::forTrip($trip);
        $filled = $seatMap->autoFill();
        AuditLog::record('seat_map.auto_fill',
            'Denah trip "'.$trip->name.'" diisi otomatis lewat API: '.$filled.' kursi.', $seatMap, strict: true);
        $seatMap->load('assignments.participant', 'trip');

        return response()->json([
            'filled' => $filled,
            'data' => $this->seatMapArray($seatMap),
        ]);
    }

    /** Kosongkan penempatan atomik: peserta dan label kursi tetap ada. */
    public function clearAll(Trip $trip): JsonResponse
    {
        $seatMap = SeatMap::forTrip($trip);
        DB::transaction(function () use ($seatMap, $trip) {
            $seatMap->clearAllAssignments();
            AuditLog::record('seat_map.clear_all',
                'Semua penempatan kursi denah trip "'.$trip->name.'" dikosongkan lewat API.',
                $seatMap, strict: true);
        });
        $seatMap->load('assignments.participant', 'trip');

        return response()->json(['data' => $this->seatMapArray($seatMap)]);
    }

    /** Rotasi hanya atas aksi eksplisit; link lama langsung tidak berlaku. */
    public function resetShare(Trip $trip): JsonResponse
    {
        $seatMap = SeatMap::forTrip($trip);
        DB::transaction(function () use ($seatMap, $trip) {
            $seatMap->update([
                'share_token' => Str::random(40),
                'share_expires_at' => now()->addDays(SeatMap::SHARE_DAYS),
            ]);
            AuditLog::record('seat_map.share_reset',
                'Link bagikan denah trip "'.$trip->name.'" diganti lewat API.',
                $seatMap, strict: true);
        });

        return response()->json(['data' => $this->seatMapArray($seatMap)]);
    }
}
