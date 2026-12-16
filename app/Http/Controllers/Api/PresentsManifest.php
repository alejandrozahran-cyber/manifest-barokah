<?php

namespace App\Http\Controllers\Api;

use App\Models\Participant;
use App\Models\Payment;
use App\Models\Trip;

/**
 * Bentuk JSON kontrak API Barokah Manifest untuk aplikasi Flutter.
 * Semua nominal uang berupa integer rupiah (tanpa desimal).
 */
trait PresentsManifest
{
    protected function tripArray(Trip $trip): array
    {
        $trip->loadMissing('participants.payments');

        return [
            'id' => $trip->id,
            'name' => $trip->name,
            'departure_date' => $trip->departure_date->toDateString(),
            'price_per_person' => (int) $trip->price_per_person,
            'seat_quota' => (int) $trip->seat_quota,
            'seats_taken' => $trip->seatsTaken(),
            'seats_left' => $trip->seatsLeft(),
            'participants_count' => $trip->participants->count(),
            'total_bill' => $trip->totalBill(),
            'money_in' => $trip->moneyIn(),
            'money_outstanding' => $trip->moneyOutstanding(),
            'meeting_points' => $trip->meeting_points,
            'notes' => $trip->notes,
        ];
    }

    protected function participantArray(Participant $participant): array
    {
        $participant->loadMissing('trip', 'payments');

        return [
            'id' => $participant->id,
            'trip_id' => $participant->trip_id,
            'name' => $participant->name,
            'whatsapp' => $participant->whatsapp,
            'pax' => (int) $participant->pax,
            'meeting_point' => $participant->meeting_point,
            'lead_source' => $participant->lead_source,
            'booking_status' => $participant->booking_status,
            'status' => $participant->status(), // Belum DP | Sudah DP | Lunas | Refund
            'total_due' => $participant->totalDue(),
            'total_paid' => $participant->totalPaid(),
            'refund_amount' => (int) $participant->refund_amount,
            'balance' => $participant->balance(),
            'checked_in_at' => $participant->checked_in_at?->toIso8601String(),
            'billing_link' => $participant->balance() > 0 ? $participant->billingLink() : null,
            'invoice_number' => $participant->invoiceNumber(),
            'invoice_issued_by' => $participant->invoice_issued_by,
            'invoice_signer_name' => $participant->invoiceSigner(),
            'invoice_signer_id' => $participant->invoice_signer_id,
            'invoice_signature_url' => $participant->invoiceSignatureUrl(),
            'invoice_text' => $participant->invoiceText(),
            'invoice_link' => $participant->invoiceLink(),
            'payments' => $participant->payments
                ->map(fn (Payment $payment) => $this->paymentArray($payment))
                ->values()
                ->all(),
        ];
    }

    protected function paymentArray(Payment $payment): array
    {
        return [
            'id' => $payment->id,
            'participant_id' => $payment->participant_id,
            'amount' => (int) $payment->amount,
            'paid_at' => $payment->paid_at->toDateString(),
            'method' => $payment->method,
            'note' => $payment->note,
        ];
    }
}
