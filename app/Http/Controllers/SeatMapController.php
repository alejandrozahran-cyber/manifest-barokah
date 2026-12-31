<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Participant;
use App\Models\SeatMap;
use App\Models\Trip;
use App\Support\Idempotency;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Denah duduk per trip: editor admin (klik kursi -> pilih peserta/nama
 * manual/warna), layout full custom 1-100 + preset kendaraan, halaman
 * cetak/PDF seperti contoh, dan link publik untuk dibagikan ke peserta.
 */
class SeatMapController extends Controller
{
    /** Editor + lembar denah (tombol cetak menyembunyikan panel editor). */
    public function show(Trip $trip): View
    {
        $seatMap = SeatMap::forTrip($trip);
        if ($seatMap->shareExpired()) {
            $seatMap->extendShareExpiry();
        }
        $seatMap->load('assignments.participant');
        $trip->load('participants.seatAssignments');

        return view('seat-maps.show', [
            'trip' => $trip,
            'seatMap' => $seatMap,
            'presets' => SeatMap::presets(),
            'palette' => SeatMap::PALETTE,
            'participants' => $trip->participants->where('booking_status', '!=', 'refund')->values(),
            'unseated' => $seatMap->unseatedParticipants(),
            'public' => false,
            'pickParticipant' => null,
        ]);
    }

