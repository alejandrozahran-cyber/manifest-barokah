<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\InvoiceDashboard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/invoices — ringkasan agregat + daftar terpaginasi server.
 * Query: status, trip_id, q, page, per_page (limit/offset lama tetap
 * diterima dan diterjemahkan ke halaman).
 */
class InvoiceDashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tripId = $request->integer('trip_id') ?: null;
        $status = $request->string('status')->toString() ?: null;
        $search = $request->string('q')->toString() ?: null;

        if ($request->has('page') || $request->has('per_page')) {
            $perPage = min(500, max(1, $request->integer('per_page', 50)));
            $page = max(1, $request->integer('page', 1));
        } else {
            $perPage = min(500, max(1, $request->integer('limit', 200)));
            $offset = max(0, $request->integer('offset', 0));
            $page = intdiv($offset, $perPage) + 1;
        }

        $paginator = InvoiceDashboard::paginate($tripId, $status, $search, $perPage, $page);

        return response()->json([
            'data' => [
                'summary' => InvoiceDashboard::summaryFor($tripId),
                'invoices' => $paginator->getCollection()
                    ->map(fn (array $row) => InvoiceDashboard::rowArray($row))
                    ->values()->all(),
                'total' => $paginator->total(),
                'limit' => $perPage,
                'offset' => ($paginator->currentPage() - 1) * $perPage,
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }
}
