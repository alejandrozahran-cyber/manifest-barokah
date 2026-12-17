<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ManualInvoice;
use App\Support\ManualInvoices;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Invoice Advance untuk aplikasi Flutter (admin saja, token Bearer):
 * invoice buatan sendiri satu per satu, bebas untuk apa saja.
 *
 * GET    /api/manual-invoices?q=&status=&category=
 *        -> {data: {summary, invoices: [...]}}
 * POST   /api/manual-invoices
 * GET    /api/manual-invoices/{id}
 * PUT    /api/manual-invoices/{id}
 * DELETE /api/manual-invoices/{id}
 */
class ManualInvoiceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $invoices = ManualInvoice::query()
            ->with('items')
            ->search($request->string('q')->toString() ?: null)
            ->status($request->string('status')->toString() ?: null)
            ->category($request->string('category')->toString() ?: null)
            ->latest('invoice_date')->latest('id')
            ->get();

        return response()->json([
            'data' => [
                'summary' => ManualInvoices::summary(),
                'invoices' => $invoices
                    ->map(fn (ManualInvoice $invoice) => $invoice->toApiArray())
                    ->values()->all(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $invoice = ManualInvoices::createFromRequest($request, ' lewat API');

        return response()->json(['data' => $invoice->toApiArray()], 201);
    }

    public function show(ManualInvoice $manualInvoice): JsonResponse
    {
        $manualInvoice->load('items');

        return response()->json(['data' => $manualInvoice->toApiArray()]);
    }

    public function update(Request $request, ManualInvoice $manualInvoice): JsonResponse
    {
        $invoice = ManualInvoices::updateFromRequest($request, $manualInvoice, ' lewat API');

        return response()->json(['data' => $invoice->toApiArray()]);
    }

    public function destroy(ManualInvoice $manualInvoice): JsonResponse
    {
        ManualInvoices::delete($manualInvoice, ' lewat API');

        return response()->json(['message' => 'Invoice Advance dihapus.']);
    }
}
