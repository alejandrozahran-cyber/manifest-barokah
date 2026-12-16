<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Participant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ParticipantController extends Controller
{
    use PresentsManifest;

    /** POST /api/participants/{participant}/payments */
    public function storePayment(Request $request, Participant $participant): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'paid_at' => ['nullable', 'date'],
            'method' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $data['paid_at'] = $data['paid_at'] ?? now()->toDateString();

        $payment = $participant->payments()->create($data);
        $participant->load('trip', 'payments');

        return response()->json([
            'data' => $this->paymentArray($payment),
            'participant' => $this->participantArray($participant),
        ], 201);
    }

    /** GET /api/participants/{participant}/invoice */
    public function invoice(Request $request, Participant $participant): JsonResponse
    {
        $participant->load('trip', 'payments');
        // Admin login yang menerbitkan invoice tercatat sebagai pembuat.
        $participant->issueInvoice($request->user()?->name);

        return response()->json(['data' => [
            'invoice_number' => $participant->invoice_no,
            'invoice_issued_by' => $participant->invoice_issued_by,
            'invoice_signer_name' => $participant->invoiceSigner(),
            'participant' => $this->participantArray($participant),
            'invoice_text' => $participant->invoiceText(),
            'invoice_link' => $participant->invoiceLink(),
        ]]);
    }

    /**
     * POST /api/participants/{participant}/check-in
     * Body opsional {"checked_in": true|false}; tanpa body = toggle,
     * sama seperti tombol check-in di web.
     */
    public function checkIn(Request $request, Participant $participant): JsonResponse
    {
        $data = $request->validate([
            'checked_in' => ['nullable', 'boolean'],
        ]);

        $checkedIn = array_key_exists('checked_in', $data) && $data['checked_in'] !== null
            ? (bool) $data['checked_in']
            : $participant->checked_in_at === null;

        $participant->update(['checked_in_at' => $checkedIn ? now() : null]);
        $participant->load('trip', 'payments');

        return response()->json(['data' => $this->participantArray($participant)]);
    }
}