    /** Lembar denah publik read-only dari link bagikan (tanpa login). */
    public function publicShow(string $token): Response
    {
        $seatMap = SeatMap::where('share_token', $token)->firstOrFail();
        abort_if($seatMap->shareExpired(), 410, 'Link denah ini sudah kedaluwarsa. Minta link baru ke admin Barokah Tour Indonesia.');
        $trip = $seatMap->trip()->withTrashed()->first();
        abort_if(! $trip || $trip->trashed(), 410,
            'Trip denah ini sudah dihapus. Hubungi admin Barokah Tour Indonesia.');
        $seatMap->load('assignments.participant');
        $seatMap->setRelation('trip', $trip);

        return response()->view('seat-maps.show', [
            'trip' => $seatMap->trip,
            'seatMap' => $seatMap,
            'presets' => SeatMap::presets(),
            'palette' => SeatMap::PALETTE,
            'participants' => collect(),
            'unseated' => collect(),
            'public' => true,
            'pickParticipant' => null,
        ])->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * Mode Pilih Kursi untuk satu peserta (setelah deposit/DP):
     * admin klik kursi kosong di denah untuk peserta itu.
     */
    public function pick(Participant $participant): View
    {
        $trip = $participant->trip;
        abort_if(! $trip || $trip->trashed(), 404);
        $seatMap = SeatMap::forTrip($trip);
        $seatMap->load('assignments.participant');
        $trip->load('participants.seatAssignments', 'participants.payments');
        $participant->load('payments', 'seatAssignments');

        return view('seat-maps.show', [
            'trip' => $trip,
            'seatMap' => $seatMap,
            'presets' => SeatMap::presets(),
            'palette' => SeatMap::PALETTE,
            'participants' => $trip->participants->where('booking_status', '!=', 'refund')->values(),
            'unseated' => $seatMap->unseatedParticipants(),
            'public' => false,
            'pickParticipant' => $participant,
        ]);
    }

    /** Simpan pilihan kursi peserta (ganti/lepas sekaligus). */
    public function storePick(Request $request, Participant $participant): RedirectResponse
    {
        return $this->guarded($request, 'seat_map.pick.'.$participant->id,
            fn () => $this->storePickOnce($request, $participant));
    }

    private function storePickOnce(Request $request, Participant $participant): RedirectResponse
    {
        $data = $request->validate([
            'seats' => ['nullable', 'array'],
            'seats.*' => ['integer', 'min:1', 'max:'.SeatMap::MAX_SEATS],
        ]);
        abort_if($participant->tripIsTrashed(), 404);
        $participant->load('payments');
        SeatMap::forTrip($participant->trip)
            ->pickSeatsForParticipant($participant, $data['seats'] ?? []);
        AuditLog::record('seat_map.pick',
            'Kursi '.$participant->name.' dipilih: '.($participant->fresh()->seatNumbers() ?: 'dilepas semua').'.',
            $participant, strict: true);
        $participant->load('seatAssignments');
        $kursi = $participant->seatNumbers();
        $pesan = $kursi !== ''
            ? 'Kursi '.$participant->name.' tersimpan: nomor '.$kursi.'.'
            : 'Kursi '.$participant->name.' dilepas semua.';
        if ($participant->status() === 'Belum DP') {
            $pesan .= ' Peringatan: '.$participant->name.' belum DP — alurnya deposit dulu baru kunci kursi.';
        }

        return redirect()->route('participants.seats.pick', $participant)->with('success', $pesan);
    }

    /** Simpan layout/fasilitas. Preset mengisi susunan, custom bebas. */
    public function update(Request $request, Trip $trip): RedirectResponse
    {
        return $this->guarded($request, 'seat_map.update.'.$trip->id,
            fn () => $this->updateOnce($request, $trip));
    }

    private function updateOnce(Request $request, Trip $trip): RedirectResponse
    {
        $seatMap = SeatMap::forTrip($trip);
        $data = $request->validate([
            'preset' => ['required', Rule::in(array_keys(SeatMap::presets()))],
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

        if ($data['preset'] !== 'custom') {
            $preset = SeatMap::presets()[$data['preset']];
            $data = array_merge($data, [
                'total_seats' => $preset['total_seats'],
                'seats_left' => $preset['seats_left'],
                'seats_right' => $preset['seats_right'],
                'back_row_seats' => $preset['back_row_seats'],
            ]);
        } else {
            $data['total_seats'] = $data['total_seats'] ?? $seatMap->total_seats;
            $data['seats_left'] = $data['seats_left'] ?? $seatMap->seats_left;
            $data['seats_right'] = $data['seats_right'] ?? $seatMap->seats_right;
            $data['back_row_seats'] = $data['back_row_seats'] ?? $seatMap->back_row_seats;
            if ($data['seats_left'] + $data['seats_right'] < 1) {
                Idempotency::webRelease($request, 'seat_map.update.'.$trip->id);

                return back()->withErrors(['seats_left' => 'Kursi kiri + kanan lorong minimal 1.'])->withInput();
            }
            $data['back_row_seats'] = min($data['back_row_seats'], $data['total_seats']);
        }

        // Fasilitas bebas: textarea satu per baris atau array baris.
        if (array_key_exists('facilities', $data)) {
            $lines = is_array($data['facilities'])
                ? $data['facilities']
                : explode("\n", (string) $data['facilities']);
            $data['facilities'] = implode("\n", array_values(array_filter(array_map(
                fn ($line) => trim((string) $line), $lines
            )))) ?: null;
        }
        foreach (['custom_title', 'custom_trip_title', 'custom_trip_subtitle', 'custom_date_text'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = trim((string) $data[$field]) ?: null;
            }
        }

        $labelDefaults = ['dashboard_label' => 'DASHBOARD', 'co_driver_label' => 'CO DRIVER', 'tl_label' => 'TL', 'driver_label' => 'DRIVER'];
        foreach ($labelDefaults as $label => $default) {
            $data[$label] = trim((string) ($data[$label] ?? '')) ?: ($seatMap->{$label} ?: $default);
        }

        $confirmShrink = ! empty($data['confirm_shrink']);
        unset($data['confirm_shrink']);
        $seatMap = $seatMap->updateLayout($data, $confirmShrink);
        AuditLog::record('seat_map.updated',
            'Layout denah trip "'.$trip->name.'" disimpan ('.$seatMap->total_seats.' kursi).', $seatMap, strict: true);

        return back()->with('success', 'Denah duduk tersimpan: '.$seatMap->total_seats.' kursi.');
    }

    /** Atur penghuni satu kursi (klik kursi di editor). */
    public function assign(Request $request, Trip $trip, int $seat): RedirectResponse
    {
        return $this->guarded($request, 'seat_map.assign.'.$trip->id.'.'.$seat,
            fn () => $this->assignOnce($request, $trip, $seat));
    }

    private function assignOnce(Request $request, Trip $trip, int $seat): RedirectResponse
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
            $belongs = Participant::where('id', $data['participant_id'])
                ->where('trip_id', $trip->id)->exists();
            abort_unless($belongs, 422, 'Peserta bukan dari trip ini.');
        }
        $assignment = $seatMap->assignSeat($seat, $data);
        AuditLog::record('seat_map.assign',
            'Kursi '.$seat.' denah trip "'.$trip->name.'" diatur untuk '
            .($assignment->displayName() ?? 'kosong').'.', $seatMap, strict: true);

        return back()->with('success', 'Kursi '.$seat.' tersimpan.');
    }

    public function clear(Request $request, Trip $trip, int $seat): RedirectResponse
    {
        return $this->guarded($request, 'seat_map.clear.'.$trip->id.'.'.$seat,
            fn () => $this->clearOnce($trip, $seat));
    }

    private function clearOnce(Trip $trip, int $seat): RedirectResponse
    {
        $seatMap = SeatMap::forTrip($trip);
        $seatMap->clearSeat($seat);
        AuditLog::record('seat_map.clear',
            'Kursi '.$seat.' denah trip "'.$trip->name.'" dikosongkan.', $seatMap, strict: true);

        return back()->with('success', 'Kursi '.$seat.' dikosongkan.');
    }

    /** Tukar/pindah penghuni antar kursi. */
    public function swap(Request $request, Trip $trip): RedirectResponse
    {
        return $this->guarded($request, 'seat_map.swap.'.$trip->id,
            fn () => $this->swapOnce($request, $trip));
    }

    private function swapOnce(Request $request, Trip $trip): RedirectResponse
    {
        $seatMap = SeatMap::forTrip($trip);
        $data = $request->validate([
            'seat_a' => ['required', 'integer', 'min:1', 'max:'.$seatMap->total_seats],
            'seat_b' => ['required', 'integer', 'min:1', 'max:'.$seatMap->total_seats],
        ]);
        $seatMap->swapSeats($data['seat_a'], $data['seat_b']);
        AuditLog::record('seat_map.swap',
            'Kursi '.$data['seat_a'].' dan '.$data['seat_b'].' denah trip "'.$trip->name.'" ditukar.', $seatMap, strict: true);

        return back()->with('success', 'Kursi '.$data['seat_a'].' dan '.$data['seat_b'].' ditukar.');
    }

    /** Isi kursi kosong otomatis dari manifest. */
    public function autoFill(Request $request, Trip $trip): RedirectResponse
    {
        return $this->guarded($request, 'seat_map.auto_fill.'.$trip->id,
            fn () => $this->autoFillOnce($trip));
    }

    private function autoFillOnce(Trip $trip): RedirectResponse
    {
        $seatMap = SeatMap::forTrip($trip);
        $filled = $seatMap->autoFill();
        AuditLog::record('seat_map.auto_fill',
            'Denah trip "'.$trip->name.'" diisi otomatis: '.$filled.' kursi.', $seatMap, strict: true);

        return back()->with('success', $filled > 0
            ? $filled.' kursi terisi otomatis dari manifest.'
            : 'Tidak ada kursi kosong / peserta belum ditempatkan.');
    }

    /** Kosongkan semua penempatan (layout & label nomor tetap). */
    public function clearAll(Request $request, Trip $trip): RedirectResponse
    {
        return $this->guarded($request, 'seat_map.clear_all.'.$trip->id,
            fn () => $this->clearAllOnce($trip));
    }

    private function clearAllOnce(Trip $trip): RedirectResponse
    {
        $seatMap = SeatMap::forTrip($trip);
        DB::transaction(function () use ($seatMap, $trip) {
            $seatMap->clearAllAssignments();
            AuditLog::record('seat_map.clear_all',
                'Semua penempatan kursi denah trip "'.$trip->name.'" dikosongkan.',
                $seatMap, strict: true);
        });

        return back()->with('success', 'Semua penempatan kursi dikosongkan.');
    }

    /** Ganti token link publik (link lama tidak berlaku lagi). */
    public function resetShare(Request $request, Trip $trip): RedirectResponse
    {
        return $this->guarded($request, 'seat_map.reset_share.'.$trip->id,
            fn () => $this->resetShareOnce($trip));
    }

    private function resetShareOnce(Trip $trip): RedirectResponse
    {
        $seatMap = SeatMap::forTrip($trip);
        $seatMap->update([
            'share_token' => Str::random(40),
            'share_expires_at' => now()->addDays(SeatMap::SHARE_DAYS),
        ]);
        AuditLog::record('seat_map.share_reset',
            'Link bagikan denah trip "'.$trip->name.'" diganti (berlaku '.SeatMap::SHARE_DAYS.' hari).', $seatMap, strict: true);

        return back()->with('success', 'Link bagikan denah diganti yang baru.');
    }

    /**
     * Submit dobel form web (klik dua kali/refresh POST) diabaikan
     * lewat token _idem; token kosong tidak memblokir (form lama).
     * Mutasi/validasi gagal melepas token supaya form bisa
     * diperbaiki dan dikirim ulang. Pola ManualInvoiceController.
     */
    private function guarded(Request $request, string $scope, callable $action): RedirectResponse
    {
        if (Idempotency::webDuplicate($request, $scope)) {
            return back()->with('success', 'Kiriman dobel diabaikan; data sudah tercatat.');
        }
        try {
            return $action();
        } catch (\Throwable $e) {
            Idempotency::webRelease($request, $scope);
            throw $e;
        }
    }
}
