<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Support\ParticipantActions;
use App\Support\Idempotency;
use App\Models\Trip;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TripController extends Controller
{
    public function index(): View
    {
        // Pagination + agregat SQL: tidak lagi memuat semua peserta &
        // pembayaran hanya untuk daftar trip.
        $trips = Trip::query()
            ->withCount('participants')
            ->addSelect(['trips.*'])
            ->selectSub(self::seatsTakenSql(), 'seats_taken')
            ->selectSub(self::moneyInSql(), 'money_in')
            ->selectSub(self::moneyOutstandingSql(), 'money_outstanding')
            ->orderBy('departure_date')
            ->paginate(20);

        return view('trips.index', [
            'trips' => $trips,
            'templates' => config('trip_templates'),
            'totalMoneyIn' => (int) \Illuminate\Support\Facades\DB::selectOne(
                'select coalesce((select sum(payments.amount) from payments'
                .' join participants on participants.id = payments.participant_id'
                .' join trips on trips.id = participants.trip_id'
                .' where participants.deleted_at is null and trips.deleted_at is null),0)'
                .' - coalesce((select sum(refund_amount) from participants'
                .' join trips on trips.id = participants.trip_id'
                .' where participants.deleted_at is null and trips.deleted_at is null),0) as total'
            )->total,
            'totalOutstanding' => (int) \Illuminate\Support\Facades\DB::selectOne(
                'select coalesce(sum(case when coalesce(p.booking_status,\'\') <> \'refund\''
                .' and coalesce(p.invoice_price_per_person, t.price_per_person) * p.pax > (coalesce((select sum(amount) from payments where participant_id = p.id),0) - coalesce(p.refund_amount,0))'
                .' then coalesce(p.invoice_price_per_person, t.price_per_person) * p.pax - (coalesce((select sum(amount) from payments where participant_id = p.id),0) - coalesce(p.refund_amount,0))'
                .' else 0 end),0) as total from participants p join trips t on t.id = p.trip_id'
                .' where p.deleted_at is null and t.deleted_at is null'
            )->total,
        ]);
    }

    public function create(Request $request): View
    {
        $trip = new Trip();
        $template = $request->query('template');
        $templates = config('trip_templates');
        if (is_string($template) && ctype_digit($template) && isset($templates[$template])) {
            $trip->fill($templates[$template]);
        }
        return view('trips.form', ['trip' => $trip]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->guarded($request, 'trip.store',
            fn () => $this->storeOnce($request));
    }

    private function storeOnce(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        if ($request->hasFile('photo')) {
            $data['photo_path'] = Trip::storePhoto($request->file('photo'));
        }
        $trip = Trip::create($data);
        AuditLog::record('trip.created', 'Trip "'.$trip->name.'" dibuat.', $trip, strict: true);
        return redirect()->route('trips.show', $trip)
            ->with('success', 'Trip berhasil dibuat.');
    }

    public function show(Trip $trip, Request $request): View
    {
        // Statistik dari agregat SQL; daftar peserta dipaginasi 50/halaman.
        $stats = \Illuminate\Support\Facades\DB::selectOne(
            'select (select count(*) from participants where trip_id = ? and deleted_at is null) as participants_count,'
            .' ('.self::seatsTakenSql().') as seats_taken,'
            .' ('.self::moneyInSql().') as money_in,'
            .' ('.self::moneyOutstandingSql().') as money_outstanding'
            .' from trips where trips.id = ?',
            [$trip->id, $trip->id]
        );
        $trip->forceFill([
            'seats_taken' => (int) $stats->seats_taken,
            'money_in' => (int) $stats->money_in,
            'money_outstanding' => (int) $stats->money_outstanding,
        ]);
        $page = null;
        $focus = $request->integer('peserta');
        if ($focus > 0 && $trip->participants()->whereKey($focus)->exists()) {
            $page = intdiv($trip->participants()->where('id', '<', $focus)->count(), 50) + 1;
        }
        $participants = $trip->participants()
            ->with('payments', 'histories.fromTrip', 'histories.toTrip', 'seatAssignments', 'notes')
            ->orderBy('id')->paginate(50, page: $page);
        $participants->each(fn ($p) => $p->setRelation('trip', $trip));

        return view('trips.show', [
            'trip' => $trip,
            'participants' => $participants,
            'stats' => $stats,
            'otherTrips' => Trip::where('id', '!=', $trip->id)
                ->where('departure_date', '>=', today()->toDateString())
                ->select('id', 'name', 'departure_date', 'price_per_person')
                ->orderBy('departure_date')->orderBy('id')->get(),
        ]);
    }

    private static function seatsTakenSql(): string
    {
        return "select coalesce(sum(pax),0) from participants"
            ." where trip_id = trips.id and deleted_at is null and coalesce(booking_status,'') <> 'refund'";
    }

    private static function moneyInSql(): string
    {
        return 'select coalesce((select sum(payments.amount) from payments'
            .' join participants on participants.id = payments.participant_id'
            .' where participants.trip_id = trips.id and participants.deleted_at is null),0)'
            .' - coalesce((select sum(refund_amount) from participants where trip_id = trips.id and deleted_at is null),0)';
    }

    private static function moneyOutstandingSql(): string
    {
        return "select coalesce(sum(case when coalesce(p.booking_status,'') <> 'refund'"
            .' and coalesce(p.invoice_price_per_person, trips.price_per_person) * p.pax > (coalesce((select sum(amount) from payments where participant_id = p.id),0) - coalesce(p.refund_amount,0))'
            .' then coalesce(p.invoice_price_per_person, trips.price_per_person) * p.pax - (coalesce((select sum(amount) from payments where participant_id = p.id),0) - coalesce(p.refund_amount,0))'
            .' else 0 end),0) from participants p where p.trip_id = trips.id and p.deleted_at is null';
    }

    public function edit(Trip $trip): View
    {
        return view('trips.form', ['trip' => $trip]);
    }

    public function update(Request $request, Trip $trip): RedirectResponse
    {
        return $this->guarded($request, 'trip.update.'.$trip->id,
            fn () => $this->updateOnce($request, $trip));
    }

    private function updateOnce(Request $request, Trip $trip): RedirectResponse
    {
        $data = $this->validated($request);
        if ($request->hasFile('photo')) {
            $data['photo_path'] = Trip::storePhoto($request->file('photo'));
        } elseif ($request->boolean('remove_photo')) {
            $data['photo_path'] = null;
        }
        $oldPhoto = $trip->photo_path;
        $trip = ParticipantActions::updateTrip($trip, $data);
        if (($data['photo_path'] ?? $oldPhoto) !== $oldPhoto && $oldPhoto
            && str_starts_with($oldPhoto, 'images/trips/')) {
            // File lama baru dihapus setelah update berhasil.
            @unlink(public_path($oldPhoto));
        }
        return redirect()->route('trips.show', $trip)
            ->with('success', 'Trip berhasil diperbarui.');
    }

    public function destroy(Trip $trip): RedirectResponse
    {
        ParticipantActions::deleteTrip($trip);
        return redirect()->route('trips.index')
            ->with('success', 'Trip dihapus (masuk Sampah, bisa dipulihkan).');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'destination' => ['nullable', 'string', 'max:255'],
            'departure_date' => ['required', 'date_format:Y-m-d', \App\Support\ManifestRules::strictDate()],
            'price_per_person' => ['required', 'integer', 'min:0', 'max:100000000'],
            'seat_quota' => ['required', 'integer', 'min:0', 'max:1000'],
            'meeting_points' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'photo' => \App\Support\SecureImageUpload::rules(5120),
            'remove_photo' => ['nullable', 'boolean'],
        ]);
        unset($data['photo'], $data['remove_photo']);
        return $data;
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
