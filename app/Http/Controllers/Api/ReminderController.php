<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Trip;
use Illuminate\Http\JsonResponse;

class ReminderController extends Controller
{
    use PresentsManifest;

    /**
     * GET /api/reminders
     * Peserta belum lunas pada trip berangkat dalam 5 hari ke depan,
     * badge hitung mundur H-5 sampai H-0 — logika sama dengan halaman web.
     */
    public function index(): JsonResponse
    {
        $today = now()->startOfDay();
        $trips = Trip::with('participants.payments', 'participants.trip')
            ->whereDate('departure_date', '>=', $today)
            ->whereDate('departure_date', '<=', $today->copy()->addDays(5))
            ->orderBy('departure_date')
            ->get();

        $items = collect();
        foreach ($trips as $trip) {
            $days = (int) $today->diffInDays($trip->departure_date->startOfDay());
            foreach ($trip->participants as $participant) {
                if ($participant->isRefunded() || $participant->balance() <= 0) {
                    continue;
                }
                $items->push([
                    'bucket' => 'H-'.$days,
                    'days_left' => $days,
                    'trip' => [
                        'id' => $trip->id,
                        'name' => $trip->name,
                        'departure_date' => $trip->departure_date->toDateString(),
                    ],
                    'participant' => $this->participantArray($participant),
                    'balance' => $participant->balance(),
                    'billing_link' => $participant->billingLink($days),
                ]);
            }
        }

        return response()->json([
            'data' => $items->sortBy('days_left')->values(),
        ]);
    }
}
