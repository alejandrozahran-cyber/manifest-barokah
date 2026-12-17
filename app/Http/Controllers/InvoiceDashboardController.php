<?php

namespace App\Http\Controllers;

use App\Models\Trip;
use App\Support\InvoiceDashboard;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

/**
 * Dashboard Invoice ala InvoiceTemple: ringkasan lunas / belum lunas /
 * overdue + daftar invoice semua peserta dengan filter.
 */
class InvoiceDashboardController extends Controller
{
    public function index(Request $request): View
    {
        $tripId = $request->integer('trip_id') ?: null;
        $status = $request->string('status')->toString() ?: null;
        $search = $request->string('q')->toString() ?: null;

        $all = InvoiceDashboard::rows($tripId);
        $filtered = InvoiceDashboard::filter($all, $status, $search);

        $perPage = 50;
        $page = max(1, $request->integer('page', 1));
        $rows = new LengthAwarePaginator(
            $filtered->slice(($page - 1) * $perPage, $perPage)->values(),
            $filtered->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return view('invoices.dashboard', [
            'summary' => InvoiceDashboard::summary($all),
            'rows' => $rows,
            'trips' => Trip::orderBy('departure_date')->get(['id', 'name', 'departure_date']),
            'tripId' => $tripId,
            'status' => $status,
            'search' => $search,
        ]);
    }
}
