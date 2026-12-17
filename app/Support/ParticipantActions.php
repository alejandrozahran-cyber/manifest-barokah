<?php

namespace App\Support;

use App\Models\AdminNotification;
use App\Models\AuditLog;
use App\Models\Participant;
use App\Models\Payment;
use App\Models\Trip;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mutasi peserta/trip yang sama persis untuk web + API:
 * tambah/edit/hapus (soft-delete) peserta, pembayaran, refund,
 * reschedule, hapus/pulihkan trip. Semua dalam transaksi + kunci
 * baris, kuota & batas uang ditegakkan, tercatat di audit log.
 */
class ParticipantActions
{
    public static function createParticipant(Trip $trip, array $data, string $via = ''): Participant
    {
        return DB::transaction(function () use ($trip, $data, $via) {
            $lockedTrip = Trip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
            ManifestRules::assertNoExactDuplicate($lockedTrip->id, $data['name'], $data['whatsapp']);
            ManifestRules::assertQuota($lockedTrip, (int) $data['pax']);
            $data['lead_source'] = $data['lead_source'] ?? 'Lainnya';
            $participant = $lockedTrip->participants()->create($data);
            AuditLog::record('participant.created',
                'Peserta '.$participant->name.' ('.$participant->pax.' org) ditambahkan ke trip "'
                .$lockedTrip->name.'"'.$via.'.', $participant);

            return $participant;
        });
    }

    public static function updateParticipant(Participant $participant, array $data, string $via = ''): Participant
    {
        return DB::transaction(function () use ($participant, $data, $via) {
            $locked = Participant::whereKey($participant->id)->lockForUpdate()->firstOrFail();
            $trip = Trip::whereKey($locked->trip_id)->lockForUpdate()->firstOrFail();
            ManifestRules::assertNoExactDuplicate($trip->id, $data['name'], $data['whatsapp'], $locked->id);

            $newPax = (int) $data['pax'];
            if (! $locked->isRefunded()) {
                if ($newPax > (int) $locked->pax) {
                    ManifestRules::assertQuota($trip, $newPax, 'pax', $locked->id);
                }
                if ($newPax < (int) $locked->pax) {
                    $seated = $locked->seatAssignments()->count();
                    if ($newPax < $seated) {
                        throw ValidationException::withMessages([
                            'pax' => $locked->name.' sudah memilih '.$seated.' kursi di denah; jumlah orang tidak bisa '
                                .'dikecilkan di bawah itu. Lepas kursi dulu di denah duduk.',
                        ]);
                    }
                    $locked->load('trip', 'payments');
                    $newDue = $locked->pricePerPerson() * $newPax;
                    if ($newDue < $locked->totalPaid()) {
                        throw ValidationException::withMessages([
                            'pax' => 'Jumlah orang tidak bisa dikecilkan: tagihan baru '.Rupiah::format($newDue)
                                .' lebih kecil dari yang sudah dibayar '.Rupiah::format($locked->totalPaid())
                                .'. Catat refund/selisihnya dulu.',
                        ]);
                    }
                }
            }
            $locked->update($data);
            AuditLog::record('participant.updated',
                'Data peserta '.$locked->name.' ('.$locked->pax.' org) diperbarui'.$via.'.', $locked);

            return $locked;
        });
    }

    /** Soft-delete peserta: kursi dibebaskan, bisa dipulihkan dari Sampah. */
    public static function deleteParticipant(Participant $participant, string $via = ''): void
    {
        DB::transaction(function () use ($participant, $via) {
            $locked = Participant::whereKey($participant->id)->lockForUpdate()->firstOrFail();
            AuditLog::record('participant.deleted',
                'Peserta '.$locked->name.' dihapus dari manifest'.$via.' (masuk Sampah, bisa dipulihkan).',
                $locked);
            $locked->freeSeats();
            AdminNotification::clearRemindersForParticipant($locked->id);
            $locked->delete();
        });
    }

    public static function restoreParticipant(int $participantId, string $via = ''): Participant
    {
        return DB::transaction(function () use ($participantId, $via) {
            $locked = Participant::withTrashed()->whereKey($participantId)->lockForUpdate()->firstOrFail();
            if (! $locked->trashed()) {
                return $locked;
            }
            $trip = Trip::whereKey($locked->trip_id)->lockForUpdate()->first();
            if (! $trip) {
                throw ValidationException::withMessages([
                    'participant' => 'Trip peserta ini masih di Sampah/terhapus. Pulihkan tripnya dulu.',
                ]);
            }
            if (! $locked->isRefunded()) {
                ManifestRules::assertQuota($trip, (int) $locked->pax, 'pax', $locked->id);
            }
            $locked->restore();
            AuditLog::record('participant.restored',
                'Peserta '.$locked->name.' dipulihkan dari Sampah'.$via.'.', $locked);

            return $locked;
        });
    }

