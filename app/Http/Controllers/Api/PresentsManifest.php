<?php

namespace App\Http\Controllers\Api;

use App\Models\Participant;
use App\Models\Payment;
use App\Models\SeatAssignment;
use App\Models\SeatMap;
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
            'photo_path' => $trip->photo_path,
            'photo_url' => $trip->photoUrl(),
        ];
    }

    protected function participantArray(Participant $participant): array
    {
        $participant->loadMissing('trip', 'payments', 'seatAssignments');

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
            'seat_numbers' => $participant->seatNumbers(),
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

    /**
     * Denah duduk trip: layout + baris kursi siap gambar + penempatan.
     * rows[].left/right = nomor kursi kiri-ke-kanan (penomoran contoh
     * Barokah berjalan kanan ke kiri, baris belakang menyambung).
     */
    protected function seatMapArray(SeatMap $seatMap): array
    {
        $seatMap->loadMissing('assignments.participant', 'trip');

        return [
            'id' => $seatMap->id,
            'trip_id' => $seatMap->trip_id,
            'trip_name' => $seatMap->trip->name,
            'departure_date' => $seatMap->trip->departure_date->toDateString(),
            'preset' => $seatMap->preset,
            'presets' => SeatMap::presets(),
            'total_seats' => (int) $seatMap->total_seats,
            'seats_left' => (int) $seatMap->seats_left,
            'seats_right' => (int) $seatMap->seats_right,
            'back_row_seats' => (int) $seatMap->back_row_seats,
            'custom_title' => $seatMap->custom_title,
            'custom_trip_title' => $seatMap->custom_trip_title,
            'custom_trip_subtitle' => $seatMap->custom_trip_subtitle,
            'custom_date_text' => $seatMap->custom_date_text,
            'trip_title_line1' => $seatMap->tripTitleLine1(),
            'trip_title_line2' => $seatMap->tripTitleLine2(),
            'trip_date_text' => $seatMap->tripDateText(),
            'table_position' => $seatMap->table_position,
            'show_facilities' => (bool) $seatMap->show_facilities,
            'facilities' => $seatMap->facilityList(),
            'dashboard_label' => $seatMap->dashboard_label,
            'co_driver_label' => $seatMap->co_driver_label,
            'tl_label' => $seatMap->tl_label,
            'driver_label' => $seatMap->driver_label,
            'occupied_count' => $seatMap->occupiedCount(),
            'palette' => SeatMap::PALETTE,
            'rows' => $seatMap->rows(),
            'seats' => $seatMap->assignments
                ->map(fn (SeatAssignment $a) => [
                    'seat_number' => (int) $a->seat_number,
                    'label' => $a->displayLabel(),
                    'participant_id' => $a->participant_id,
                    'occupant_name' => $a->displayName(),
                    'color' => $a->color,
                ])
                ->values()
                ->all(),
            'share_url' => $seatMap->shareUrl(),
            'share_text' => $seatMap->shareText(),
            'share_wa_link' => $seatMap->shareWaLink(),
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
