<?php

namespace App\Support;

use App\Models\AdminNotification;
use App\Models\AuditLog;
use App\Models\Participant;
use App\Models\Payment;
use App\Models\SeatAssignment;
use App\Models\SeatMap;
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
    /**
     * Kunci baris denah trip SEBELUM baris peserta (urutan sama
     * dengan SeatMap::assignSeat/pickSeats) supaya refund/reschedule/
     * shrink pax tidak balapan dengan penempatan kursi dan tidak
     * deadlock. Trip peserta dibaca tanpa kunci dulu.
     */
    private static function lockSeatMapForParticipant(int $participantId): void
    {
        $tripId = Participant::withTrashed()->whereKey($participantId)->value('trip_id');
        if ($tripId) {
            SeatMap::where('trip_id', $tripId)->lockForUpdate()->first();
        }
    }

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
                .$lockedTrip->name.'"'.$via.'.', $participant, strict: true);

            return $participant;
        });
    }

    public static function updateParticipant(Participant $participant, array $data, string $via = ''): Participant
    {
        return DB::transaction(function () use ($participant, $data, $via) {
            self::lockSeatMapForParticipant($participant->id);
            $locked = Participant::whereKey($participant->id)->lockForUpdate()->firstOrFail();
            $trip = Trip::whereKey($locked->trip_id)->lockForUpdate()->firstOrFail();
            ManifestRules::assertNoExactDuplicate($trip->id, $data['name'], $data['whatsapp'], $locked->id);

            $newPax = (int) $data['pax'];
            if ($locked->isRefunded() && $newPax !== (int) $locked->pax) {
                throw ValidationException::withMessages([
                    'pax' => $locked->name.' sudah refund; jumlah orang tidak bisa diubah. '
                        .'Reschedule/daftarkan ulang dulu bila ikut lagi.',
                ]);
            }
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
                    if ($newDue < $locked->netPaid()) {
                        throw ValidationException::withMessages([
                            'pax' => 'Jumlah orang tidak bisa dikecilkan: tagihan baru '.Rupiah::format($newDue)
                                .' lebih kecil dari uang bersih yang sudah masuk '.Rupiah::format($locked->netPaid())
                                .'. Catat refund/selisihnya dulu.',
                        ]);
                    }
                }
            }
            $locked->update($data);
            AuditLog::record('participant.updated',
                'Data peserta '.$locked->name.' ('.$locked->pax.' org) diperbarui'.$via.'.', $locked, strict: true);

            return $locked;
        });
    }

    /** Soft-delete peserta: kursi dibebaskan, bisa dipulihkan dari Sampah. */
    public static function deleteParticipant(Participant $participant, string $via = ''): void
    {
        DB::transaction(function () use ($participant, $via) {
            self::lockSeatMapForParticipant($participant->id);
            $locked = Participant::whereKey($participant->id)->lockForUpdate()->firstOrFail();
            AuditLog::record('participant.deleted',
                'Peserta '.$locked->name.' dihapus dari manifest'.$via.' (masuk Sampah, bisa dipulihkan).',
                $locked, strict: true);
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
                ManifestRules::assertNoExactDuplicate(
                    $trip->id, $locked->name, $locked->whatsapp, $locked->id);
                ManifestRules::assertQuota($trip, (int) $locked->pax, 'pax', $locked->id);
            }
            $locked->restore();
            AuditLog::record('participant.restored',
                'Peserta '.$locked->name.' dipulihkan dari Sampah'.$via.'.', $locked, strict: true);

            return $locked;
        });
    }

    public static function forceDeleteParticipant(int $participantId, string $via = ''): void
    {
        DB::transaction(function () use ($participantId, $via) {
            self::lockSeatMapForParticipant($participantId);
            // Hanya peserta yang benar-benar di Sampah: peserta aktif
            // tidak boleh dihapus permanen lewat jalur Sampah.
            $locked = Participant::onlyTrashed()->whereKey($participantId)->lockForUpdate()->firstOrFail();
            AuditLog::record('participant.force_deleted',
                'Peserta '.$locked->name.' dihapus PERMANEN dari Sampah'.$via.'.', $locked, strict: true);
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
            if (! $locked->trip || $locked->trip->trashed()) {
                throw ValidationException::withMessages([
                    'amount' => 'Trip peserta ini sudah dihapus; pembayaran tidak bisa dicatat. Pulihkan tripnya dulu.',
                ]);
            }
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
                $payment, details: [
                    'amount' => (int) $payment->amount,
                    'participant_id' => (int) $locked->id,
                    'balance_before' => $balance,
                ], strict: true);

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
            if (! $locked->trip || $locked->trip->trashed()) {
                throw ValidationException::withMessages([
                    'amount' => 'Trip peserta ini sudah dihapus; pelunasan tidak bisa dicatat. Pulihkan tripnya dulu.',
                ]);
            }
            $balance = $locked->balance();
            if ($balance <= 0) {
                // Tagihan Rp0 hanya lunas bila harga trip memang Rp0
                // (trip aktif terverifikasi di atas), bukan snapshot hilang.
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
                $payment, details: [
                    'amount' => $balance,
                    'participant_id' => (int) $locked->id,
                ], strict: true);

            return ['already' => false, 'payment' => $payment, 'participant' => $locked];
        });
    }

    public static function deletePayment(Payment $payment, string $via = ''): void
    {
        DB::transaction(function () use ($payment, $via) {
            $participant = Participant::withTrashed()
                ->whereKey($payment->participant_id)->lockForUpdate()->first();
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $amount = (int) $locked->amount;
            $locked->delete();
            // Peserta refund: refund tercatat tidak boleh melebihi
            // pembayaran yang tersisa, kalau tidak laporan uang masuk
            // (pembayaran - refund) menyimpang/negatif. Refund
            // disesuaikan turun dan dicatat eksplisit di audit.
            $refundAdjusted = null;
            if ($participant && (int) $participant->refund_amount > 0) {
                $remainingPaid = (int) $participant->payments()->sum('amount');
                if ((int) $participant->refund_amount > $remainingPaid) {
                    $refundAdjusted = [
                        'refund_before' => (int) $participant->refund_amount,
                        'refund_after' => $remainingPaid,
                    ];
                    $participant->update(['refund_amount' => $remainingPaid]);
                }
            }
            AuditLog::record('payment.deleted',
                'Catatan pembayaran '.Rupiah::format($amount)
                .' (peserta #'.$locked->participant_id.') dihapus'.$via
                .($refundAdjusted
                    ? '; refund peserta disesuaikan dari '
                        .Rupiah::format($refundAdjusted['refund_before']).' ke '
                        .Rupiah::format($refundAdjusted['refund_after'])
                        .' supaya laporan tidak menyimpang'
                    : '').'.',
                $locked, details: [
                    'amount' => $amount,
                    'participant_id' => (int) $locked->participant_id,
                    'refund_adjusted' => $refundAdjusted,
                ], strict: true);
        });
    }

    /**
     * Refund: kursi dibebaskan, nominal tidak boleh melebihi uang
     * bersih yang masih dipegang (dibayar - refund historis).
     * refund_amount bersifat kumulatif: refund setelah reschedule
     * menambah total historis, tidak menimpanya, supaya saldo
     * peserta & laporan uang masuk tetap rekonsiliasi. Refund
     * kedua saat status masih refund ditolak.
     */
    public static function refund(Participant $participant, int $amount, ?string $note, string $via = ''): Participant
    {
        return DB::transaction(function () use ($participant, $amount, $note, $via) {
            self::lockSeatMapForParticipant($participant->id);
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
            $netPaid = $locked->netPaid();
            if ($amount > $netPaid) {
                throw ValidationException::withMessages([
                    'refund_amount' => 'Nominal refund '.Rupiah::format($amount)
                        .' melebihi uang bersih yang masih dipegang dari '.$locked->name
                        .' ('.Rupiah::format($netPaid).' dari total dibayar '
                        .Rupiah::format($paid).' dikurangi refund tercatat '
                        .Rupiah::format((int) $locked->refund_amount).').',
                ]);
            }
            $refundTotal = (int) $locked->refund_amount + $amount;
            $locked->freeSeats();
            $locked->update([
                'booking_status' => 'refund',
                'refund_amount' => $refundTotal,
                'refund_note' => $note ?? $locked->refund_note,
                'refunded_at' => now(),
            ]);
            $locked->histories()->create([
                'type' => 'refund', 'from_trip_id' => $locked->trip_id,
                'amount' => $amount, 'note' => $note,
            ]);
            AdminNotification::clearRemindersForParticipant($locked->id);
            AuditLog::record('participant.refund',
                'Refund '.Rupiah::format($amount).' untuk '.$locked->name.' tercatat'.$via
                .'; kursi dibebaskan.', $locked, details: [
                    'refund_amount' => $amount,
                    'refund_total' => $refundTotal,
                    'total_paid' => $paid,
                    'participant_id' => (int) $locked->id,
                ], strict: true);

            return $locked;
        });
    }

    /**
     * Reschedule: kursi trip lama dibebaskan, trip sama/sudah
     * berangkat/penuh ditolak, snapshot harga invoice mengikuti
     * trip baru. Refund historis TIDAK dihapus: refund_amount
     * kumulatif tetap mengurangi pembayaran kotor, jadi saldo
     * peserta di trip baru = tagihan baru - uang bersih yang
     * masih dipegang (bayar 1jt, refund 400rb, tagihan baru
     * 800rb -> sisa 200rb, bukan langsung Lunas).
     */
    public static function reschedule(Participant $participant, int $toTripId, ?string $note, string $via = ''): Participant
    {
        return DB::transaction(function () use ($participant, $toTripId, $note, $via) {
            self::lockSeatMapForParticipant($participant->id);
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
            ManifestRules::assertNoExactDuplicate(
                $target->id, $locked->name, $locked->whatsapp, $locked->id);
            ManifestRules::assertQuota($target, (int) $locked->pax, 'to_trip_id', $locked->id);
            // Trip tujuan lebih murah: uang bersih yang sudah masuk
            // (dibayar - refund lama) tidak boleh melebihi tagihan
            // baru, supaya tidak ada kelebihan bayar tersembunyi.
            $locked->load('payments');
            $netPaid = $locked->totalPaid() - (int) $locked->refund_amount;
            $newDue = (int) $target->price_per_person * (int) $locked->pax;
            if ($newDue < $netPaid) {
                throw ValidationException::withMessages([
                    'to_trip_id' => 'Reschedule ke trip lebih murah ditolak: tagihan baru '
                        .Rupiah::format($newDue).' lebih kecil dari uang bersih yang sudah masuk '
                        .Rupiah::format($netPaid).' untuk '.$locked->name
                        .'. Catat refund selisihnya dulu, baru reschedule.',
                ]);
            }

            $locked->freeSeats();
            $locked->update([
                'trip_id' => $toTripId,
                'booking_status' => 'aktif',
                // refund_amount/refunded_at/refund_note historis
                // dipertahankan (lihat docblock di atas).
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
                .'; kursi lama dibebaskan, refund historis dipertahankan.', $locked, strict: true);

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
                .' (masuk Sampah, bisa dipulihkan).', $locked, strict: true);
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
                    'Trip "'.$locked->name.'" dipulihkan dari Sampah'.$via.'.', $locked, strict: true);
            }

            return $locked;
        });
    }

    public static function forceDeleteTrip(int $tripId, string $via = ''): void
    {
        DB::transaction(function () use ($tripId, $via) {
            $locked = Trip::onlyTrashed()->whereKey($tripId)->lockForUpdate()->firstOrFail();
            AuditLog::record('trip.force_deleted',
                'Trip "'.$locked->name.'" beserta manifestnya dihapus PERMANEN dari Sampah'.$via.'.',
                $locked, strict: true);
            AdminNotification::clearRemindersForTrip($locked->id);
            $locked->deletePhotoFile();
            $locked->forceDelete(); // FK cascade: peserta, pembayaran, denah
        });
    }

    /**
     * Update trip dalam transaksi + kunci baris: kuota dicek ulang
     * di dalam kunci (bukan snapshot sebelum transaksi) dan penurunan
     * harga ditolak bila membuat peserta tanpa snapshot invoice
     * kelebihan bayar. Audit harga lama/baru strict.
     */
    public static function createTrip(array $data, string $via = ''): Trip
    {
        try {
            return DB::transaction(function () use ($data, $via) {
                $trip = Trip::create($data);
                AuditLog::record('trip.created', 'Trip "'.$trip->name.'" dibuat'.$via.'.', $trip, strict: true);

                return $trip;
            });
        } catch (\Throwable $e) {
            self::discardTripPhotoIfUnreferenced($data['photo_path'] ?? null);
            throw $e;
        }
    }

    public static function discardTripPhotoIfUnreferenced(?string $path): void
    {
        if (! $path) {
            return;
        }
        try {
            if (! Trip::withTrashed()->where('photo_path', $path)->exists()) {
                (new Trip)->deletePhotoFile($path);
            }
        } catch (\Throwable $e) {
            // Jangan hapus bila keadaan database belum bisa dipastikan.
            report($e);
        }
    }

    public static function updateTrip(Trip $trip, array $data, string $via = ''): Trip
    {
        return DB::transaction(function () use ($trip, $data, $via) {
            // Kunci denah SEBELUM trip (urutan sama dengan
            // refund/reschedule/assign kursi) supaya cek kuota
            // terhadap kursi denah terisi tidak balapan/deadlock.
            if (array_key_exists('seat_quota', $data) && $data['seat_quota'] !== null) {
                SeatMap::where('trip_id', $trip->id)->lockForUpdate()->first();
            }
            $locked = Trip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
            if (array_key_exists('seat_quota', $data) && $data['seat_quota'] !== null) {
                self::assertTripQuota($locked, (int) $data['seat_quota']);
            }
            $oldPrice = (int) $locked->price_per_person;
            $newPrice = array_key_exists('price_per_person', $data)
                ? (int) $data['price_per_person'] : $oldPrice;
            if ($newPrice < $oldPrice) {
                $affected = Participant::where('trip_id', $locked->id)
                    ->whereNull('invoice_price_per_person')
                    ->where(fn ($q) => $q->whereNull('booking_status')
                        ->orWhere('booking_status', '!=', 'refund'))
                    ->withSum('payments', 'amount')->get()
                    ->filter(fn (Participant $participant) => $newPrice * (int) $participant->pax
                        < (int) ($participant->payments_sum_amount ?? 0)
                            - (int) $participant->refund_amount);
                if ($affected->isNotEmpty()) {
                    $first = $affected->first();
                    throw ValidationException::withMessages([
                        'price_per_person' => 'Harga tidak bisa diturunkan ke '
                            .Rupiah::format($newPrice).': '.$affected->count()
                            .' peserta (mis. '.$first->name.') sudah membayar melebihi '
                            .'tagihan harga baru. Catat refund selisihnya dulu.',
                    ]);
                }
            }
            $locked->update($data);
            AuditLog::record('trip.updated',
                'Trip "'.$locked->name.'" diperbarui'.$via
                .($newPrice !== $oldPrice
                    ? ' (harga '.Rupiah::format($oldPrice).' -> '.Rupiah::format($newPrice).')'
                    : '').'.',
                $locked, details: [
                    'price_before' => $oldPrice,
                    'price_after' => $newPrice,
                    'seat_quota' => (int) $locked->seat_quota,
                ], strict: true);

            return $locked;
        });
    }

    /**
     * Guard edit trip: kuota tidak dikecilkan di bawah kursi
     * terpakai peserta aktif MAUPUN kursi denah yang sudah terisi
     * (termasuk penghuni manual/crew tanpa peserta manifest, yang
     * tidak terhitung di jumlah pax). Kuota 0 = belum diatur,
     * tidak dibatasi (semantik lama).
     */
    public static function assertTripQuota(Trip $trip, int $newQuota): void
    {
        if ($newQuota > 0) {
            $taken = ManifestRules::seatsTaken($trip->id);
            $occupied = SeatAssignment::query()
                ->join('seat_maps', 'seat_maps.id', '=', 'seat_assignments.seat_map_id')
                ->where('seat_maps.trip_id', $trip->id)
                ->where(fn ($q) => $q->whereNotNull('seat_assignments.participant_id')
                    ->orWhereRaw("trim(coalesce(seat_assignments.occupant_name, '')) <> ''"))
                ->count();
            $floor = max($taken, $occupied);
            if ($newQuota < $floor) {
                throw ValidationException::withMessages([
                    'seat_quota' => 'Kuota tidak bisa dikecilkan ke '.$newQuota
                        .': sudah ada '.$taken.' kursi terpakai peserta aktif'
                        .' dan '.$occupied.' kursi denah terisi.',
                ]);
            }
        }
    }
}
