<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Participant;
use App\Models\Payment;
use App\Support\Idempotency;
use App\Support\ManifestRules;
use App\Support\ParticipantActions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pelunasan sekaligus + hapus catatan pembayaran untuk aplikasi Flutter.
 * Logika transaksi/audit sama persis PaymentController web.
 * (Catat pembayaran biasa tetap di ParticipantController::storePayment.)
 */
class PaymentController extends Controller
{
    use PresentsManifest;

    /**
     * POST /api/participants/{participant}/pay-off
     * Lunasi sisa sekaligus (dukung Idempotency-Key). Peserta refund
     * ditolak; sudah lunas tidak membuat pembayaran baru.
     */
    public function payOff(Request $request, Participant $participant): JsonResponse
    {
        return Idempotency::api($request, 'payment.payOff.'.$participant->id, function () use ($request, $participant) {
            $data = $request->validate([
                'method' => ['nullable', 'string', 'max:100'],
                'paid_at' => ['nullable', 'date_format:Y-m-d', ManifestRules::strictDate(), 'before_or_equal:today'],
                'note' => ['nullable', 'string', 'max:255'],
                'idempotency_key' => ['nullable', 'string', 'max:128'],
            ], [
                'paid_at.before_or_equal' => 'Tanggal bayar tidak boleh di masa depan.',
            ]);
            $result = ParticipantActions::payOff($participant, ' lewat API', array_filter([
                'method' => $data['method'] ?? null,
                'paid_at' => $data['paid_at'] ?? null,
                'note' => $data['note'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''));
            $participant->refresh()->load('trip', 'payments');

            return response()->json([
                'data' => [
                    'already_paid_off' => $result['already'],
                    'payment' => $result['payment'] ? $this->paymentArray($result['payment']) : null,
                    'participant' => $this->participantArray($participant),
                ],
                'message' => $result['already']
                    ? $participant->name.' sudah lunas.'
                    : $participant->name.' sekarang LUNAS.',
            ], $result['already'] ? 200 : 201);
        });
    }

    /** DELETE /api/payments/{payment} — hapus satu catatan pembayaran. */
    public function destroy(Payment $payment): JsonResponse
    {
        $deleted = $this->paymentArray($payment);
        ParticipantActions::deletePayment($payment, ' lewat API');
        $participant = Participant::with('trip', 'payments')->find($deleted['participant_id']);

        return response()->json([
            'data' => [
                'payment' => $deleted,
                'participant' => $participant ? $this->participantArray($participant) : null,
            ],
            'message' => 'Catatan pembayaran dihapus.',
        ]);
    }
}