    public static function forceDeleteParticipant(int $participantId, string $via = ''): void
    {
        DB::transaction(function () use ($participantId, $via) {
            $locked = Participant::withTrashed()->whereKey($participantId)->lockForUpdate()->firstOrFail();
            AuditLog::record('participant.force_deleted',
                'Peserta '.$locked->name.' dihapus PERMANEN dari Sampah'.$via.'.', $locked);
            $locked->freeSeats();
            AdminNotification::clearRemindersForParticipant($locked->id);
            $locked->forceDelete();
        });
    }

    public static function recordPayment(Participant $participant, array $data, string $via = ''): Payment
    {
        return DB::transaction(function () use ($participant, $data, $via) {
            $locked = Participant::whereKey($participant->id)->lockForUpdate()->firstOrFail();
            if ($locked->isRefunded()) {
                throw ValidationException::withMessages([
                    'amount' => $locked->name.' sudah refund; pembayaran baru tidak bisa dicatat. '
                        .'Daftarkan ulang / reschedule dulu bila ikut lagi.',
                ]);
            }
            $locked->load('trip', 'payments');
            $balance = $locked->balance();
            if ((int) $data['amount'] > $balance) {
                throw ValidationException::withMessages([
                    'amount' => 'Nominal pembayaran '.Rupiah::format((int) $data['amount'])
                        .' melebihi sisa tagihan '.Rupiah::format($balance)
                        .' untuk '.$locked->name.'. Periksa nominalnya.',
                ]);
            }
            $payment = $locked->payments()->create($data);
            AuditLog::record('payment.created',
                'Pembayaran '.Rupiah::format($payment->amount).' untuk '.$locked->name.' tercatat'.$via.'.',
                $payment);

            return $payment;
        });
    }

    /** @return array{already: bool, payment: ?Payment, participant: Participant} */
    public static function payOff(Participant $participant, string $via = '', array $details = []): array
    {
        return DB::transaction(function () use ($participant, $via, $details) {
            $locked = Participant::whereKey($participant->id)->lockForUpdate()->firstOrFail();
            if ($locked->isRefunded()) {
                throw ValidationException::withMessages([
                    'amount' => $locked->name.' sudah refund; pelunasan tidak bisa dicatat.',
                ]);
            }
            $locked->load('trip', 'payments');
            $balance = $locked->balance();
            if ($balance <= 0) {
                return ['already' => true, 'payment' => null, 'participant' => $locked];
            }
            $payment = $locked->payments()->create([
                'amount' => $balance,
                'paid_at' => $details['paid_at'] ?? now()->toDateString(),
                'method' => $details['method'] ?? null,
                'note' => $details['note'] ?? 'Pelunasan sekaligus',
            ]);
            AuditLog::record('payment.pay_off',
                'Pelunasan '.Rupiah::format($balance).' untuk '.$locked->name.' tercatat'.$via.'.',
                $payment);

            return ['already' => false, 'payment' => $payment, 'participant' => $locked];
        });
    }

    public static function deletePayment(Payment $payment, string $via = ''): void
    {
        DB::transaction(function () use ($payment, $via) {
            Participant::withTrashed()->whereKey($payment->participant_id)->lockForUpdate()->first();
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            AuditLog::record('payment.deleted',
                'Catatan pembayaran '.Rupiah::format($locked->amount)
                .' (peserta #'.$locked->participant_id.') dihapus'.$via.'.', $locked);
            $locked->delete();
        });
    }

    /**
     * Refund: kursi dibebaskan, nominal tidak boleh melebihi total
     * dibayar, refund kedua ditolak (tidak menimpa diam-diam).
     */
    public static function refund(Participant $participant, int $amount, ?string $note, string $via = ''): Participant
    {
        return DB::transaction(function () use ($participant, $amount, $note, $via) {
            $locked = Participant::whereKey($participant->id)->lockForUpdate()->firstOrFail();
            Trip::whereKey($locked->trip_id)->lockForUpdate()->first();
            if ($locked->isRefunded()) {
                throw ValidationException::withMessages([
                    'refund_amount' => $locked->name.' sudah tercatat refund '
                        .Rupiah::format((int) $locked->refund_amount)
                        .'; refund kedua tidak dicatat supaya tidak menimpa data lama. '
                        .'Reschedule/daftarkan ulang dulu bila statusnya perlu diubah.',
                ]);
            }
            $locked->load('payments');
            $paid = $locked->totalPaid();
            if ($amount > $paid) {
                throw ValidationException::withMessages([
                    'refund_amount' => 'Nominal refund '.Rupiah::format($amount)
                        .' melebihi total yang sudah dibayar '.Rupiah::format($paid)
                        .' oleh '.$locked->name.'.',
                ]);
            }
            $locked->freeSeats();
            $locked->update([
                'booking_status' => 'refund',
                'refund_amount' => $amount,
                'refund_note' => $note,
                'refunded_at' => now(),
            ]);
            $locked->histories()->create([
                'type' => 'refund', 'from_trip_id' => $locked->trip_id,
                'amount' => $amount, 'note' => $note,
            ]);
            AdminNotification::clearRemindersForParticipant($locked->id);
            AuditLog::record('participant.refund',
                'Refund '.Rupiah::format($amount).' untuk '.$locked->name.' tercatat'.$via
                .'; kursi dibebaskan.', $locked);

            return $locked;
        });
    }

