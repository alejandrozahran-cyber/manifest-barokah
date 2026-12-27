<?php

namespace App\Http\Controllers;

use App\Models\AdminNotification;
use App\Models\Guidebook;
use App\Models\TourPackage;
use App\Models\Trip;
use App\Support\FinanceDashboard;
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
        $finance = FinanceDashboard::beranda();

        return view('dashboard.index', [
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
        ]);
    }
}
