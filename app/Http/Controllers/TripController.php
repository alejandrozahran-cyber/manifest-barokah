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
        $trip->load('participants.payments','participants.histories.fromTrip','participants.histories.toTrip','participants.seatAssignments','participants.notes');
        return view('trips.show', ['trip' => $trip, 'otherTrips' => Trip::where('id','!=',$trip->id)->orderBy('departure_date')->get()]);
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
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_photo' => ['nullable', 'boolean'],
        ]);
        unset($data['photo'], $data['remove_photo']);
        return $data;
    }
}
