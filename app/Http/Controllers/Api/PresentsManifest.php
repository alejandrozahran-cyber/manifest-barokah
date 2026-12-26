<?php

namespace App\Http\Controllers\Api;

use App\Models\AdminNotification;
use App\Models\Participant;
use App\Models\ParticipantNote;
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
        // Agregat SQL/atribut, tanpa memuat semua peserta+pembayaran.
        $participantsCount = $trip->participants_count
            ?? ($trip->relationLoaded('participants')
                ? $trip->participants->count()
                : $trip->participants()->count());

        return [
            'id' => $trip->id,
            'name' => $trip->name,
            'destination' => $trip->destination,
            'departure_date' => $trip->departure_date->toDateString(),
            'price_per_person' => (int) $trip->price_per_person,
            'seat_quota' => (int) $trip->seat_quota,
            'seats_taken' => $trip->seatsTaken(),
            'seats_left' => $trip->seatsLeft(),
            'participants_count' => (int) $participantsCount,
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
        $participant->loadMissing('trip', 'seatAssignments', 'notes');
        if (! $participant->relationLoaded('payments')
            && ! isset($participant->payments_sum_amount)) {
            $participant->load('payments');
        }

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
            'net_paid' => $participant->netPaid(),
            'refund_amount' => (int) $participant->refund_amount,
            'refund_note' => $participant->refund_note,
            'refunded_at' => $participant->refunded_at?->toIso8601String(),
            'invoice_custom_description' => $participant->invoice_custom_description,
            'invoice_custom_terms' => $participant->invoice_custom_terms,
            'invoice_due_date' => $participant->invoice_due_date?->toDateString(),
            'invoice_custom_note' => $participant->invoice_custom_note,
            'balance' => $participant->balance(),
            // seat_numbers = teks label tampilan ("3A, 4") untuk
            // manusia/WA; seat_number_list = daftar integer nomor
            // kursi asli untuk klien (APK jangan parse teksnya).
            'seat_numbers' => $participant->seatNumbers(),
            'seat_number_list' => $participant->seatNumberList(),
            'billing_link' => $participant->balance() > 0 ? $participant->billingLink() : null,
            // GET tidak menerbitkan invoice: nomor hanya tampil bila
            // sudah diterbitkan eksplisit (POST invoice/issue).
            'invoice_number' => $participant->invoice_no,
            'invoice_issued' => $participant->invoice_no !== null,
            'price_per_person' => $participant->pricePerPerson(),
            'invoice_issued_by' => $participant->invoice_issued_by,
            // Tanggal terbit asli (Y-m-d) untuk PDF APK; null bila
            // invoice belum diterbitkan — jangan diganti tanggal hari ini.
            'invoice_issued_at' => $participant->invoice_issued_at?->toDateString(),
            'invoice_signer_name' => $participant->invoiceSigner(),
            'invoice_signer_id' => $participant->invoice_signer_id,
            'invoice_signature_url' => $participant->invoiceSignatureUrl(),
            'invoice_text' => $participant->invoiceText(),
            'invoice_link' => $participant->invoiceLink(),
            'payments' => ($participant->relationLoaded('payments')
                ? $participant->payments
                : $participant->payments()->get())
                ->map(fn (Payment $payment) => $this->paymentArray($payment))
                ->values()
                ->all(),
            'notes' => $participant->notes
                ->map(fn (ParticipantNote $note) => $this->noteArray($note))
                ->values()
                ->all(),
            'important_notes_count' => $participant->importantNotesCount(),
        ];
    }

    protected function noteArray(ParticipantNote $note): array
    {
        return [
            'id' => $note->id,
            'participant_id' => $note->participant_id,
            'body' => $note->body,
            'is_important' => (bool) $note->is_important,
            'author_name' => $note->author_name,
            'created_at' => $note->created_at?->toIso8601String(),
            'updated_at' => $note->updated_at?->toIso8601String(),
        ];
    }

    protected function notificationArray(AdminNotification $notification): array
    {
        return [
            'id' => $notification->id,
            'type' => $notification->type,
            'title' => $notification->title,
            'body' => $notification->body,
            'url' => $notification->tripIsDeleted() ? null : $notification->url,
            'trip_id' => $notification->trip_id,
            'trip_deleted' => $notification->tripIsDeleted(),
            'trip_name' => $notification->trip?->name,
            'participant_id' => $notification->participant_id,
            'participant_deleted' => $notification->participantIsDeleted(),
            'read_at' => $notification->read_at?->toIso8601String(),
            'is_unread' => $notification->isUnread(),
            'created_at' => $notification->created_at?->toIso8601String(),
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
            'share_expired' => $seatMap->shareExpired(),
            'share_expires_at' => $seatMap->share_expires_at?->toIso8601String(),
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
