<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ManualInvoice;
use App\Support\ApiPagination;
use App\Support\Idempotency;
use App\Support\ManualInvoices;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Invoice Advance untuk aplikasi Flutter (admin saja, token Bearer):
 * invoice buatan sendiri satu per satu, bebas untuk apa saja.
 *
 * GET    /api/manual-invoices?q=&status=&category=&page=&per_page=
 *        -> {data: {summary, invoices: [...], pagination}, meta}
 * POST   /api/manual-invoices (dukung Idempotency-Key)
 * GET    /api/manual-invoices/{id}
 * PUT    /api/manual-invoices/{id} (dukung Idempotency-Key;
 *        expected_paid menjaga form lama tidak menimpa kwitansi)
 * DELETE /api/manual-invoices/{id}
 */
class ManualInvoiceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $invoices = ManualInvoice::query()
            ->with('items')
            ->withSum('receipts', 'amount')
            ->search($request->string('q')->toString() ?: null)
            ->status($request->string('status')->toString() ?: null)
            ->category($request->string('category')->toString() ?: null)
            ->latest('invoice_date')->latest('id')
            ->paginate(ApiPagination::perPage($request));

        return response()->json([
            'data' => [
                'summary' => ManualInvoices::summary(),
                'invoices' => $invoices->getCollection()
                    ->map(fn (ManualInvoice $invoice) => $invoice->toApiArray())
                    ->values()->all(),
                'pagination' => ApiPagination::meta($invoices),
            ],
            'meta' => ApiPagination::meta($invoices),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        return Idempotency::api($request, 'manual_invoice.store', function () use ($request) {
            $invoice = ManualInvoices::createFromRequest($request, ' lewat API');

            return response()->json(['data' => $invoice->toApiArray()], 201);
        });
    }

    public function show(ManualInvoice $manualInvoice): JsonResponse
    {
        $manualInvoice->load('items')
            ->loadSum('receipts', 'amount');

        return response()->json(['data' => $manualInvoice->toApiArray()]);
    }

    public function update(Request $request, ManualInvoice $manualInvoice): JsonResponse
    {
        return Idempotency::api($request, 'manual_invoice.update.'.$manualInvoice->id,
            function () use ($request, $manualInvoice) {
                $invoice = ManualInvoices::updateFromRequest($request, $manualInvoice, ' lewat API');

                return response()->json(['data' => $invoice->toApiArray()]);
            });
    }

    public function destroy(Request $request, ManualInvoice $manualInvoice): JsonResponse
    {
        return Idempotency::api($request, 'manual_invoice.destroy.'.$manualInvoice->id,
            function () use ($manualInvoice) {
                ManualInvoices::delete($manualInvoice, ' lewat API');

                return response()->json(['message' => 'Invoice Advance dihapus.']);
            });
    }
}
