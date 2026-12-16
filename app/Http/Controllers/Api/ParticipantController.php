<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Participant;
use App\Models\Trip;
use App\Support\Rupiah;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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

        $payment = DB::transaction(function () use ($participant, $data) {
            $locked = Participant::whereKey($participant->id)->lockForUpdate()->firstOrFail();
            $payment = $locked->payments()->create($data);
            AuditLog::record('payment.created',
                'Pembayaran '.Rupiah::format($payment->amount).' untuk '.$locked->name.' tercatat lewat API.',
                $payment);

            return $payment;
        });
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

    /**
     * PUT /api/participants/{participant}
     * Validasi sama persis form edit peserta di web.
     */
    public function update(Request $request, Participant $participant): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'whatsapp' => ['required', 'string', 'max:30'],
            'pax' => ['required', 'integer', 'min:1'],
            'meeting_point' => ['nullable', 'string', 'max:255'],
            'lead_source' => ['nullable', Rule::in(Participant::LEAD_SOURCES)],
        ]);
        $participant->update($data);
        AuditLog::record('participant.updated',
            'Data peserta '.$participant->name.' ('.$participant->pax.' org) diperbarui lewat API.',
            $participant);
        $participant->load('trip', 'payments');

        return response()->json([
            'data' => $this->participantArray($participant),
            'message' => 'Data peserta diperbarui.',
        ]);
    }

    /**
     * DELETE /api/participants/{participant}
     * Sama seperti web: peserta beserta pembayaran/catatan/riwayatnya
     * (cascade FK) dihapus permanen; kursi denah jadi kosong (nullOnDelete).
     */
    public function destroy(Participant $participant): JsonResponse
    {
        $deleted = [
            'id' => $participant->id,
            'trip_id' => $participant->trip_id,
            'name' => $participant->name,
            'pax' => (int) $participant->pax,
        ];
        AuditLog::record('participant.deleted',
            'Peserta '.$participant->name.' dihapus dari manifest lewat API.',
            $participant);
        $participant->delete();

        return response()->json([
            'data' => $deleted,
            'message' => 'Peserta dihapus dari manifest.',
        ]);
    }

    /**
     * POST /api/participants/{participant}/refund
     * Body {refund_amount, refund_note?} — logika sama dengan web:
     * status refund, check-in dibatalkan, riwayat + audit log tercatat.
     */
    public function refund(Request $request, Participant $participant): JsonResponse
    {
        $data = $request->validate([
            'refund_amount' => ['required', 'integer', 'min:0'],
            'refund_note' => ['nullable', 'string', 'max:255'],
        ]);
        DB::transaction(function () use ($participant, $data) {
            $locked = Participant::whereKey($participant->id)->lockForUpdate()->firstOrFail();
            Trip::whereKey($locked->trip_id)->lockForUpdate()->first();
            $locked->update(['booking_status' => 'refund', 'refund_amount' => $data['refund_amount'], 'refund_note' => $data['refund_note'] ?? null, 'refunded_at' => now(), 'checked_in_at' => null]);
            $locked->histories()->create(['type' => 'refund', 'from_trip_id' => $locked->trip_id, 'amount' => $data['refund_amount'], 'note' => $data['refund_note'] ?? null]);
            AuditLog::record('participant.refund',
                'Refund '.Rupiah::format($data['refund_amount']).' untuk '.$locked->name.' tercatat lewat API.',
                $locked);
        });
        $participant->refresh()->load('trip', 'payments');

        return response()->json([
            'data' => $this->participantArray($participant),
            'message' => 'Refund '.$participant->name.' tercatat.',
        ]);
    }

    /**
     * POST /api/participants/{participant}/reschedule
     * Body {to_trip_id, note?} — logika sama dengan web: peserta pindah
     * trip, status kembali aktif, check-in dibatalkan, riwayat tercatat.
     */
    public function reschedule(Request $request, Participant $participant): JsonResponse
    {
        $data = $request->validate([
            'to_trip_id' => ['required', 'exists:trips,id'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        DB::transaction(function () use ($participant, $data) {
            $locked = Participant::whereKey($participant->id)->lockForUpdate()->firstOrFail();
            // Kunci kedua trip dengan urutan id menaik untuk hindari deadlock.
            Trip::whereIn('id', [$locked->trip_id, $data['to_trip_id']])
                ->orderBy('id')->lockForUpdate()->get();
            $from = $locked->trip_id;
            $locked->update(['trip_id' => $data['to_trip_id'], 'booking_status' => 'aktif', 'checked_in_at' => null]);
            $locked->histories()->create(['type' => 'reschedule', 'from_trip_id' => $from, 'to_trip_id' => $data['to_trip_id'], 'note' => $data['note'] ?? null]);
            AuditLog::record('participant.reschedule',
                $locked->name.' dipindah (reschedule) dari trip #'.$from.' ke trip #'.$data['to_trip_id'].' lewat API.',
                $locked);
        });
        $participant->refresh()->load('trip', 'payments');

        return response()->json([
            'data' => $this->participantArray($participant),
            'message' => $participant->name.' dipindah (reschedule) ke trip '.$participant->trip->name.'.',
        ]);
    }

    /**
     * POST /api/participants/{participant}/invoice/issue
     * Terbitkan nomor invoice (aksi eksplisit, sama seperti tombol
     * "Terbitkan Invoice" di web). Idempotent: nomor yang sudah ada
     * tidak diganti. Respons sama dengan GET invoice + message.
     */
    public function issueInvoice(Request $request, Participant $participant): JsonResponse
    {
        $alreadyIssued = (bool) $participant->invoice_no;
        $participant->load('trip', 'payments');
        $participant->issueInvoice($request->user()?->name);
        if (! $alreadyIssued) {
            AuditLog::record('invoice.issued',
                'Invoice No. '.$participant->invoice_no.' diterbitkan untuk '.$participant->name.' lewat API.',
                $participant);
        }

        return response()->json([
            'data' => [
                'invoice_number' => $participant->invoice_no,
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