    /**
     * Reschedule: kursi trip lama dibebaskan, refund lama dibersihkan
     * (riwayat tetap ada), trip sama/sudah berangkat/penuh ditolak,
     * snapshot harga invoice mengikuti trip baru.
     */
    public static function reschedule(Participant $participant, int $toTripId, ?string $note, string $via = ''): Participant
    {
        return DB::transaction(function () use ($participant, $toTripId, $note, $via) {
            $locked = Participant::whereKey($participant->id)->lockForUpdate()->firstOrFail();
            // Kunci kedua trip urutan id menaik untuk hindari deadlock.
            $trips = Trip::whereIn('id', [$locked->trip_id, $toTripId])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $from = (int) $locked->trip_id;
            if ($toTripId === $from) {
                throw ValidationException::withMessages([
                    'to_trip_id' => $locked->name.' sudah berada di trip ini; pilih trip tujuan yang berbeda.',
                ]);
            }
            $target = $trips->get($toTripId);
            if (! $target) {
                throw ValidationException::withMessages([
                    'to_trip_id' => 'Trip tujuan tidak ditemukan / sudah dihapus.',
                ]);
            }
            if ($target->departure_date->startOfDay()->lt(now()->startOfDay())) {
                throw ValidationException::withMessages([
                    'to_trip_id' => 'Trip "'.$target->name.'" sudah berangkat ('
                        .$target->departure_date->translatedFormat('d F Y')
                        .'); reschedule ke trip yang sudah lewat tidak bisa.',
                ]);
            }
            ManifestRules::assertQuota($target, (int) $locked->pax, 'to_trip_id', $locked->id);

            $locked->freeSeats();
            $locked->update([
                'trip_id' => $toTripId,
                'booking_status' => 'aktif',
                'refund_amount' => 0,
                'refunded_at' => null,
                'refund_note' => null,
                // Invoice lama mengikuti harga trip baru; kursi lama
                // sudah dibebaskan sehingga tidak tercantum lagi.
                'invoice_price_per_person' => $locked->invoice_no
                    ? (int) $target->price_per_person
                    : $locked->invoice_price_per_person,
            ]);
            $locked->histories()->create([
                'type' => 'reschedule', 'from_trip_id' => $from,
                'to_trip_id' => $toTripId, 'note' => $note,
            ]);
            AdminNotification::clearRemindersForParticipant($locked->id);
            AuditLog::record('participant.reschedule',
                $locked->name.' dipindah (reschedule) dari trip #'.$from.' ke trip #'.$toTripId.$via
                .'; kursi lama dibebaskan, refund lama dibersihkan.', $locked);

            return $locked;
        });
    }

    /** Soft-delete trip (foto & manifest tetap, bisa dipulihkan). */
    public static function deleteTrip(Trip $trip, string $via = ''): void
    {
        DB::transaction(function () use ($trip, $via) {
            $locked = Trip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
            $count = $locked->participants()->count();
            AuditLog::record('trip.deleted',
                'Trip "'.$locked->name.'" ('.$count.' peserta) dihapus'.$via
                .' (masuk Sampah, bisa dipulihkan).', $locked);
            AdminNotification::clearRemindersForTrip($locked->id);
            $locked->delete();
        });
    }

    public static function restoreTrip(int $tripId, string $via = ''): Trip
    {
        return DB::transaction(function () use ($tripId, $via) {
            $locked = Trip::withTrashed()->whereKey($tripId)->lockForUpdate()->firstOrFail();
            if ($locked->trashed()) {
                $locked->restore();
                AuditLog::record('trip.restored',
                    'Trip "'.$locked->name.'" dipulihkan dari Sampah'.$via.'.', $locked);
            }

            return $locked;
        });
    }

    public static function forceDeleteTrip(int $tripId, string $via = ''): void
    {
        DB::transaction(function () use ($tripId, $via) {
            $locked = Trip::withTrashed()->whereKey($tripId)->lockForUpdate()->firstOrFail();
            AuditLog::record('trip.force_deleted',
                'Trip "'.$locked->name.'" beserta manifestnya dihapus PERMANEN dari Sampah'.$via.'.',
                $locked);
            AdminNotification::clearRemindersForTrip($locked->id);
            $locked->deletePhotoFile();
            $locked->forceDelete(); // FK cascade: peserta, pembayaran, denah
        });
    }

    /** Guard edit trip: kuota tidak dikecilkan di bawah kursi terpakai. */
    public static function assertTripQuota(Trip $trip, int $newQuota): void
    {
        if ($newQuota > 0) {
            $taken = ManifestRules::seatsTaken($trip->id);
            if ($newQuota < $taken) {
                throw ValidationException::withMessages([
                    'seat_quota' => 'Kuota tidak bisa dikecilkan ke '.$newQuota
                        .': sudah ada '.$taken.' kursi terpakai peserta aktif.',
                ]);
            }
        }
    }
}
