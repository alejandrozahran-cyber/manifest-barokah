<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Dashboard keuangan operasional: semua angka dihitung server dari
 * data asli pembayaran peserta trip aktif (trip/peserta di Sampah
 * tidak ikut, konsisten dengan total di Daftar Trip).
 *
 * - Uang masuk per bulan = pembayaran bulan itu dikurangi refund
 *   yang dicatat bulan itu (net), 12 bulan terakhir.
 * - Belum lunas per trip + peserta Belum DP/Sudah DP/Lunas memakai
 *   aturan status yang sama dengan Participant::status()
 *   (harga snapshot invoice bila ada, harga 0 = Lunas, refund keluar).
 * - Rekap metode bayar dari kolom payments.method apa adanya:
 *   nilai kosong = "Tidak tercatat", tidak dikarang kategorinya.
 *   Refund tidak dialokasikan ke metode (metodenya tidak tercatat).
 */
class FinanceDashboard
{
    public static function data(): array
    {
        return [
            'ringkasan' => self::ringkasan(),
            'bulanan' => self::bulanan(),
            'peserta' => self::peserta(),
            'per_trip' => self::perTrip(),
            'metode' => self::metode(),
        ];
    }

    /**
     * Subset untuk grafik keuangan di beranda Dashboard: sumber
     * query yang sama persis dengan halaman Keuangan, tanpa
     * rincian per trip/metode yang tidak ditampilkan di beranda.
     */
    public static function beranda(): array
    {
        return [
            'ringkasan' => self::ringkasan(),
            'bulanan' => self::bulanan(),
            'peserta' => self::peserta(),
        ];
    }

    private static function ringkasan(): array
    {
        $row = DB::selectOne(
            'select coalesce((select sum(payments.amount) from payments'
            .' join participants on participants.id = payments.participant_id'
            .' join trips on trips.id = participants.trip_id'
            .' where participants.deleted_at is null and trips.deleted_at is null),0)'
            .' - coalesce((select sum(refund_amount) from participants'
            .' join trips on trips.id = participants.trip_id'
            .' where participants.deleted_at is null and trips.deleted_at is null),0) as uang_masuk,'
            .' coalesce((select sum(case when coalesce(p.booking_status,\'\') <> \'refund\''
            .' and coalesce(p.invoice_price_per_person, t.price_per_person) * p.pax'
            .' > (coalesce((select sum(amount) from payments where participant_id = p.id),0) - coalesce(p.refund_amount,0))'
            .' then coalesce(p.invoice_price_per_person, t.price_per_person) * p.pax'
            .' - (coalesce((select sum(amount) from payments where participant_id = p.id),0) - coalesce(p.refund_amount,0))'
            .' else 0 end) from participants p join trips t on t.id = p.trip_id'
            .' where p.deleted_at is null and t.deleted_at is null),0) as belum_lunas,'
            .' (select count(*) from trips where deleted_at is null) as jumlah_trip'
        );

        return [
            'uang_masuk' => (int) $row->uang_masuk,
            'belum_lunas' => (int) $row->belum_lunas,
            'jumlah_trip' => (int) $row->jumlah_trip,
        ];
    }

    /** 12 bulan terakhir termasuk bulan berjalan, urut lama -> baru. */
    private static function bulanan(): array
    {
        $awal = now()->startOfMonth()->subMonths(11);
        $bayar = DB::table('payments')
            ->join('participants', 'participants.id', '=', 'payments.participant_id')
            ->join('trips', 'trips.id', '=', 'participants.trip_id')
            ->whereNull('participants.deleted_at')
            ->whereNull('trips.deleted_at')
            ->where('payments.paid_at', '>=', $awal->toDateString())
            ->groupByRaw('substr(payments.paid_at, 1, 7)')
            ->selectRaw('substr(payments.paid_at, 1, 7) as bulan, sum(payments.amount) as total')
            ->pluck('total', 'bulan');
        // Per tanggal refund AKTUAL dari participant_histories:
        // refund_amount kumulatif pada refunded_at (refund
        // terakhir) salah bulan untuk refund berulang.
        $refund = RefundReport::byMonth($awal);

        $hasil = [];
        for ($i = 0; $i < 12; $i++) {
            $bulan = $awal->copy()->addMonths($i);
            $kunci = $bulan->format('Y-m');
            $masuk = (int) ($bayar[$kunci] ?? 0);
            $keluar = (int) ($refund[$kunci] ?? 0);
            $hasil[] = [
                'bulan' => $kunci,
                'label' => $bulan->translatedFormat('M Y'),
                'label_pendek' => $bulan->translatedFormat('M'),
                'pembayaran' => $masuk,
                'refund' => $keluar,
                'uang_masuk' => $masuk - $keluar,
            ];
        }

        return $hasil;
    }

