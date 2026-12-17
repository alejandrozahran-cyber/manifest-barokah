<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\InvoiceDashboard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/invoices — Dashboard Invoice ala InvoiceTemple untuk Flutter:
 * ringkasan paid/unpaid/overdue + daftar invoice semua peserta.
 * Query opsional: status=lunas|dp|belum|overdue, trip_id, q, limit, offset.
 */
class InvoiceDashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tripId = $request->integer('trip_id') ?: null;
        $status = $request->string('status')->toString() ?: null;
        $search = $request->string('q')->toString() ?: null;
        $limit = min(500, max(1, $request->integer('limit', 200)));
        $offset = max(0, $request->integer('offset', 0));

        $all = InvoiceDashboard::rows($tripId);
        $filtered = InvoiceDashboard::filter($all, $status, $search);

        return response()->json([
            'data' => [
                'summary' => InvoiceDashboard::summary($all),
                'invoices' => $filtered->slice($offset, $limit)
                    ->map(fn (array $row) => InvoiceDashboard::rowArray($row))
                    ->values()->all(),
                'total' => $filtered->count(),
                'limit' => $limit,
                'offset' => $offset,
            ],
        ]);
    }
}
