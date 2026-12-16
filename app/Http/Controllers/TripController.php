<?php

namespace App\Http\Controllers;

use App\Models\ContentItem;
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
                'select coalesce((select sum(amount) from payments),0)'
                .' - coalesce((select sum(refund_amount) from participants),0) as total'
            )->total,
            'totalOutstanding' => (int) \Illuminate\Support\Facades\DB::selectOne(
                'select coalesce(sum(case when coalesce(p.booking_status,\'\') <> \'refund\''
                .' and t.price_per_person * p.pax > coalesce((select sum(amount) from payments where participant_id = p.id),0)'
                .' then t.price_per_person * p.pax - coalesce((select sum(amount) from payments where participant_id = p.id),0)'
                .' else 0 end),0) as total from participants p join trips t on t.id = p.trip_id'
            )->total,
            // Pengingat posting digital marketing di dashboard utama.
            'contentDueToday' => ContentItem::dueToday()->get(),
            'contentOverdue' => ContentItem::overdue()->get(),
            'contentKpi' => ContentItem::kpiProgress(),
        ]);
    }

    public function create(Request $request): View
    {
        $trip = new Trip();
        $template = $request->integer('template');
        $templates = config('trip_templates');
        if (isset($templates[$template])) {
            $trip->fill($templates[$template]);
        }
        return view('trips.form', ['trip' => $trip]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        if ($request->hasFile('photo')) {
            $data['photo_path'] = Trip::storePhoto($request->file('photo'));
        }
        $trip = Trip::create($data);
        return redirect()->route('trips.show', $trip)
            ->with('success', 'Trip berhasil dibuat.');
    }

    public function show(Trip $trip): View
    {
        // Statistik dari agregat SQL; daftar peserta dipaginasi 50/halaman.
        $stats = \Illuminate\Support\Facades\DB::selectOne(
            'select (select count(*) from participants where trip_id = ?) as participants_count,'
            .' ('.self::seatsTakenSql().') as seats_taken,'
            .' ('.self::moneyInSql().') as money_in,'
            .' ('.self::moneyOutstandingSql().') as money_outstanding,'
            .' (select count(*) from participants where trip_id = ? and checked_in_at is not null) as checked_in_count,'
            .' (select count(*) from participants where trip_id = ? and checked_in_at is null'
            .' and coalesce(booking_status,\'\') <> \'refund\') as not_checked_in_count'
            .' from trips where trips.id = ?',
            [$trip->id, $trip->id, $trip->id, $trip->id]
        );
        $trip->forceFill([
            'seats_taken' => (int) $stats->seats_taken,
            'money_in' => (int) $stats->money_in,
            'money_outstanding' => (int) $stats->money_outstanding,
        ]);
        $participants = $trip->participants()
            ->with('payments', 'histories.fromTrip', 'histories.toTrip', 'seatAssignments', 'notes')
            ->orderBy('id')->paginate(50);
        $participants->each(fn ($p) => $p->setRelation('trip', $trip));

        return view('trips.show', [
            'trip' => $trip,
            'participants' => $participants,
            'stats' => $stats,
            'otherTrips' => Trip::where('id', '!=', $trip->id)
                ->select('id', 'name', 'departure_date')
                ->orderBy('departure_date')->limit(100)->get(),
        ]);
    }

    private static function seatsTakenSql(): string
    {
        return "select coalesce(sum(pax),0) from participants"
            ." where trip_id = trips.id and coalesce(booking_status,'') <> 'refund'";
    }

    private static function moneyInSql(): string
    {
        return 'select coalesce((select sum(payments.amount) from payments'
            .' join participants on participants.id = payments.participant_id'
            .' where participants.trip_id = trips.id),0)'
            .' - coalesce((select sum(refund_amount) from participants where trip_id = trips.id),0)';
    }

    private static function moneyOutstandingSql(): string
    {
        return "select coalesce(sum(case when coalesce(p.booking_status,'') <> 'refund'"
            .' and trips.price_per_person * p.pax > coalesce((select sum(amount) from payments where participant_id = p.id),0)'
            .' then trips.price_per_person * p.pax - coalesce((select sum(amount) from payments where participant_id = p.id),0)'
            .' else 0 end),0) from participants p where p.trip_id = trips.id';
    }

    public function edit(Trip $trip): View
    {
        return view('trips.form', ['trip' => $trip]);
    }

    public function update(Request $request, Trip $trip): RedirectResponse
    {
        $data = $this->validated($request);
        if ($request->hasFile('photo')) {
            $trip->deletePhotoFile();
            $data['photo_path'] = Trip::storePhoto($request->file('photo'));
        } elseif ($request->boolean('remove_photo')) {
            $trip->deletePhotoFile();
            $data['photo_path'] = null;
        }
        $trip->update($data);
        return redirect()->route('trips.show', $trip)
            ->with('success', 'Trip berhasil diperbarui.');
    }

    public function destroy(Trip $trip): RedirectResponse
    {
        $trip->deletePhotoFile();
        $trip->delete();
        return redirect()->route('trips.index')
            ->with('success', 'Trip beserta manifestnya dihapus.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'departure_date' => ['required', 'date'],
            'price_per_person' => ['required', 'integer', 'min:0'],
            'seat_quota' => ['required', 'integer', 'min:0'],
            'meeting_points' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'photo' => \App\Support\SecureImageUpload::rules(5120),
            'remove_photo' => ['nullable', 'boolean'],
        ]);
        unset($data['photo'], $data['remove_photo']);
        return $data;
    }
}