    /** Jumlah peserta (nama) + orang (pax) per status pembayaran. */
    private static function peserta(): array
    {
        $rows = DB::select(
            'select status, count(*) as nama, coalesce(sum(pax),0) as orang from ('
            .' select p.pax, case'
            .' when coalesce(p.booking_status,\'\') = \'refund\' then \'refund\''
            .' when coalesce(p.invoice_price_per_person, t.price_per_person) * p.pax <= 0 then \'lunas\''
            .' when (coalesce((select sum(amount) from payments where participant_id = p.id),0) - coalesce(p.refund_amount,0)) <= 0 then \'belum_dp\''
            .' when (coalesce((select sum(amount) from payments where participant_id = p.id),0) - coalesce(p.refund_amount,0))'
            .' >= coalesce(p.invoice_price_per_person, t.price_per_person) * p.pax then \'lunas\''
            .' else \'sudah_dp\' end as status'
            .' from participants p join trips t on t.id = p.trip_id'
            .' where p.deleted_at is null and t.deleted_at is null'
            .') s group by status'
        );
        $hasil = [
            'belum_dp' => ['nama' => 0, 'orang' => 0],
            'sudah_dp' => ['nama' => 0, 'orang' => 0],
            'lunas' => ['nama' => 0, 'orang' => 0],
            'refund' => ['nama' => 0, 'orang' => 0],
        ];
        foreach ($rows as $row) {
            $hasil[$row->status] = ['nama' => (int) $row->nama, 'orang' => (int) $row->orang];
        }

        return $hasil;
    }

    /** Rincian per trip yang masih ada sisa belum lunas, urut keberangkatan. */
    private static function perTrip(): array
    {
        $rows = DB::select(
            'select t.id, t.name, t.departure_date,'
            .' count(p.id) as peserta,'
            .' coalesce(sum(case when coalesce(p.booking_status,\'\') <> \'refund\''
            .' and coalesce(p.invoice_price_per_person, t.price_per_person) * p.pax'
            .' > (coalesce((select sum(amount) from payments where participant_id = p.id),0) - coalesce(p.refund_amount,0))'
            .' then coalesce(p.invoice_price_per_person, t.price_per_person) * p.pax'
            .' - (coalesce((select sum(amount) from payments where participant_id = p.id),0) - coalesce(p.refund_amount,0))'
            .' else 0 end),0) as belum_lunas,'
            .' coalesce(sum(case when coalesce(p.booking_status,\'\') <> \'refund\''
            .' and coalesce(p.invoice_price_per_person, t.price_per_person) * p.pax > 0'
            .' and (coalesce((select sum(amount) from payments where participant_id = p.id),0) - coalesce(p.refund_amount,0)) <= 0'
            .' then 1 else 0 end),0) as belum_dp,'
            .' coalesce(sum(case when coalesce(p.booking_status,\'\') <> \'refund\''
            .' and (coalesce((select sum(amount) from payments where participant_id = p.id),0) - coalesce(p.refund_amount,0)) > 0'
            .' and (coalesce((select sum(amount) from payments where participant_id = p.id),0) - coalesce(p.refund_amount,0))'
            .' < coalesce(p.invoice_price_per_person, t.price_per_person) * p.pax'
            .' then 1 else 0 end),0) as sudah_dp,'
            .' coalesce(sum(case when coalesce(p.booking_status,\'\') <> \'refund\''
            .' and (coalesce(p.invoice_price_per_person, t.price_per_person) * p.pax <= 0'
            .' or (coalesce((select sum(amount) from payments where participant_id = p.id),0) - coalesce(p.refund_amount,0))'
            .' >= coalesce(p.invoice_price_per_person, t.price_per_person) * p.pax)'
            .' then 1 else 0 end),0) as lunas'
            .' from trips t left join participants p'
            .' on p.trip_id = t.id and p.deleted_at is null'
            .' where t.deleted_at is null'
            .' group by t.id, t.name, t.departure_date'
            .' order by t.departure_date asc, t.id asc'
        );

        $hasil = [];
        foreach ($rows as $row) {
            if ((int) $row->belum_lunas <= 0) {
                continue;
            }
            $hasil[] = [
                'trip_id' => (int) $row->id,
                'nama' => $row->name,
                'tanggal' => Carbon::parse($row->departure_date)->toDateString(),
                'tanggal_label' => Carbon::parse($row->departure_date)->translatedFormat('d M Y'),
                'peserta' => (int) $row->peserta,
                'belum_dp' => (int) $row->belum_dp,
                'sudah_dp' => (int) $row->sudah_dp,
                'lunas' => (int) $row->lunas,
                'belum_lunas' => (int) $row->belum_lunas,
            ];
        }

        return $hasil;
    }

    /** Rekap pembayaran masuk per metode, dari data method apa adanya. */
    private static function metode(): array
    {
        $rows = DB::table('payments')
            ->join('participants', 'participants.id', '=', 'payments.participant_id')
            ->join('trips', 'trips.id', '=', 'participants.trip_id')
            ->whereNull('participants.deleted_at')
            ->whereNull('trips.deleted_at')
            ->groupBy('payments.method')
            ->selectRaw('payments.method as method, count(*) as transaksi, sum(payments.amount) as total')
            ->get();

        $gabung = [];
        foreach ($rows as $row) {
            $label = self::labelMetode($row->method);
            $gabung[$label] ??= ['metode' => $label, 'transaksi' => 0, 'total' => 0];
            $gabung[$label]['transaksi'] += (int) $row->transaksi;
            $gabung[$label]['total'] += (int) $row->total;
        }
        $hasil = array_values($gabung);
        usort($hasil, fn ($a, $b) => $b['total'] <=> $a['total']);

        return $hasil;
    }

    private static function labelMetode(?string $method): string
    {
        $bersih = trim((string) $method);
        if ($bersih === '') {
            return 'Tidak tercatat';
        }
        $kecil = mb_strtolower($bersih);
        if (str_contains($kecil, 'qris')) {
            return 'QRIS';
        }
        if (str_contains($kecil, 'tunai') || str_contains($kecil, 'cash')) {
            return 'Tunai';
        }
        if (str_contains($kecil, 'transfer')) {
            return 'Transfer';
        }

        return $bersih;
    }
}
