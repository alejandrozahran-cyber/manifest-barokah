<?php

namespace App\Http\Controllers;

use App\Models\Trip;
use Illuminate\View\View;

class ReminderController extends Controller
{
    public function index(): View
    {
        $today = now()->startOfDay();
        $trips = Trip::with('participants.payments', 'participants.trip')
            ->whereDate('departure_date', '>=', $today)
            ->whereDate('departure_date', '<=', $today->copy()->addDays(5))
            ->orderBy('departure_date')->get();
        $items = collect();
        foreach ($trips as $trip) {
            $days = $today->diffInDays($trip->departure_date->startOfDay());
            foreach ($trip->participants as $p) {
                if ($p->isRefunded() || $p->balance() <= 0) {
                    continue;
                }
                $items->push(['trip' => $trip, 'participant' => $p, 'days' => (int) $days, 'bucket' => 'H-'.(int) $days]);
            }
        }

        return view('reminders.index', ['items' => $items->sortBy('days')->values()]);
    }
}
