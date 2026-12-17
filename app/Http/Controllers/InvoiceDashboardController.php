<?php

namespace App\Http\Controllers;

use App\Models\Trip;
use App\Support\InvoiceDashboard;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Dashboard Invoice: ringkasan agregat SQL + daftar terpaginasi
 * di server (tidak memuat semua invoice ke memori).
 */
class InvoiceDashboardController extends Controller
{
    public function index(Request $request): View
    {
        $tripId = $request->integer('trip_id') ?: null;
        $status = $request->string('status')->toString() ?: null;
        $search = $request->string('q')->toString() ?: null;
        $page = max(1, $request->integer('page', 1));

        $rows = InvoiceDashboard::paginate($tripId, $status, $search, 50, $page);
        $rows->withPath($request->url())->appends($request->query());

        return view('invoices.dashboard', [
            'summary' => InvoiceDashboard::summaryFor($tripId),
            'rows' => $rows,
            'trips' => Trip::orderBy('departure_date')->get(['id', 'name', 'departure_date']),
            'tripId' => $tripId,
            'status' => $status,
            'search' => $search,
        ]);
    }
}
