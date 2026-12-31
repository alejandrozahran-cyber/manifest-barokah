<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Participant;
use App\Support\Idempotency;
use App\Support\ManifestRules;
use App\Support\ParticipantActions;
use App\Support\Rupiah;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ParticipantController extends Controller
{
    use PresentsManifest;

    /** POST /api/participants/{participant}/payments (dukung Idempotency-Key). */
    public function storePayment(Request $request, Participant $participant): JsonResponse
    {
        return Idempotency::api($request, 'payment.store.'.$participant->id, function () use ($request, $participant) {
            if ($request->has('amount')) {
                $request->merge(['amount' => Rupiah::canonicalInput($request->input('amount'))]);
            }
            $data = $request->validate([
                'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
                'paid_at' => ['nullable', 'date_format:Y-m-d', ManifestRules::strictDate(), 'before_or_equal:today'],
                'method' => ['nullable', 'string', 'max:100'],
                'note' => ['nullable', 'string', 'max:255'],
            ], [
                'paid_at.before_or_equal' => 'Tanggal bayar tidak boleh di masa depan.',
            ]);
            $data['paid_at'] = $data['paid_at'] ?? now()->toDateString();

            $payment = ParticipantActions::recordPayment($participant, $data, ' lewat API');
            $participant->refresh()->load('trip', 'payments');

            return response()->json([
                'data' => $this->paymentArray($payment),
                'participant' => $this->participantArray($participant),
            ], 201);
        });
    }

    /**
     * GET /api/participants/{participant}/invoice
     * Hanya membaca: TIDAK menerbitkan invoice. Terbitkan lewat
     * POST /api/participants/{participant}/invoice/issue.
     */
    public function invoice(Request $request, Participant $participant): JsonResponse
    {
        $participant->load('trip', 'payments');

        return response()->json(['data' => [
            'invoice_number' => $participant->invoice_no,
            'invoice_issued' => $participant->invoice_no !== null,
            'invoice_issued_by' => $participant->invoice_issued_by,
            'invoice_signer_name' => $participant->invoiceSigner(),
            'participant' => $this->participantArray($participant),
            'invoice_text' => $participant->invoiceText(),
            'invoice_link' => $participant->invoiceLink(),
        ]]);
    }

    /** PUT /api/participants/{participant} */
    public function update(Request $request, int $participant): JsonResponse
    {
        return Idempotency::api($request, 'participant.update.'.$participant,
            function () use ($request, $participant) {
                $participant = Participant::findOrFail($participant);
                $data = $request->validate(ManifestRules::participantRules());
                $updated = ParticipantActions::updateParticipant($participant, $data, ' lewat API');
                $updated->load('trip', 'payments');

                return response()->json([
                    'data' => $this->participantArray($updated),
                    'message' => 'Data peserta diperbarui.',
                ]);
            });
    }

    /** DELETE /api/participants/{participant} — soft-delete ke Sampah. */
    public function destroy(Request $request, int $participant): JsonResponse
    {
        return Idempotency::api($request, 'participant.destroy.'.$participant,
            function () use ($participant) {
                $participant = Participant::findOrFail($participant);
                $deleted = [
                    'id' => $participant->id,
                    'trip_id' => $participant->trip_id,
                    'name' => $participant->name,
                    'pax' => (int) $participant->pax,
                ];
                ParticipantActions::deleteParticipant($participant, ' lewat API');

                return response()->json([
                    'data' => $deleted,
                    'message' => 'Peserta dihapus dari manifest (masuk Sampah, bisa dipulihkan).',
                ]);
            });
    }

    /** POST /api/participants/{participant}/refund */
    public function refund(Request $request, int $participant): JsonResponse
    {
        return Idempotency::api($request, 'participant.refund.'.$participant,
            function () use ($request, $participant) {
                $participant = Participant::findOrFail($participant);
                $data = $request->validate([
                    'refund_amount' => ['required', 'integer', 'min:0', 'max:999999999999'],
                    'refund_note' => ['nullable', 'string', 'max:255'],
                ]);
                $updated = ParticipantActions::refund(
                    $participant, (int) $data['refund_amount'], $data['refund_note'] ?? null, ' lewat API'
                );
                $updated->load('trip', 'payments');

                return response()->json([
                    'data' => $this->participantArray($updated),
                    'message' => 'Refund '.$updated->name.' tercatat; kursinya dibebaskan.',
                ]);
            });
    }

    /** POST /api/participants/{participant}/reschedule */
    public function reschedule(Request $request, int $participant): JsonResponse
    {
        return Idempotency::api($request, 'participant.reschedule.'.$participant,
            function () use ($request, $participant) {
                $participant = Participant::findOrFail($participant);
                $data = $request->validate([
                    'to_trip_id' => ['required', 'integer', Rule::exists('trips', 'id')->whereNull('deleted_at')],
                    'note' => ['nullable', 'string', 'max:255'],
                ]);
                $updated = ParticipantActions::reschedule(
                    $participant, (int) $data['to_trip_id'], $data['note'] ?? null, ' lewat API'
                );
                $updated->load('trip', 'payments');

                return response()->json([
                    'data' => $this->participantArray($updated),
                    'message' => $updated->name.' dipindah (reschedule) ke trip '.$updated->trip->name
                        .'; kursi lama dibebaskan.',
                ]);
            });
    }

    /**
     * POST /api/participants/{participant}/invoice/issue
     * Terbitkan nomor invoice eksplisit (audit log + pembuat tercatat
     * di Participant::issueInvoice). Idempotent.
     */
    public function issueInvoice(Request $request, Participant $participant): JsonResponse
    {
        $alreadyIssued = (bool) $participant->invoice_no;
        $participant->load('trip', 'payments');
        $participant->issueInvoice($request->user()?->name);

        return response()->json([
            'data' => [
                'invoice_number' => $participant->invoice_no,
                'invoice_issued' => true,
                'invoice_issued_by' => $participant->invoice_issued_by,
                'invoice_signer_name' => $participant->invoiceSigner(),
                'invoice_signer_id' => $participant->invoice_signer_id,
                'invoice_signature_url' => $participant->invoiceSignatureUrl(),
                'already_issued' => $alreadyIssued,
                'participant' => $this->participantArray($participant),
                'invoice_text' => $participant->invoiceText(),
                'invoice_link' => $participant->invoiceLink(),
            ],
            'message' => 'Invoice diterbitkan: No. '.$participant->invoice_no
                .' oleh '.$participant->invoice_issued_by.'.',
        ]);
    }
}
