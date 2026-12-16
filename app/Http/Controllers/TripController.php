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
        $trips = Trip::with('participants.payments')
            ->orderBy('departure_date')
            ->get();

        return view('trips.index', [
            'trips' => $trips,
            'templates' => config('trip_templates'),
            'totalMoneyIn' => $trips->sum(fn (Trip $t) => $t->moneyIn()),
            'totalOutstanding' => $trips->sum(fn (Trip $t) => $t->moneyOutstanding()),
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
        $trip = Trip::create($this->validated($request));
        return redirect()->route('trips.show', $trip)
            ->with('success', 'Trip berhasil dibuat.');
    }

    public function show(Trip $trip): View
    {
        $trip->load('participants.payments','participants.histories.fromTrip','participants.histories.toTrip','participants.seatAssignments');
        return view('trips.show', ['trip' => $trip, 'otherTrips' => Trip::where('id','!=',$trip->id)->orderBy('departure_date')->get()]);
    }

    public function edit(Trip $trip): View
    {
        return view('trips.form', ['trip' => $trip]);
    }

    public function update(Request $request, Trip $trip): RedirectResponse
    {
        $trip->update($this->validated($request));
        return redirect()->route('trips.show', $trip)
            ->with('success', 'Trip berhasil diperbarui.');
    }

    public function destroy(Trip $trip): RedirectResponse
    {
        $trip->delete();
        return redirect()->route('trips.index')
            ->with('success', 'Trip beserta manifestnya dihapus.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'departure_date' => ['required', 'date'],
            'price_per_person' => ['required', 'integer', 'min:0'],
            'seat_quota' => ['required', 'integer', 'min:0'],
            'meeting_points' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ]);
    }
}
