<?php

namespace App\Http\Controllers;

use App\Models\AdminNotification;
use App\Models\Guidebook;
use App\Models\TourPackage;
use App\Models\Trip;
use App\Support\FinanceDashboard;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

/**
 * Dashboard operasional: halaman pertama setelah Teh Syifa login.
 * Ringkasan + grafik keuangan + jalan pintas ke semua menu utama;
 * Daftar Trip tetap halaman sendiri di /daftar-trip.
 *
 * Angka keuangan diambil dari FinanceDashboard (sumber yang sama
 * dengan halaman Keuangan) agar total beranda dan grafik tren
 * bulanan tidak pernah berbeda hitungan.
 */
class DashboardController extends Controller
{
    public function index(): View
    {
        return view('dashboard.index', $this->overview());
    }

    /** Same figures as the web dashboard, without serializing whole models. */
    public function apiOverview(): JsonResponse
    {
        $data = $this->overview();
        $data['upcomingTrips'] = $data['upcomingTrips']->map(fn (Trip $trip) => [
            'id' => $trip->id, 'name' => $trip->name,
            'departure_date' => $trip->departure_date->toDateString(),
            'destination' => $trip->destination,
        ])->values();

        return response()->json(['data' => $data], headers: ['Cache-Control' => 'private, no-store']);
    }

    private function overview(): array
    {
        $finance = FinanceDashboard::beranda();

        return [
            'tripCount' => $finance['ringkasan']['jumlah_trip'],
            'upcomingTrips' => Trip::query()
                ->whereDate('departure_date', '>=', now()->toDateString())
                ->orderBy('departure_date')->limit(3)->get(),
            'guidebookCount' => Guidebook::count(),
            'packageCount' => TourPackage::count(),
            'unreadNotifications' => AdminNotification::unreadCount(),
            'totalMoneyIn' => $finance['ringkasan']['uang_masuk'],
            'totalOutstanding' => $finance['ringkasan']['belum_lunas'],
            'finance' => $finance,
        ];
    }
}
