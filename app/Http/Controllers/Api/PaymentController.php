<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Participant;
use App\Models\Payment;
use App\Support\Rupiah;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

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
     * Lunasi sisa tagihan sekaligus. Bila sudah lunas/tidak ada sisa,
     * tidak membuat pembayaran baru (already_paid_off = true).
     */
    public function payOff(Participant $participant): JsonResponse
    {
        $result = DB::transaction(function () use ($participant) {
            $locked = Participant::whereKey($participant->id)->lockForUpdate()->firstOrFail();
            $locked->load('trip', 'payments');
            $balance = $locked->balance();
            if ($balance <= 0) {
                return ['already' => true, 'payment' => null];
            }
            $payment = $locked->payments()->create([
                'amount' => $balance,
                'paid_at' => now()->toDateString(),
                'note' => 'Pelunasan sekaligus',
            ]);
            AuditLog::record('payment.pay_off',
                'Pelunasan '.Rupiah::format($balance).' untuk '.$locked->name.' tercatat lewat API.',
                $payment);

            return ['already' => false, 'payment' => $payment];
        });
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
    }

    /** DELETE /api/payments/{payment} — hapus satu catatan pembayaran. */
    public function destroy(Payment $payment): JsonResponse
    {
        $deleted = DB::transaction(function () use ($payment) {
            Participant::whereKey($payment->participant_id)->lockForUpdate()->first();
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $deleted = $this->paymentArray($locked);
            AuditLog::record('payment.deleted',
                'Catatan pembayaran '.Rupiah::format($locked->amount).' (peserta #'.$locked->participant_id.') dihapus lewat API.',
                $locked);
            $locked->delete();

            return $deleted;
        });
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
