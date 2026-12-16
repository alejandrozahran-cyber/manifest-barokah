<?php

namespace App\Support;

use App\Models\Participant;
use App\Models\Trip;

/**
 * Teks laporan trip siap salin/kirim WA. Satu sumber untuk halaman
 * laporan web dan endpoint API (GET /api/trips/{trip}/report) supaya
 * isi laporan di APK persis sama dengan di web.
 * Pemanggil wajib memuat relasi participants.payments lebih dulu.
 */
class TripReport
{
    public static function text(Trip $trip): string
    {
        $lines = [
            'LAPORAN BAROKAH MANIFEST — BAROKAH TOUR INDONESIA',
            $trip->name.' • '.$trip->departure_date->translatedFormat('l, d F Y'),
            'Harga: '.Rupiah::format($trip->price_per_person).'/orang',
            '',
            'Peserta terdaftar: '.$trip->participants->count().' nama ('.$trip->seatsTaken().' orang)',
            'Kuota kursi: '.$trip->seat_quota.' • Sisa kursi: '.$trip->seatsLeft(),
            'Total tagihan: '.Rupiah::format($trip->totalBill()),
            'Uang masuk: '.Rupiah::format($trip->moneyIn()),
            'Belum lunas: '.Rupiah::format($trip->moneyOutstanding()),
            '',
            'Per sumber lead:',
        ];
        foreach (Participant::LEAD_SOURCES as $source) {
            $group = $trip->participants->where('lead_source', $source);
            if ($group->isEmpty()) continue;
            $lines[] = '- '.$source.': '.$group->count().' nama ('.$group->where('booking_status','!=','refund')->sum('pax').' org), uang masuk '.Rupiah::format($group->sum(fn ($p) => $p->netPaid()));
        }
        $lines = array_merge($lines, [
            '',
            'Check-in hari H: '.$trip->participants->whereNotNull('checked_in_at')->count().' sudah hadir, '.$trip->participants->whereNull('checked_in_at')->where('booking_status','!=','refund')->count().' belum datang',
            '',
            'Rincian peserta:',
        ]);

        foreach ($trip->participants as $i => $p) {
            $lines[] = ($i + 1).'. '.$p->name.' ('.$p->pax.' org) — '.$p->status()
                .($p->balance() > 0 ? ', sisa '.Rupiah::format($p->balance()) : '');
        }

        if ($trip->participants->isEmpty()) {
            $lines[] = '(belum ada peserta)';
        }

        return implode("\n", $lines);
    }
}
