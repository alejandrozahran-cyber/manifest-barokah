<?php

namespace App\Http\Controllers;

use App\Models\AdminNotification;
use App\Models\Guidebook;
use App\Models\TourPackage;
use App\Models\Trip;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Dashboard operasional: halaman pertama setelah Teh Syifa login.
 * Ringkasan + jalan pintas ke semua menu utama; Daftar Trip tetap
 * halaman sendiri di /daftar-trip.
 */
class DashboardController extends Controller
{
    public function index(): View
    {
        return view('dashboard.index', [
            'tripCount' => Trip::count(),
            'upcomingTrips' => Trip::query()
                ->whereDate('departure_date', '>=', now()->toDateString())
                ->orderBy('departure_date')->limit(3)->get(),
            'guidebookCount' => Guidebook::count(),
            'packageCount' => TourPackage::count(),
            'unreadNotifications' => AdminNotification::unreadCount(),
            'totalMoneyIn' => (int) DB::selectOne(
                'select coalesce((select sum(payments.amount) from payments'
                .' join participants on participants.id = payments.participant_id'
                .' join trips on trips.id = participants.trip_id'
                .' where participants.deleted_at is null and trips.deleted_at is null),0)'
                .' - coalesce((select sum(refund_amount) from participants'
                .' join trips on trips.id = participants.trip_id'
                .' where participants.deleted_at is null and trips.deleted_at is null),0) as total'
            )->total,
            'totalOutstanding' => (int) DB::selectOne(
                'select coalesce(sum(case when coalesce(p.booking_status,\'\') <> \'refund\''
                .' and coalesce(p.invoice_price_per_person, t.price_per_person) * p.pax > (coalesce((select sum(amount) from payments where participant_id = p.id),0) - coalesce(p.refund_amount,0))'
                .' then coalesce(p.invoice_price_per_person, t.price_per_person) * p.pax - (coalesce((select sum(amount) from payments where participant_id = p.id),0) - coalesce(p.refund_amount,0))'
                .' else 0 end),0) as total from participants p join trips t on t.id = p.trip_id'
                .' where p.deleted_at is null and t.deleted_at is null'
            )->total,
        ]);
    }
}
